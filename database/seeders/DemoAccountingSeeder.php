<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\Customer;
use App\Models\JournalEntry;
use App\Models\TaxCode;
use App\Models\User;
use App\Services\Ledger;
use App\Services\Sales;
use Illuminate\Database\Seeder;

/** Sample customers, invoices, payments and entries for October to December 2026, for local testing and screenshots only. */
class DemoAccountingSeeder extends Seeder
{
    public function run(Ledger $ledger, Sales $sales): void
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

        $c = $this->customers();
        $sale = function (string $date, string $customer, array $lines, ?string $ref = null) use ($sales, $c, $acc, $tax, $user) {
            $customer = $c[$customer];
            $doc = $sales->save(null, 'invoice', ['customer_id' => $customer->id, 'issue_date' => $date, 'reference' => $ref], array_map(fn ($l) => [
                'description' => $l[0], 'quantity' => (string) $l[1], 'unit_price' => $l[2] * 100,
                'account_id' => $acc($l[3]), 'tax_code_id' => $tax($l[4] ?? $customer->defaultTaxCode?->code ?? ($customer->isInUae() ? 'S-SR' : 'S-ZR')),
            ], $lines), $user);
            $doc = $sales->issue($doc, $user);
            $doc->update(['sent_at' => $date.' 10:00:00']);

            return $doc;
        };
        $paid = fn (string $date, string $customer, int $aed, string $ref) => $sales->receivePayment([
            'customer_id' => $c[$customer]->id, 'payment_date' => $date, 'account_id' => $acc('1020'),
            'amount' => $aed * 100, 'method' => 'bank_transfer', 'reference' => $ref,
        ], [], $user);

        $post('2026-10-01', 'Share capital paid in', [$line('1020', 300000, 0), $line('3010', 0, 300000)]);
        $post('2026-10-02', 'Office rent, Q4 (commercial rent, 5% VAT)', [$line('6100', 45000, 0, 'Business Bay office', 'P-SR'), $line('1020', 0, 47250)], 'LL-2210');
        $sale('2026-10-08', 'alnoor', [['CRM build phase 1', 1, 120000, '4010']], 'PO-4471');
        $sale('2026-10-15', 'gulf', [['Process review, October (hours)', 60, 750, '4020']]);
        $sale('2026-10-20', 'nordlicht', [['API integration', 1, 38000, '4010']], 'NL-2026-118');
        $post('2026-10-28', 'October salaries via WPS', [$line('6010', 165000, 0, 'Basic salaries', 'P-OOS'), $line('6020', 60000, 0, 'Allowances', 'P-OOS'), $line('1020', 0, 225000)], 'PAY-2026-10');
        $post('2026-10-30', 'Cloud hosting, US supplier (reverse charge)', [$line('6210', 6200, 0, 'Hosting October', 'P-RC'), $line('1020', 0, 6200)], 'AWS-OCT');
        $sale('2026-11-03', 'harbour', [['Data platform phase 1', 1, 150000, '4010']], 'CHS/PO/0912');
        $post('2026-11-05', 'Laptops for new hires', [$line('1500', 18400, 0, '4 laptops', 'P-SR'), $line('2010', 0, 19320)], 'BILL-2026-0001');
        $paid('2026-11-10', 'alnoor', 126000, 'FT2611-0381');
        $support = $sale('2026-11-18', 'sharjah', [['Support and maintenance, Nov to Jan (months)', 3, 10000, '4030']]);
        $post('2026-11-22', 'Subcontractor: UI design', [$line('5010', 22000, 0, 'Design sprint', 'P-SR'), $line('2010', 0, 23100)], 'BILL-2026-0002');
        $post('2026-11-27', 'November salaries via WPS', [$line('6010', 165000, 0, 'Basic salaries', 'P-OOS'), $line('6020', 60000, 0, 'Allowances', 'P-OOS'), $line('1020', 0, 225000)], 'PAY-2026-11');
        $post('2026-11-30', 'Cloud hosting, US supplier (reverse charge)', [$line('6210', 6350, 0, 'Hosting November', 'P-RC'), $line('1020', 0, 6350)], 'AWS-NOV');
        $sale('2026-12-01', 'palm', [['Mobile app milestone 2', 1, 180000, '4010']], 'PRG-77120');
        $paid('2026-12-02', 'harbour', 157500, 'TT-88213');
        $post('2026-12-03', 'Software subscriptions', [$line('6200', 4800, 0, 'Dev tools', 'P-SR'), $line('1020', 0, 5040)]);
        $sale('2026-12-08', 'alnoor', [['CRM build phase 2', 1, 85000, '4010']], 'PO-4502');
        $post('2026-12-10', 'Visa renewals', [$line('6050', 9600, 0, '3 visa renewals', 'P-OOS'), $line('1020', 0, 9600)]);
        $post('2026-12-12', 'Paid the laptops bill', [$line('2010', 19320, 0), $line('1020', 0, 19320)], 'BILL-2026-0001');
        $sales->creditNote($support, '2026-12-14', 'Support paused for two weeks in December at your request',
            [['line_id' => $support->lines()->value('id'), 'quantity' => '0.5']], $user);
        $paid('2026-12-15', 'gulf', 47250, 'FT2612-1190');
        $paid('2026-12-16', 'palm', 189000, 'FT2612-1244');

        // Quotations and a draft invoice, which don't touch the books.
        $quote = fn (string $date, string $customer, string $status, array $lines, ?string $notes = null) => tap($sales->save(null, 'quotation', [
            'customer_id' => $c[$customer]->id, 'issue_date' => $date, 'notes' => $notes,
        ], array_map(fn ($l) => ['description' => $l[0], 'quantity' => (string) $l[1], 'unit_price' => $l[2] * 100, 'account_id' => $acc($l[3]), 'tax_code_id' => $tax('S-SR')], $lines), $user),
            fn ($q) => $status === 'draft' ? null : $sales->setQuotationStatus($q, $status));
        $quote('2026-11-20', 'gulf', 'declined', [['Warehouse app discovery', 1, 40000, '4020']]);
        $quote('2026-12-04', 'palm', 'accepted', [['App support, 2027 (months)', 12, 9500, '4030'], ['Annual discount', 1, -6000, '4030']], 'Billed quarterly in advance.');
        $quote('2026-12-11', 'alnoor', 'sent', [['CRM build phase 3: reporting', 1, 95000, '4010'], ['Training, two half-day sessions', 2, 3500, '4020']]);
        $sales->save(null, 'invoice', ['customer_id' => $c['harbour']->id, 'issue_date' => '2026-12-17', 'reference' => 'CHS/PO/0977'],
            [['description' => 'Data platform phase 2, first milestone', 'quantity' => '1', 'unit_price' => 7500000, 'account_id' => $acc('4010'), 'tax_code_id' => $tax('S-SR')]], $user);

        $ledger->saveDraft(null, ['entry_date' => '2026-12-17', 'memo' => 'Gratuity provision, December (draft for review)'],
            [$line('6030', 14200, 0), $line('2300', 0, 14200)], $user);
    }

    /** @return array<string, Customer> */
    private function customers(): array
    {
        $make = fn (array $a) => Customer::create($a + ['country' => Customer::UAE, 'payment_terms_days' => 30]);

        return [
            'alnoor' => $make(['name' => 'Al Noor Trading', 'legal_name' => 'Al Noor General Trading LLC', 'trn' => '100234567800003', 'emirate' => 'Dubai',
                'address' => 'Office 702, Al Qusais Plaza, Dubai', 'contact_name' => 'Rashid Al Mansoori', 'email' => 'accounts@alnoor.example']),
            'gulf' => $make(['name' => 'Gulf Logistics', 'legal_name' => 'Gulf Logistics Services LLC', 'trn' => '100345678900003', 'emirate' => 'Abu Dhabi',
                'address' => 'Mussafah M-26, Abu Dhabi', 'contact_name' => 'Neha Kapoor', 'email' => 'ap@gulflogistics.example']),
            'nordlicht' => $make(['name' => 'Nordlicht Software', 'legal_name' => 'Nordlicht Software GmbH', 'country' => 'Germany', 'payment_terms_days' => 15,
                'address' => 'Torstrasse 140, 10119 Berlin', 'contact_name' => 'Jonas Weber', 'email' => 'invoices@nordlicht.example']),
            'harbour' => $make(['name' => 'Capital Harbour Services', 'legal_name' => 'Capital Harbour Services LLC', 'trn' => '100456789000003', 'emirate' => 'Abu Dhabi',
                'address' => 'Khalifa Port Road, Abu Dhabi', 'contact_name' => 'Mariam Al Hammadi', 'email' => 'finance@capitalharbour.example', 'payment_terms_days' => 45]),
            'sharjah' => $make(['name' => 'Sharjah Care Clinics', 'trn' => '100567890100003', 'emirate' => 'Sharjah',
                'address' => 'Al Majaz 2, Sharjah', 'contact_name' => 'Dr. Sameer Haddad', 'email' => 'admin@sharjahcare.example']),
            'palm' => $make(['name' => 'Palm Retail Group', 'legal_name' => 'Palm Retail Group LLC', 'trn' => '100678901200003', 'emirate' => 'Dubai',
                'address' => 'Office 15, Dubai Hills Business Park, Dubai', 'contact_name' => 'Hannah Lewis', 'email' => 'payables@palmretail.example', 'payment_terms_days' => 15]),
        ];
    }
}
