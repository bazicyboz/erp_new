<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\Customer;
use App\Models\JournalLine;
use App\Models\Project;
use App\Models\SalesDocument;
use App\Models\TaxCode;
use App\Models\Timesheet;
use App\Models\TimesheetEntry;
use App\Models\User;
use App\Services\Projects;
use App\Services\Sales;
use App\Support\Hours;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProjectsTest extends TestCase
{
    use RefreshDatabase;

    private Projects $projects;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Company::current()->update(['emirate' => 'Dubai', 'vat_registered' => true, 'trn' => '100123456700003']);
        $this->projects = app(Projects::class);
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

    private function customer(): Customer
    {
        return Customer::create(['name' => 'Gulf Logistics', 'emirate' => 'Abu Dhabi', 'country' => Customer::UAE, 'payment_terms_days' => 30, 'trn' => '100345678900003']);
    }

    private function project(array $attrs = [], array $members = []): Project
    {
        $project = Project::create($attrs + [
            'code' => 'PRJ-'.random_int(1000, 9999), 'name' => 'Tracking app', 'customer_id' => $this->customer()->id,
            'status' => 'active', 'billing_type' => 'time', 'hourly_rate' => 35000,
        ]);
        $project->members()->sync($members);
        $project->tasks()->create(['name' => 'Development']);
        $project->tasks()->create(['name' => 'Internal review', 'is_billable' => false]);

        return $project;
    }

    private function week(User $user, Project $project, array $days, string $monday = '2026-12-07', ?string $task = 'Development'): Timesheet
    {
        $sheet = $this->projects->sheetFor($user, $monday);

        return $this->projects->saveWeek($sheet, [[
            'project_id' => $project->id,
            'project_task_id' => $task ? $project->tasks()->where('name', $task)->value('id') : null,
            'is_billable' => true,
            'days' => $days,
        ]]);
    }

    public function test_hours_are_read_as_decimals_or_hours_and_minutes(): void
    {
        $this->assertSame(450, Hours::parse('7.5'));
        $this->assertSame(450, Hours::parse('7,5'));
        $this->assertSame(450, Hours::parse('7:30'));
        $this->assertSame(15, Hours::parse('.25'));
        $this->assertSame(0, Hours::parse(''));
        $this->assertNull(Hours::parse('7h'));
        $this->assertNull(Hours::parse('100'));
        $this->assertSame('7.5', Hours::format(450));
        $this->assertSame('0.33', Hours::format(20));
        $this->assertSame(17500, Hours::value(30, 35000));
    }

    public function test_a_week_saves_one_entry_per_day_and_any_day_finds_the_same_sheet(): void
    {
        $lina = $this->user();
        $project = $this->project();
        $sheet = $this->week($lina, $project, ['7.5', '8', '', '6:30', '4']);

        $this->assertSame(4, $sheet->entries()->count());
        $this->assertSame(26 * 60, $sheet->total_minutes);
        $this->assertSame('2026-12-07', $sheet->getRawOriginal('week_start'));
        $this->assertTrue($sheet->is($this->projects->sheetFor($lina, '2026-12-11')));
        $this->assertSame('2026-12-10', TimesheetEntry::where('minutes', 390)->first()->work_date->toDateString());
    }

    public function test_a_week_rejects_bad_hours_too_many_hours_and_projects_you_are_not_on(): void
    {
        $lina = $this->user();
        $mine = $this->project();
        $theirs = $this->project([], [$this->user()->id => ['hourly_rate' => null]]);
        $sheet = $this->projects->sheetFor($lina, '2026-12-07');

        foreach ([
            [['project_id' => $mine->id, 'project_task_id' => null, 'days' => ['seven']]],
            [['project_id' => $mine->id, 'project_task_id' => null, 'days' => ['20']], ['project_id' => $mine->id, 'project_task_id' => null, 'note' => 'x', 'days' => ['6']]],
            [['project_id' => $theirs->id, 'project_task_id' => null, 'days' => ['8']]],
            [['project_id' => $mine->id, 'project_task_id' => $theirs->tasks()->value('id'), 'days' => ['8']]],
        ] as $rows) {
            try {
                $this->projects->saveWeek($sheet, $rows);
                $this->fail('The week should have been refused.');
            } catch (ValidationException) {
                $this->assertSame(0, $sheet->entries()->count());
            }
        }
    }

    public function test_internal_projects_and_non_billable_tasks_are_never_billable(): void
    {
        $lina = $this->user();
        $internal = $this->project(['billing_type' => 'internal', 'customer_id' => null, 'hourly_rate' => 0]);
        $client = $this->project();
        $this->week($lina, $internal, ['4']);
        $this->week($lina, $client, ['', '3'], '2026-12-07', 'Internal review');

        $this->assertSame(0, TimesheetEntry::where('is_billable', true)->count());
    }

    public function test_submit_approve_reject_and_nobody_approves_their_own_week(): void
    {
        $lina = $this->user();
        $lead = $this->user('Project Lead');
        $project = $this->project();
        $sheet = $this->week($lina, $project, ['8']);

        $this->projects->submit($sheet);
        $this->assertFalse($sheet->isEditable());
        $this->expectValidation(fn () => $this->projects->saveWeek($sheet, []));

        $this->projects->reject($sheet, $lead, 'Add the Tuesday hours');
        $this->assertSame('rejected', $sheet->fresh()->status);
        $this->projects->submit($sheet->fresh());
        $this->projects->approve($sheet->fresh(), $lead);
        $this->assertSame('approved', $sheet->fresh()->status);

        $own = $this->week($lead, $project, ['6']);
        $this->projects->submit($own);
        $this->expectValidation(fn () => $this->projects->approve($own->fresh(), $lead));
        $this->expectValidation(fn () => $this->projects->approve($own->fresh(), $lina));
    }

    public function test_approved_billable_hours_become_a_draft_invoice_at_each_persons_rate(): void
    {
        $lina = $this->user();
        $senior = $this->user();
        $project = $this->project([], [$lina->id => ['hourly_rate' => null], $senior->id => ['hourly_rate' => 45000]]);
        $lead = $this->user('Project Lead');
        foreach ([[$lina, ['8', '7.5']], [$senior, ['2']]] as [$who, $days]) {
            $sheet = $this->week($who, $project, $days);
            $this->projects->submit($sheet);
            $this->projects->approve($sheet, $lead);
        }
        $waiting = $this->week($this->user(), $this->project(), ['5']);
        $this->projects->submit($waiting);
        $this->week($lina, $project, ['', '', '', '3'], '2026-11-30', 'Internal review');

        $invoice = $this->projects->billHours($project, null, $this->user('Finance'));

        $this->assertSame('draft', $invoice->status);
        $this->assertSame($project->id, $invoice->project_id);
        $this->assertSame(2, $invoice->lines()->count());
        $this->assertSame((int) (15.5 * 35000 + 2 * 45000), $invoice->subtotal);
        $this->assertSame((int) round($invoice->subtotal * 0.05), $invoice->vat_total);
        $this->assertSame(3, TimesheetEntry::where('sales_document_id', $invoice->id)->count());
        $this->assertSame(0, $this->projects->unbilled($project)->count());
        $this->expectValidation(fn () => $this->projects->billHours($project, null, null));
    }

    public function test_deleting_the_draft_or_voiding_the_invoice_makes_hours_billable_again(): void
    {
        $sales = app(Sales::class);
        $lina = $this->user();
        $project = $this->project();
        $sheet = $this->week($lina, $project, ['8']);
        $this->projects->submit($sheet);
        $this->projects->approve($sheet, $this->user('Project Lead'));

        $draft = $this->projects->billHours($project, null, null);
        $sales->deleteDraft($draft);
        $this->assertSame(1, $this->projects->unbilled($project)->count());

        $invoice = $sales->issue($this->projects->billHours($project, null, null), null);
        $this->assertSame(0, $this->projects->unbilled($project)->count());
        $this->expectValidation(fn () => $this->projects->unapprove($sheet->fresh(), User::role('Director')->first() ?? $this->user('Director')));

        $sales->void($invoice, '2026-12-18', 'Wrong rate', null);
        $this->assertSame(1, $this->projects->unbilled($project)->count());
    }

    public function test_bill_up_to_a_date_leaves_later_hours_for_the_next_invoice(): void
    {
        $lina = $this->user();
        $project = $this->project();
        $lead = $this->user('Project Lead');
        foreach (['2026-11-30', '2026-12-07'] as $monday) {
            $sheet = $this->week($lina, $project, ['8'], $monday);
            $this->projects->submit($sheet);
            $this->projects->approve($sheet, $lead);
        }

        $invoice = $this->projects->billHours($project, '2026-12-06', null);

        $this->assertSame(8 * 35000, $invoice->subtotal);
        $this->assertSame(480, $this->projects->unbilled($project)->sum('minutes'));
    }

    public function test_project_profit_uses_issued_invoices_less_credit_notes_and_approved_labour_cost(): void
    {
        $sales = app(Sales::class);
        $lina = $this->user('Staff', ['hourly_cost' => 12000]);
        $project = $this->project(['billing_type' => 'fixed', 'contract_value' => 10000000, 'hourly_rate' => 0, 'budget_hours' => 20]);
        $sheet = $this->week($lina, $project, ['8', '8']);
        $this->projects->submit($sheet);
        $this->projects->approve($sheet, $this->user('Project Lead'));
        $this->week($this->user(), $project, ['4'], '2026-12-14');

        $account = Account::where('code', '4010')->value('id');
        $tax = TaxCode::where('code', 'S-SR')->value('id');
        $invoice = $sales->issue($sales->save(null, 'invoice', ['customer_id' => $project->customer_id, 'project_id' => $project->id, 'issue_date' => '2026-12-10'],
            [['description' => 'Milestone 1', 'quantity' => '1', 'unit_price' => 4000000, 'account_id' => $account, 'tax_code_id' => $tax]], null), null);
        $sales->creditNote($invoice, '2026-12-12', 'Scope cut', [['line_id' => $invoice->lines()->value('id'), 'quantity' => '0.25']], null);

        $stats = $this->projects->stats($project);

        $this->assertSame(3000000, $stats['revenue']);
        $this->assertSame(16 * 12000, $stats['labour_cost']);
        $this->assertSame(3000000 - 192000, $stats['profit']);
        $this->assertSame(7000000, $stats['contract_left']);
        $this->assertSame(20 * 60, $stats['logged_minutes']);
        $this->assertSame(100, $stats['budget_used']);
        $this->assertSame(0, $stats['unbilled']);
        $this->assertSame($project->id, SalesDocument::where('type', 'credit_note')->value('project_id'));
    }

    public function test_staff_fill_in_and_send_their_week_through_the_screen(): void
    {
        $lina = $this->user();
        $project = $this->project([], [$lina->id => ['hourly_rate' => null]]);

        $this->actingAs($lina)->get('/projects')->assertRedirect(route('projects.timesheet'));
        $this->actingAs($lina)->get('/projects/list')->assertForbidden();
        $this->actingAs($lina)->get('/projects/timesheet')->assertOk()->assertSee($project->name);

        $this->actingAs($lina)->put('/projects/timesheet', [
            'week' => '2026-12-16', 'action' => 'submit',
            'rows' => [['project_id' => $project->id, 'project_task_id' => $project->tasks()->value('id'), 'is_billable' => '1', 'note' => 'API work', 'days' => ['8', '7:30', '', '', '6']]],
        ])->assertRedirect(route('projects.timesheet', ['week' => '2026-12-14']));

        $sheet = Timesheet::firstOrFail();
        $this->assertSame('submitted', $sheet->status);
        $this->assertSame(1290, $sheet->total_minutes);

        $lead = $this->user('Project Lead');
        $this->actingAs($lead)->get('/projects/approvals')->assertOk()->assertSee($lina->name);
        $this->actingAs($lead)->post("/projects/timesheets/{$sheet->id}/approve")->assertRedirect(route('projects.approvals'));
        $this->assertSame('approved', $sheet->fresh()->status);
        $this->actingAs($this->user())->get("/projects/timesheets/{$sheet->id}")->assertForbidden();
        $this->actingAs($lina)->post("/projects/timesheets/{$sheet->id}/approve")->assertForbidden();
    }

    public function test_a_project_lead_creates_a_project_with_members_and_rates(): void
    {
        $lead = $this->user('Project Lead');
        $lina = $this->user();
        $customer = $this->customer();

        $this->actingAs($lead)->post('/projects/list', [
            'name' => 'Warehouse app', 'customer_id' => $customer->id, 'status' => 'active', 'billing_type' => 'time',
            'hourly_rate' => '375', 'budget_hours' => '250',
            'members' => [$lina->id => ['on' => '1', 'rate' => '400.50'], $lead->id => ['on' => '0', 'rate' => '']],
        ])->assertRedirect();

        $project = Project::firstOrFail();
        $this->assertSame('PRJ-0001', $project->code);
        $this->assertSame(37500, $project->hourly_rate);
        $this->assertSame(40050, $project->rateFor($lina->id));
        $this->assertSame(37500, $project->rateFor($lead->id));
        $this->assertCount(4, $project->tasks);

        $this->actingAs($lead)->post('/projects/list', ['name' => 'No customer', 'status' => 'active', 'billing_type' => 'time'])
            ->assertSessionHasErrors('customer_id');
        $this->actingAs($lead)->post('/projects/list', ['name' => 'Fixed', 'customer_id' => $customer->id, 'status' => 'active', 'billing_type' => 'fixed'])
            ->assertSessionHasErrors('contract_value');
        $this->actingAs($this->user())->get('/projects/new')->assertForbidden();
    }

    public function test_every_project_screen_loads_for_a_director(): void
    {
        $director = $this->user('Director', ['hourly_cost' => 25000]);
        $project = $this->project([], [$director->id => ['hourly_rate' => 50000]]);
        $sheet = $this->week($director, $project, ['8', '4']);
        $this->projects->submit($sheet);
        $this->projects->approve($sheet, $director);

        foreach (['/projects/list', '/projects/list?status=all', "/projects/{$project->id}", '/projects/new', "/projects/{$project->id}/edit",
            "/projects/{$project->id}/bill", '/projects/timesheet', '/projects/timesheet?week=2026-12-07', '/projects/approvals',
            "/projects/timesheets/{$sheet->id}", '/projects/hours', '/projects/hours?month=2026-12&approved=1', '/sales/invoices/create'] as $url) {
            $this->actingAs($director)->get($url)->assertOk();
        }

        $this->actingAs($director)->post("/projects/{$project->id}/bill")->assertRedirect();
        $invoice = SalesDocument::firstOrFail();
        $this->actingAs($director)->get("/sales/invoices/{$invoice->id}")->assertOk()->assertSee($project->code);
        $this->assertSame(0, JournalLine::count(), 'A draft invoice must not touch the books.');
    }

    private function expectValidation(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected the action to be refused.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }
}
