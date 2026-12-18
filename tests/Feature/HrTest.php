<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\JournalLine;
use App\Models\LeaveRequest;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Leave;
use App\Services\Payroll;
use App\Services\Reports;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class HrTest extends TestCase
{
    use RefreshDatabase;

    private Leave $leave;

    private Payroll $payroll;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Company::current()->update(['mohre_employer_id' => '1000000123456', 'wps_bank_routing_code' => '803320101']);
        $this->leave = app(Leave::class);
        $this->payroll = app(Payroll::class);
        Carbon::setTestNow('2026-12-18 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role = 'Staff', array $attrs = []): User
    {
        return tap(User::factory()->create($attrs))->assignRole($role);
    }

    private function employee(array $attrs = [], ?User $user = null): Employee
    {
        return Employee::create($attrs + [
            'user_id' => ($user ?? $this->user())->id, 'joining_date' => '2023-01-01',
            'basic_salary' => 1000000, 'housing_allowance' => 400000, 'transport_allowance' => 100000,
            'payment_method' => 'wps', 'person_code' => '10091234567890', 'bank_routing_code' => '803320101',
            'iban' => 'AE070331234567890123456',
        ]);
    }

    private function acc(string $subtype): int
    {
        return Account::bySubtype($subtype)->id;
    }

    private function balance(int $accountId): int
    {
        $a = Account::find($accountId);

        return Reports::natural($a, (int) JournalLine::where('account_id', $accountId)->sum('debit'), (int) JournalLine::where('account_id', $accountId)->sum('credit'));
    }

    public function test_iban_check(): void
    {
        $this->assertTrue(Employee::validIban('AE07 0331 2345 6789 0123 456'));
        $this->assertFalse(Employee::validIban('AE08 0331 2345 6789 0123 456'));
        $this->assertFalse(Employee::validIban('GB82WEST12345698765432'));
    }

    public function test_gratuity_follows_the_labour_law(): void
    {
        $e = $this->employee(['joining_date' => '2020-01-01', 'basic_salary' => 900000]);
        // Under a year: nothing due, but the provision still builds.
        $this->assertSame(0, $this->payroll->gratuity($e, '2020-10-01'));
        $this->assertGreaterThan(0, $this->payroll->gratuity($e, '2020-10-01', false));
        // 3 years exactly (1095 days): 21 days a year on 300 a day = 63 days = 18,900.
        $this->assertSame(1890000, $this->payroll->gratuity($e, '2022-12-30'));
        // 7 years (2555 days): 5 x 21 + 2 x 30 = 165 days = 49,500.
        $this->assertSame(4950000, $this->payroll->gratuity($e, '2026-12-29'));
        // Capped at 2 years' basic.
        $this->assertSame(24 * 900000, $this->payroll->gratuity($e, '2060-01-01'));
    }

    public function test_unpaid_leave_doesnt_count_as_service_for_gratuity(): void
    {
        $e = $this->employee(['joining_date' => '2023-01-01', 'basic_salary' => 900000, 'leave_balance_as_of' => '2023-01-01']);
        $before = $this->payroll->gratuity($e, '2026-01-01');
        LeaveRequest::create(['employee_id' => $e->id, 'type' => 'unpaid', 'start_date' => '2025-03-01', 'end_date' => '2025-03-30', 'days' => 30, 'status' => 'approved']);
        $this->assertSame((int) round($before - 30 / 365 * 21 * 30000), $this->payroll->gratuity($e, '2026-01-01'));
    }

    public function test_annual_leave_builds_up_as_the_law_says(): void
    {
        $e = $this->employee(['joining_date' => '2026-01-10']);
        $this->assertEquals(0, $this->leave->earned($e, '2026-07-08'));   // 5 months
        $this->assertEquals(12, $this->leave->earned($e, '2026-07-10'));  // 6 months: 2 a month
        $this->assertEquals(22, $this->leave->earned($e, '2026-12-10'));  // 11 months
        $this->assertEquals(30, $this->leave->earned($e, '2027-01-10'));  // a year: 30
        $this->assertEquals(60, $this->leave->earned($e, '2028-01-10'));
    }

    public function test_opening_balance_and_working_day_counting(): void
    {
        $e = $this->employee(['joining_date' => '2018-01-01', 'leave_balance_as_of' => '2026-11-30', 'leave_opening_balance' => 10]);
        $this->assertEquals(10, $this->leave->balance($e, '2026-12-18'));
        $this->assertEquals(12.5, $this->leave->balance($e, '2027-01-01'));

        $this->assertEquals(7, $this->leave->countDays('2026-12-01', '2026-12-07'));
        Company::current()->update(['leave_day_basis' => 'working']);
        Holiday::create(['date' => '2026-12-02', 'name' => 'National Day']);
        Holiday::create(['date' => '2026-12-03', 'name' => 'National Day']);
        // Tue 1 to Mon 7: 5 weekdays, less 2 holidays.
        $this->assertEquals(3, $this->leave->countDays('2026-12-01', '2026-12-07'));
    }

    public function test_leave_over_the_balance_or_overlapping_is_refused(): void
    {
        $user = $this->user();
        $e = $this->employee(['joining_date' => '2026-01-01'], $user);
        $this->assertEquals(22, $this->leave->balance($e));
        $this->expectValidation(fn () => $this->leave->request($e, ['type' => 'annual', 'start_date' => '2026-12-20', 'end_date' => '2027-01-31'], $user), 'only');

        $this->leave->request($e, ['type' => 'annual', 'start_date' => '2026-12-21', 'end_date' => '2026-12-24'], $user);
        $this->expectValidation(fn () => $this->leave->request($e, ['type' => 'sick', 'start_date' => '2026-12-24', 'end_date' => '2026-12-24'], $user), 'overlaps');
        // Pending annual leave is held back from the balance for the next request.
        $this->expectValidation(fn () => $this->leave->request($e, ['type' => 'annual', 'start_date' => '2027-01-01', 'end_date' => '2027-01-28'], $user), 'only');
    }

    public function test_who_can_approve_leave(): void
    {
        $lead = $this->user('Project Lead');
        $otherLead = $this->user('Project Lead');
        $hr = $this->user('HR');
        $staff = $this->user('Staff', ['manager_id' => $lead->id]);
        $e = $this->employee([], $staff);
        $request = $this->leave->request($e, ['type' => 'annual', 'start_date' => '2027-01-04', 'end_date' => '2027-01-05'], $staff);

        $this->assertTrue($this->leave->canDecide($request, $lead));
        $this->assertTrue($this->leave->canDecide($request, $hr));
        $this->assertFalse($this->leave->canDecide($request, $otherLead));
        $this->assertFalse($this->leave->canDecide($request, $staff));
        $this->actingAs($otherLead)->post(route('hr.leave.approve', $request))->assertSessionHasErrors('leave');

        $leadsOwn = $this->leave->request($this->employee([], $lead), ['type' => 'annual', 'start_date' => '2027-01-04', 'end_date' => '2027-01-04'], $lead);
        $this->assertFalse($this->leave->canDecide($leadsOwn, $lead));

        $this->actingAs($lead)->post(route('hr.leave.approve', $request))->assertSessionHasNoErrors();
        $this->assertSame('approved', $request->fresh()->status);
    }

    public function test_staff_ask_for_leave_and_cancel_it(): void
    {
        $user = $this->user();
        $e = $this->employee([], $user);
        $this->actingAs($user)->get(route('hr.leave.mine'))->assertOk()->assertSee('Annual leave free');
        $this->post(route('hr.leave.store'), ['type' => 'annual', 'start_date' => '2027-01-04', 'end_date' => '2027-01-08'])->assertSessionHasNoErrors();
        $leave = $e->leaveRequests()->firstOrFail();
        $this->assertEquals(5, $leave->days);
        $this->post(route('hr.leave.cancel', $leave))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $leave->fresh()->status);

        // Someone else's leave can't be cancelled.
        $other = $this->employee();
        $theirs = $this->leave->request($other, ['type' => 'annual', 'start_date' => '2027-01-04', 'end_date' => '2027-01-04'], $other->user);
        $this->post(route('hr.leave.cancel', $theirs))->assertSessionHasErrors('leave');
    }

    public function test_payroll_pays_part_months_and_takes_off_unpaid_leave(): void
    {
        $full = $this->employee();
        $joiner = $this->employee(['joining_date' => '2026-11-16']);
        $absent = $this->employee();
        LeaveRequest::create(['employee_id' => $absent->id, 'type' => 'unpaid', 'start_date' => '2026-11-28', 'end_date' => '2026-12-02', 'days' => 5, 'status' => 'approved']);
        $this->employee(['joining_date' => '2026-12-01']); // not yet employed in November

        $run = $this->payroll->create(2026, 11, '2026-11-27', $this->user('HR'));
        $lines = $run->lines->keyBy('employee_id');
        $this->assertCount(3, $lines);
        $this->assertSame(1500000, $lines[$full->id]->net);
        // 16 to 30 November: 15 days of 30.
        $this->assertSame(15, $lines[$joiner->id]->days_paid);
        $this->assertSame(750000, $lines[$joiner->id]->net);
        // 28 to 30 November: 3 unpaid days of 15,000 / 30.
        $this->assertSame(3, $lines[$absent->id]->unpaid_days);
        $this->assertSame(150000, $lines[$absent->id]->unpaid_deduction);
        $this->assertSame(1350000, $lines[$absent->id]->net);
        $this->assertSame(1500000 + 750000 + 1350000, $run->net_total);
        $this->expectValidation(fn () => $this->payroll->create(2026, 11, '2026-11-27', $this->user('HR')), 'already');
    }

    public function test_leavers_get_gratuity_and_unused_leave(): void
    {
        $e = $this->employee(['joining_date' => '2023-01-01', 'basic_salary' => 900000, 'housing_allowance' => 0, 'transport_allowance' => 0,
            'leave_balance_as_of' => '2026-10-31', 'leave_opening_balance' => 10, 'leaving_date' => '2026-11-30', 'status' => 'left', 'leaving_reason' => 'resigned']);
        $run = $this->payroll->create(2026, 11, '2026-11-27', $this->user('HR'));
        $line = $run->lines->first();
        $this->assertSame($this->payroll->gratuity($e, '2026-11-30'), $line->gratuity);
        $this->assertEquals(12.5, $line->leave_encashment_days);
        $this->assertSame(375000, $line->leave_encashment); // 12.5 days of 9,000 / 30
        $this->assertSame(900000 + $line->gratuity + 375000, $line->net);

        // He isn't on December's payroll.
        $this->assertCount(0, $this->payroll->create(2026, 12, '2026-12-28', $this->user('HR'))->lines);
    }

    public function test_approval_posts_a_balanced_entry_with_the_gratuity_provision(): void
    {
        $hr = $this->user('HR');
        $finance = $this->user('Finance');
        $e = $this->employee(['joining_date' => '2024-11-30']);
        $advances = $this->acc('employee_advances');
        $run = $this->payroll->create(2026, 11, '2026-11-27', $hr);
        $this->payroll->updateLine($run->lines->first(), ['other_earnings' => 50000, 'other_earnings_note' => 'Overtime', 'advance_recovery' => 100000, 'other_deductions' => 0, 'deductions_note' => 'Advance']);

        // The preparer can't approve; Finance can.
        $this->assertFalse($this->payroll->canApprove($run, $hr));
        $this->expectValidation(fn () => $this->payroll->approve($run, $hr), 'Someone other');
        $run = $this->payroll->approve($run->fresh(), $finance);
        $this->assertSame('approved', $run->status);
        $this->assertStringStartsWith('PAY-', $run->number);

        $entry = $run->journalEntry()->with('lines')->first();
        $this->assertSame((int) $entry->lines->sum('debit'), (int) $entry->lines->sum('credit'));
        $this->assertSame(1450000, $this->balance($this->acc('salaries_payable')));
        $this->assertSame(-100000, $this->balance($advances));
        // Two years' service on 30 Nov: 42 days of 10,000 / 30.
        $this->assertSame((int) round(1000000 / 30 * 21 * 731 / 365), $this->balance($this->acc('gratuity_provision')));
        $this->assertSame($this->payroll->gratuityLiability('2026-11-30'), $this->balance($this->acc('gratuity_provision')));

        // Approved lines can't change.
        $this->expectValidation(fn () => $this->payroll->updateLine($run->lines()->first(), ['other_earnings' => 0, 'advance_recovery' => 0, 'other_deductions' => 0]), 'Reopen');

        // December only adds the month's growth in the provision.
        $dec = $this->payroll->approve($this->payroll->create(2026, 12, '2026-12-28', $hr), $finance);
        $this->assertSame($this->payroll->gratuityLiability('2026-12-31') - $this->payroll->gratuityLiability('2026-11-30'), $dec->gratuity_accrual);
        $this->assertSame($this->payroll->gratuityLiability('2026-12-31'), $this->balance($this->acc('gratuity_provision')));
    }

    public function test_reopen_reverses_and_paying_clears_salaries_payable(): void
    {
        $hr = $this->user('HR');
        $finance = $this->user('Finance');
        $this->employee();
        $run = $this->payroll->approve($this->payroll->create(2026, 11, '2026-11-27', $hr), $finance);
        $number = $run->number;

        $this->actingAs($finance)->post(route('hr.payroll.reopen', $run))->assertSessionHasNoErrors();
        $run->refresh();
        $this->assertSame('draft', $run->status);
        $this->assertSame(0, $this->balance($this->acc('salaries_payable')));
        $this->assertSame(0, $this->balance($this->acc('gratuity_provision')));

        $run = $this->payroll->approve($run, $finance);
        $this->assertSame($number, $run->number);
        $bank = Account::where('code', '1020')->value('id');
        $this->actingAs($finance)->post(route('hr.payroll.pay', $run), ['payment_date' => '2026-11-27', 'account_id' => $bank])->assertSessionHasNoErrors();
        $this->assertSame('paid', $run->fresh()->status);
        $this->assertSame(0, $this->balance($this->acc('salaries_payable')));
        $this->assertSame(-1500000, $this->balance($bank));
        $this->expectValidation(fn () => $this->payroll->reopen($run->fresh(), $finance), 'paid');
    }

    public function test_wps_salary_file(): void
    {
        $hr = $this->user('HR');
        $finance = $this->user('Finance');
        $this->employee();
        $this->employee(['payment_method' => 'cash', 'person_code' => null, 'iban' => null, 'bank_routing_code' => null]);
        $run = $this->payroll->create(2026, 11, '2026-11-27', $hr);
        $this->assertContains('Approve the payroll first.', $this->payroll->sifProblems($run));
        $run = $this->payroll->approve($run, $finance);

        $file = $this->payroll->sif($run, Carbon::parse('2026-11-26 14:05:09'));
        $this->assertSame('1000000123456261126140509.SIF', $file['name']);
        $rows = explode("\r\n", trim($file['content']));
        $this->assertCount(2, $rows); // one EDR (cash is left out) and the SCR
        $this->assertSame('EDR,10091234567890,803320101,AE070331234567890123456,2026-11-01,2026-11-30,30,15000.00,0.00,0', $rows[0]);
        $this->assertSame('SCR,1000000123456,803320101,2026-11-26,1405,112026,1,15000.00,AED,'.$run->number, $rows[1]);

        $this->actingAs($finance)->get(route('hr.payroll.sif', $run))->assertOk()->assertHeader('Content-Disposition');

        // A missing WPS detail stops the file and says whose.
        $run->lines()->where('payment_method', 'wps')->update(['iban' => 'AE00']);
        $this->assertNotEmpty(array_filter($this->payroll->sifProblems($run), fn ($p) => str_contains($p, 'IBAN')));
    }

    public function test_payslips_are_private(): void
    {
        $staff = $this->user();
        $e = $this->employee([], $staff);
        $colleague = $this->employee();
        $run = $this->payroll->create(2026, 11, '2026-11-27', $this->user('HR'));
        $mine = $run->lines()->where('employee_id', $e->id)->first();
        $theirs = $run->lines()->where('employee_id', $colleague->id)->first();

        $this->actingAs($staff)->get(route('hr.payslips.show', [$run, $mine]))->assertForbidden(); // still a draft
        $this->payroll->approve($run, $this->user('Finance'));
        $this->get(route('hr.payslips.show', [$run, $mine]))->assertOk()->assertSee('Net pay');
        $this->get(route('hr.payslips.show', [$run, $theirs]))->assertForbidden();
        $this->get(route('hr.payslips.mine'))->assertOk()->assertSee('November 2026');
        $this->get(route('hr.payroll.index'))->assertForbidden();
        $this->get(route('hr.staff.index'))->assertForbidden();
    }

    public function test_hr_adds_a_staff_record_with_checks(): void
    {
        $hr = $this->user('HR');
        $person = $this->user();
        $this->actingAs($hr)->post(route('hr.staff.store'), [
            'user_id' => $person->id, 'joining_date' => '2026-12-01', 'payment_method' => 'wps', 'basic_salary' => '8000',
            'iban' => 'AE070331234567890123457', 'annual_leave_days' => 30, 'status' => 'active',
        ])->assertSessionHasErrors(['iban', 'person_code', 'bank_routing_code']);

        $this->post(route('hr.staff.store'), [
            'user_id' => $person->id, 'joining_date' => '2026-12-01', 'payment_method' => 'wps', 'basic_salary' => '8,000',
            'housing_allowance' => '3000', 'person_code' => '10091234567890', 'bank_routing_code' => '803320101',
            'iban' => 'ae07 0331 2345 6789 0123 456', 'annual_leave_days' => 30, 'status' => 'active',
        ])->assertSessionHasNoErrors();
        $e = $person->fresh()->employee;
        $this->assertSame(800000, $e->basic_salary);
        $this->assertSame('AE070331234567890123456', $e->iban);
        $this->assertNotNull($person->fresh()->employee_code);

        $this->put(route('hr.staff.update', $e), ['joining_date' => '2026-12-01', 'payment_method' => 'cash', 'basic_salary' => '8000',
            'annual_leave_days' => 30, 'status' => 'left'])->assertSessionHasErrors(['leaving_date', 'leaving_reason']);
    }

    public function test_screens_load_for_each_role(): void
    {
        $this->seed(DemoSeeder::class);
        $run = PayrollRun::where('status', 'paid')->firstOrFail();
        $draft = PayrollRun::where('status', 'draft')->firstOrFail();
        $employee = Employee::firstOrFail();

        $this->actingAs(User::where('email', 'admin@example.com')->first());
        $this->get('/hr')->assertRedirect(route('hr.staff.index'));
        $this->get('/hr/staff/create')->assertRedirect(route('hr.staff.index'));
        $this->user();
        foreach (['/hr/staff', '/hr/staff?status=all', '/hr/staff/create', '/hr/staff/'.$employee->id, '/hr/staff/'.$employee->id.'/edit',
            '/hr/leave', '/hr/leave/approvals', '/hr/holidays', '/hr/payroll', '/hr/payroll/'.$run->id, '/hr/payroll/'.$draft->id,
            '/hr/payroll/'.$draft->id.'/lines/'.$draft->lines()->first()->id.'/edit', '/hr/payslips',
            '/hr/payroll/'.$run->id.'/payslips/'.$run->lines()->first()->id, '/admin/company'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->actingAs(User::where('email', 'lina@example.com')->first());
        $this->get('/hr')->assertRedirect(route('hr.leave.mine'));
        $this->get('/hr/payslips')->assertOk()->assertSee('November 2026');
        $this->get('/hr/payroll/'.$run->id)->assertForbidden();

        $this->actingAs(User::where('email', 'sara@example.com')->first());
        $this->get('/hr')->assertRedirect(route('hr.payroll.index'));
        $this->get('/hr/payroll/'.$draft->id)->assertOk()->assertSee('Approve and post');
    }

    private function expectValidation(callable $fn, string $contains): void
    {
        try {
            $fn();
            $this->fail('Expected a validation error containing: '.$contains);
        } catch (ValidationException $e) {
            $this->assertStringContainsString($contains, implode(' ', collect($e->errors())->flatten()->all()));
        }
    }
}
