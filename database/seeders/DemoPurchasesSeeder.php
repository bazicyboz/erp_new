<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\Project;
use App\Models\PurchaseDocument;
use App\Models\Supplier;
use App\Models\TaxCode;
use App\Models\User;
use App\Services\Expenses;
use App\Services\Purchases;
use App\Support\Money;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

/** Sample suppliers, orders, bills and expense claims, for local testing and screenshots only. */
class DemoPurchasesSeeder extends Seeder
{
    public function run(Purchases $purchases, Expenses $expenses): void
    {
        $u = fn (string $name) => User::where('email', $name.'@example.com')->firstOrFail();
        $acc = fn (string $code) => Account::where('code', $code)->value('id');
        $tax = fn (string $code) => TaxCode::where('code', $code)->value('id');
        $project = fn (string $name) => Project::where('name', 'like', $name.'%')->value('id');
        $admin = $u('admin');
        $sara = $u('sara');
        $priya = $u('priya');

        $s = [
            'telecom' => Supplier::create(['name' => 'Emirates Telecom Business', 'country' => Supplier::UAE, 'trn' => '100123456700003', 'email' => 'business@example.ae',
                'payment_terms_days' => 30, 'default_account_id' => $acc('6120'), 'is_active' => true]),
            'cloud' => Supplier::create(['name' => 'Nimbus Cloud Inc.', 'country' => 'United States', 'email' => 'billing@example.com',
                'payment_terms_days' => 0, 'default_account_id' => $acc('5030'), 'is_active' => true, 'notes' => 'Paid by company card on the 1st.']),
            'landlord' => Supplier::create(['name' => 'Bay Square Properties', 'country' => Supplier::UAE, 'trn' => '100765432100003',
                'payment_terms_days' => 15, 'default_account_id' => $acc('6100'), 'is_active' => true, 'contact_name' => 'Leasing office']),
            'design' => Supplier::create(['name' => 'Pixel Foundry Studio', 'country' => Supplier::UAE, 'trn' => '100555222900003', 'email' => 'accounts@example.ae',
                'payment_terms_days' => 30, 'default_account_id' => $acc('5010'), 'is_active' => true, 'bank_details' => 'Emirates NBD, account ending 4412']),
            'office' => Supplier::create(['name' => 'Desk & Co Office Supplies', 'country' => Supplier::UAE, 'trn' => '100888111200003',
                'payment_terms_days' => 30, 'default_account_id' => $acc('1500'), 'is_active' => true]),
        ];

        $line = fn (string $desc, string $price, string $account, string $taxCode, string $qty = '1') => [
            'description' => $desc, 'quantity' => $qty, 'unit_price' => Money::parse($price), 'account_id' => $acc($account), 'tax_code_id' => $tax($taxCode),
        ];
        $bill = function (string $supplier, string $date, string $ref, array $lines, ?string $projectName = null, bool $post = true) use ($purchases, $s, $project, $sara) {
            $doc = $purchases->save(null, 'bill', ['supplier_id' => $s[$supplier]->id, 'issue_date' => $date, 'supplier_reference' => $ref,
                'project_id' => $projectName ? $project($projectName) : null], $lines, $sara);

            return $post ? $purchases->postBill($doc, $sara) : $doc;
        };
        $pay = fn (PurchaseDocument $b, string $date, ?string $amount = null) => $purchases->paySupplier([
            'supplier_id' => $b->supplier_id, 'payment_date' => $date, 'account_id' => $acc('1020'),
            'amount' => $amount ? Money::parse($amount) : $b->balance(), 'method' => 'bank_transfer', 'reference' => 'TRF-'.substr($date, 5, 2).substr($date, 8, 2),
        ], [], $sara);

        // Bills: paid, part paid, overdue, due later, and one from abroad under reverse charge.
        $t1 = $bill('telecom', '2026-10-31', 'ETB-88120', [$line('Office internet and 12 mobile lines, October', '2850', '6120', 'P-SR')]);
        $pay($t1, '2026-11-20');
        $t2 = $bill('telecom', '2026-11-30', 'ETB-90477', [$line('Office internet and 12 mobile lines, November', '2850', '6120', 'P-SR')]);
        $c1 = $bill('cloud', '2026-12-01', 'INV-2026-1201', [$line('Client hosting, Palm Retail app', '4200', '5030', 'P-RC'), $line('Client hosting, Gulf Logistics', '1850', '5030', 'P-RC')], 'Palm Retail');
        $pay($c1, '2026-12-01');
        $d1 = $bill('design', '2026-11-10', 'PF-1044', [$line('Mobile app screens, sprint 4', '9500', '5010', 'P-SR')], 'Palm Retail');
        $pay($d1, '2026-12-08', '5000');
        $bill('landlord', '2026-12-01', 'BSP-Q1-27', [$line('Office rent, January to March 2027', '45000', '1200', 'P-SR')]);
        $bill('telecom', '2026-12-15', 'ETB-91203', [$line('Extra SIM cards and setup', '300', '6120', 'P-SR', '2')], null, false);

        // Purchase orders: one within the limit and billed, one waiting for approval, one draft.
        $po1 = $purchases->save(null, 'order', ['supplier_id' => $s['office']->id, 'issue_date' => '2026-12-02', 'expected_date' => '2026-12-09'], [
            $line('Monitors, 27 inch', '1150', '1500', 'P-SR', '3'), $line('Keyboards and mice', '240', '6900', 'P-SR', '4'),
        ], $sara);
        $purchases->submitOrder($po1, $sara);
        $draftBill = $purchases->billFromOrder($po1->fresh('lines'), $sara);
        $purchases->save($draftBill, 'bill', ['supplier_id' => $s['office']->id, 'issue_date' => '2026-12-10', 'supplier_reference' => 'DC-55871', 'project_id' => null],
            $draftBill->lines->map(fn ($l) => ['description' => $l->description, 'quantity' => $l->quantityText(), 'unit_price' => $l->unit_price, 'account_id' => $l->account_id, 'tax_code_id' => $l->tax_code_id])->all(), $sara);
        $purchases->postBill($draftBill->fresh(), $sara);

        $po2 = $purchases->save(null, 'order', ['supplier_id' => $s['design']->id, 'issue_date' => '2026-12-16', 'expected_date' => '2027-01-31', 'supplier_reference' => 'PF-Q-311',
            'project_id' => $project('Capital Harbour'), 'notes' => 'Dashboard design for the data platform, two rounds of changes included.'], [
                $line('Dashboard UX and UI design', '18000', '5010', 'P-SR'), $line('Design system handover', '3500', '5010', 'P-SR'),
            ], $sara);
        $purchases->submitOrder($po2, $sara);

        $purchases->save(null, 'order', ['supplier_id' => $s['office']->id, 'issue_date' => '2026-12-17'], [
            $line('Standing desks', '1450', '1510', 'P-SR', '2'),
        ], $sara);

        // Expense claims in each state, with small sample receipts.
        $receipt = function (string $name) {
            $path = tempnam(sys_get_temp_dir(), 'rcpt');
            file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

            return new UploadedFile($path, $name, 'image/png', null, true);
        };
        $claimLine = fn (string $date, string $merchant, string $desc, string $account, ?string $taxCode, string $amount, bool $withReceipt = true) => [
            'expense_date' => $date, 'merchant' => $merchant, 'description' => $desc, 'account_id' => $acc($account),
            'tax_code_id' => $taxCode ? $tax($taxCode) : null, 'amount' => Money::parse($amount),
            'receipt' => $withReceipt ? $receipt(strtolower(str_replace(' ', '-', $merchant)).'.png') : null,
        ];
        $claim = fn (string $who, string $title, array $lines, ?string $projectName = null) => $expenses->save(null, $u($who), ['title' => $title, 'project_id' => $projectName ? $project($projectName) : null], $lines);

        $paid = $expenses->submit($claim('james', 'Client lunch, Al Noor', [$claimLine('2026-11-25', 'Al Mahara Grill', 'Lunch with Al Noor team, 4 people', '6310', 'P-SR', '462')]));
        $expenses->approve($paid, $sara);
        $expenses->pay([$paid->id], ['payment_date' => '2026-12-05', 'account_id' => $acc('1020'), 'reference' => 'TRF-1205'], $sara);

        $approved = $expenses->submit($claim('lina', 'Abu Dhabi client visit', [
            $claimLine('2026-12-09', 'Careem', 'Taxi to and from Abu Dhabi', '6300', 'P-SR', '336'),
            $claimLine('2026-12-09', 'Salik', 'Road tolls', '6300', null, '24', false),
        ], 'Gulf Logistics'));
        $expenses->approve($approved, $priya);

        $expenses->submit($claim('fatima', 'Books and course for React Native', [
            $claimLine('2026-12-12', 'Udemy', 'React Native course', '6900', null, '189'),
            $claimLine('2026-12-14', 'Kinokuniya', 'Two technical books', '6900', 'P-SR', '273'),
        ]));
        $expenses->submit($claim('priya', 'Team dinner after release', [
            $claimLine('2026-12-15', 'Zuma', 'Release dinner, 6 people', '6310', 'P-SR', '1155.50'),
        ], 'Palm Retail'));

        $back = $expenses->submit($claim('james', 'Parking, November', [$claimLine('2026-11-28', 'RTA', 'Parking at client offices', '6300', null, '120', false)]));
        $expenses->reject($back, $sara, 'Please add the parking receipts or the RTA app screenshot.');

        $claim('fatima', 'Taxi to the Dubai Internet City meetup', [$claimLine('2026-12-16', 'Dubai Taxi', 'Taxi to the meetup', '6300', 'P-SR', '58')]);
    }
}
