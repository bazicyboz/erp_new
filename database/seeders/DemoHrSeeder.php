<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Leave;
use App\Services\Ledger;
use App\Services\Payroll;
use App\Support\Money;
use Illuminate\Database\Seeder;

/** Sample staff records, leave and three months of payroll, for local testing and screenshots only. */
class DemoHrSeeder extends Seeder
{
    public function run(Leave $leave, Payroll $payroll, Ledger $ledger): void
    {
        $u = fn (string $name) => User::where('email', $name.'@example.com')->firstOrFail();
        $omar = $u('omar');
        $sara = $u('sara');

        Company::current()->update(['mohre_employer_id' => '1000000123456', 'wps_bank_routing_code' => '803320101']);
        User::where('email', 'lina@example.com')->update(['manager_id' => $u('priya')->id]);
        User::where('email', 'fatima@example.com')->update(['manager_id' => $u('priya')->id]);

        foreach ([
            ['2026-12-02', 'Eid Al Etihad (National Day)'], ['2026-12-03', 'Eid Al Etihad (National Day)'],
            ['2027-01-01', 'New Year\'s Day'], ['2027-03-09', 'Eid Al Fitr (expected date)'], ['2027-03-10', 'Eid Al Fitr (expected date)'],
            ['2027-03-11', 'Eid Al Fitr (expected date)'], ['2027-05-15', 'Arafat Day (expected date)'], ['2027-05-16', 'Eid Al Adha (expected date)'],
        ] as [$date, $name]) {
            Holiday::create(['date' => $date, 'name' => $name]);
        }

        $n = 0;
        $people = [
            // email, nationality, joined, basic, housing, transport, other, extra fields
            ['admin', 'Emirati', '2017-03-01', '30000', '12000', '3000', '0', ['leave_balance_as_of' => '2026-09-30', 'leave_opening_balance' => 18.5, 'passport_expiry' => '2031-05-10']],
            ['sara', 'Lebanese', '2019-06-15', '18000', '7500', '1500', '0', ['visa_expiry' => '2028-06-14', 'emirates_id_expiry' => '2028-06-14', 'leave_opening_balance' => 12]],
            ['omar', 'Jordanian', '2022-02-01', '12000', '5000', '1000', '0', ['visa_expiry' => '2027-02-05', 'emirates_id_expiry' => '2027-02-05', 'leave_opening_balance' => 21]],
            ['priya', 'Indian', '2020-09-01', '20000', '8000', '1500', '0', ['visa_expiry' => '2028-08-31', 'leave_opening_balance' => 9]],
            ['james', 'British', '2024-04-14', '11000', '4500', '1000', '1500', ['visa_expiry' => '2028-04-13', 'notes' => 'Other allowance is the sales phone and car parking.', 'leave_opening_balance' => 14]],
            ['lina', 'Egyptian', '2025-07-06', '10000', '4000', '1000', '0', ['visa_expiry' => '2027-01-20', 'emirates_id_expiry' => '2027-01-20', 'leave_opening_balance' => 10]],
            ['arjun', 'Indian', '2023-01-09', '9500', '4000', '1000', '0', ['status' => 'left', 'leaving_date' => '2026-11-20', 'leaving_reason' => 'resigned', 'leave_opening_balance' => 8.5]],
            ['fatima', 'Pakistani', '2026-08-03', '8000', '3000', '800', '0', ['probation_end_date' => '2027-02-02', 'visa_expiry' => '2028-08-02']],
        ];
        $staff = [];
        foreach ($people as [$email, $nationality, $joined, $basic, $housing, $transport, $other, $extra]) {
            $n++;
            if (isset($extra['leave_opening_balance'])) {
                $extra['leave_balance_as_of'] ??= '2026-09-30';
            }
            $staff[$email] = Employee::create($extra + [
                'user_id' => $u($email)->id, 'nationality' => $nationality, 'joining_date' => $joined,
                'basic_salary' => Money::parse($basic), 'housing_allowance' => Money::parse($housing),
                'transport_allowance' => Money::parse($transport), 'other_allowance' => Money::parse($other),
                'payment_method' => 'wps', 'person_code' => sprintf('1009%010d', 4821300 + $n * 137),
                'bank_routing_code' => ['803320101', '302620122', '600310101'][$n % 3],
                'iban' => self::iban(['033', '026', '035'][$n % 3], sprintf('%016d', 1012345678 + $n * 7919)),
            ]);
        }

        // A salary advance paid to James in September, recovered from November's pay.
        $ledger->record(['entry_date' => '2026-09-15', 'reference' => 'ADV-JC', 'memo' => 'Salary advance to James Carter'], [
            ['account_id' => Account::bySubtype('employee_advances')->id, 'description' => 'James Carter', 'debit' => 300000, 'credit' => 0],
            ['account_id' => Account::where('code', '1020')->value('id'), 'description' => 'Salary advance', 'debit' => 0, 'credit' => 300000],
        ], $sara);

        $ask = fn (string $who, string $type, string $from, string $to, ?string $reason = null) => $leave->request($staff[$who], ['type' => $type, 'start_date' => $from, 'end_date' => $to, 'reason' => $reason], $u($who));
        $ok = fn ($request, string $by = 'priya') => $leave->approve($request, $u($by));

        // Past leave, approved before the payroll that it affects.
        $ok($ask('priya', 'annual', '2026-10-12', '2026-10-16', 'Family visit'), 'admin');
        $ok($ask('arjun', 'annual', '2026-08-10', '2026-08-20'));
        $ok($ask('lina', 'unpaid', '2026-11-24', '2026-11-26', 'Personal matter'));

        $run = fn (int $month, string $payDate) => $payroll->create(2026, $month, $payDate, $omar);
        $oct = $run(10, '2026-10-28');
        $payroll->approve($oct, $sara);
        $oct->forceFill(['approved_at' => '2026-10-26 10:00:00'])->save();
        $payroll->pay($oct, ['payment_date' => '2026-10-28', 'account_id' => Account::where('code', '1020')->value('id'), 'reference' => 'WPS-OCT'], $sara);

        $nov = $run(11, '2026-11-27');
        $line = fn (PayrollRun $r, string $who) => $r->lines()->where('employee_id', $staff[$who]->id)->firstOrFail();
        $payroll->updateLine($line($nov, 'priya'), ['other_earnings' => Money::parse('5000'), 'other_earnings_note' => 'Project delivery bonus', 'advance_recovery' => 0, 'other_deductions' => 0]);
        $payroll->updateLine($line($nov, 'james'), ['other_earnings' => 0, 'advance_recovery' => Money::parse('1000'), 'other_deductions' => 0, 'deductions_note' => 'Advance of 3,000, first of three']);
        $payroll->approve($nov, $sara);
        $nov->forceFill(['approved_at' => '2026-11-25 10:00:00'])->save();
        $payroll->pay($nov, ['payment_date' => '2026-11-27', 'account_id' => Account::where('code', '1020')->value('id'), 'reference' => 'WPS-NOV'], $sara);

        // Recent and coming leave.
        $ok($ask('james', 'sick', '2026-12-08', '2026-12-09', 'Doctor\'s note given to HR'), 'omar');
        $ok($ask('omar', 'annual', '2026-12-22', '2026-12-24', 'Short break'), 'admin');
        $ask('sara', 'annual', '2026-12-28', '2027-01-03', 'New Year with family');
        $ask('lina', 'annual', '2027-01-11', '2027-01-14', 'Trip home');
        $declined = $ask('james', 'annual', '2027-01-05', '2027-01-06');
        $leave->reject($declined, $u('omar'), 'Sales kickoff that week. Could you move it to the week after?');

        // December is being prepared.
        $dec = $run(12, '2026-12-28');
        $payroll->updateLine($line($dec, 'lina'), ['other_earnings' => Money::parse('1200'), 'other_earnings_note' => 'Weekend release support, 2 days', 'advance_recovery' => 0, 'other_deductions' => 0]);
        $payroll->updateLine($line($dec, 'james'), ['other_earnings' => 0, 'advance_recovery' => Money::parse('1000'), 'other_deductions' => 0, 'deductions_note' => 'Advance of 3,000, second of three']);
    }

    /** A UAE IBAN with correct check digits, for sample data. */
    private static function iban(string $bank, string $account): string
    {
        $digits = $bank.$account.'1014'.'00';
        $remainder = 0;
        foreach (str_split($digits, 7) as $chunk) {
            $remainder = (int) ($remainder.$chunk) % 97;
        }

        return 'AE'.str_pad((string) (98 - $remainder), 2, '0', STR_PAD_LEFT).$bank.$account;
    }
}
