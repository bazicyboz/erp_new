<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\TaxCode;
use App\Models\User;
use App\Services\Ledger;
use Illuminate\Database\Seeder;

/** Sample entries for October to December 2026, for local testing and screenshots only. */
class DemoAccountingSeeder extends Seeder
{
    public function run(Ledger $ledger): void
    {
        if (JournalEntry::exists()) {
            return;
        }
        $user = User::where('email', 'sara@example.com')->first();
        $acc = fn (string $code) => Account::where('code', $code)->value('id');
        $tax = fn (string $code) => TaxCode::where('code', $code)->value('id');
        $line = fn (string $code, int $dr, int $cr, ?string $text = null, ?string $taxCode = null, ?string $emirate = null) => [
            'account_id' => $acc($code), 'description' => $text, 'debit' => $dr * 100, 'credit' => $cr * 100,
            'tax_code_id' => $taxCode ? $tax($taxCode) : null, 'emirate' => $emirate,
        ];
        $post = fn (string $date, string $memo, array $lines, ?string $ref = null) => $ledger->record(['entry_date' => $date, 'memo' => $memo, 'reference' => $ref], $lines, $user);

        $post('2026-10-01', 'Share capital paid in', [$line('1020', 300000, 0), $line('3010', 0, 300000)]);
        $post('2026-10-02', 'Office rent, Q4 (commercial rent, 5% VAT)', [$line('6100', 45000, 0, 'Business Bay office', 'P-SR'), $line('1020', 0, 47250)], 'LL-2210');
        $post('2026-10-08', 'Invoice: Al Noor Trading, CRM build phase 1', [$line('1100', 126000, 0), $line('4010', 0, 120000, 'CRM build phase 1', 'S-SR', 'Dubai')], 'INV-2026-0001');
        $post('2026-10-15', 'Invoice: Gulf Logistics, consulting October', [$line('1100', 47250, 0), $line('4020', 0, 45000, 'Process review', 'S-SR', 'Abu Dhabi')], 'INV-2026-0002');
        $post('2026-10-20', 'Invoice: Berlin client, API work (export of services)', [$line('1100', 38000, 0), $line('4010', 0, 38000, 'API integration', 'S-ZR')], 'INV-2026-0003');
        $post('2026-10-28', 'October salaries via WPS', [$line('6010', 165000, 0, 'Basic salaries', 'P-OOS'), $line('6020', 60000, 0, 'Allowances', 'P-OOS'), $line('1020', 0, 225000)], 'PAY-2026-10');
        $post('2026-10-30', 'Cloud hosting, US supplier (reverse charge)', [$line('6210', 6200, 0, 'Hosting October', 'P-RC'), $line('1020', 0, 6200)], 'AWS-OCT');
        $post('2026-11-03', 'Invoice: Abu Dhabi Ports, data platform phase 1', [$line('1100', 157500, 0), $line('4010', 0, 150000, 'Data platform phase 1', 'S-SR', 'Abu Dhabi')], 'INV-2026-0004');
        $post('2026-11-05', 'Laptops for new hires', [$line('1500', 18400, 0, '4 laptops', 'P-SR'), $line('2010', 0, 19320)], 'BILL-2026-0001');
        $post('2026-11-10', 'Payment from Al Noor Trading', [$line('1020', 126000, 0), $line('1100', 0, 126000)], 'RCPT-118');
        $post('2026-11-18', 'Invoice: Sharjah Health, support contract', [$line('1100', 31500, 0), $line('4030', 0, 30000, 'Support Nov to Jan', 'S-SR', 'Sharjah')], 'INV-2026-0005');
        $post('2026-11-22', 'Subcontractor: UI design', [$line('5010', 22000, 0, 'Design sprint', 'P-SR'), $line('2010', 0, 23100)], 'BILL-2026-0002');
        $post('2026-11-27', 'November salaries via WPS', [$line('6010', 165000, 0, 'Basic salaries', 'P-OOS'), $line('6020', 60000, 0, 'Allowances', 'P-OOS'), $line('1020', 0, 225000)], 'PAY-2026-11');
        $post('2026-11-30', 'Cloud hosting, US supplier (reverse charge)', [$line('6210', 6350, 0, 'Hosting November', 'P-RC'), $line('1020', 0, 6350)], 'AWS-NOV');
        $post('2026-12-01', 'Invoice: Emirates Retail, mobile app milestone', [$line('1100', 189000, 0), $line('4010', 0, 180000, 'Mobile app milestone 2', 'S-SR', 'Dubai')], 'INV-2026-0006');
        $post('2026-12-02', 'Payment from Abu Dhabi Ports', [$line('1020', 157500, 0), $line('1100', 0, 157500)], 'RCPT-127');
        $post('2026-12-03', 'Software subscriptions', [$line('6200', 4800, 0, 'Dev tools', 'P-SR'), $line('1020', 0, 5040)]);
        $post('2026-12-08', 'Invoice: Al Noor Trading, CRM build phase 2', [$line('1100', 89250, 0), $line('4010', 0, 85000, 'CRM build phase 2', 'S-SR', 'Dubai')], 'INV-2026-0007');
        $post('2026-12-10', 'Visa renewals', [$line('6050', 9600, 0, '3 visa renewals', 'P-OOS'), $line('1020', 0, 9600)]);
        $post('2026-12-12', 'Paid the laptops bill', [$line('2010', 19320, 0), $line('1020', 0, 19320)], 'BILL-2026-0001');
        $post('2026-12-15', 'Payment from Gulf Logistics', [$line('1020', 47250, 0), $line('1100', 0, 47250)], 'RCPT-131');

        $post('2026-12-16', 'Payment from Emirates Retail', [$line('1020', 189000, 0), $line('1100', 0, 189000)], 'RCPT-134');

        $ledger->saveDraft(null, ['entry_date' => '2026-12-17', 'memo' => 'Gratuity provision, December (draft for review)'],
            [$line('6030', 14200, 0), $line('2300', 0, 14200)], $user);
    }
}
