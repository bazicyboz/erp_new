<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\TaxCode;
use Illuminate\Database\Seeder;

/**
 * A UAE chart of accounts for a services/technology company, plus the VAT codes.
 * Runs only when there are no accounts yet, so it never overwrites the accountant's changes.
 */
class ChartOfAccountsSeeder extends Seeder
{
    public const ACCOUNTS = [
        // code, name, type, subtype, system
        ['1010', 'Cash in hand', 'asset', 'cash', false],
        ['1020', 'Bank current account', 'asset', 'bank', true],
        ['1030', 'Bank savings account', 'asset', 'bank', false],
        ['1100', 'Accounts receivable', 'asset', 'receivable', true],
        ['1150', 'Employee advances', 'asset', 'employee_advances', true],
        ['1200', 'Prepaid expenses', 'asset', null, false],
        ['1210', 'Deposits (rent, utilities, visas)', 'asset', null, false],
        ['1300', 'VAT recoverable (input VAT)', 'asset', 'vat_input', true],
        ['1500', 'Computers and equipment', 'asset', 'fixed_asset', false],
        ['1510', 'Furniture and fit-out', 'asset', 'fixed_asset', false],
        ['1520', 'Vehicles', 'asset', 'fixed_asset', false],
        ['1590', 'Accumulated depreciation', 'asset', 'fixed_asset', false],
        ['2010', 'Accounts payable', 'liability', 'payable', true],
        ['2100', 'Accrued expenses', 'liability', null, false],
        ['2110', 'Salaries payable', 'liability', 'salaries_payable', true],
        ['2120', 'Staff expense claims payable', 'liability', 'claims_payable', true],
        ['2200', 'VAT payable (output VAT)', 'liability', 'vat_output', true],
        ['2210', 'VAT payable to FTA', 'liability', 'vat_due', true],
        ['2300', 'End-of-service gratuity provision', 'liability', 'gratuity_provision', true],
        ['2310', 'Leave salary provision', 'liability', null, false],
        ['2400', 'Customer advances', 'liability', null, false],
        ['2500', 'Corporate tax payable', 'liability', null, false],
        ['3010', 'Share capital', 'equity', null, false],
        ['3100', 'Retained earnings', 'equity', 'retained_earnings', true],
        ['3200', 'Owners\' current account', 'equity', null, false],
        ['4010', 'Software development income', 'income', null, false],
        ['4020', 'Consulting income', 'income', null, false],
        ['4030', 'Support and maintenance income', 'income', null, false],
        ['4040', 'Licence resale income', 'income', null, false],
        ['4900', 'Other income', 'income', null, false],
        ['4910', 'Foreign exchange gain', 'income', null, false],
        ['5010', 'Subcontractors', 'expense', 'cost_of_sales', false],
        ['5020', 'Licences bought for resale', 'expense', 'cost_of_sales', false],
        ['5030', 'Client hosting costs', 'expense', 'cost_of_sales', false],
        ['6010', 'Salaries', 'expense', 'salary_expense', true],
        ['6020', 'Housing and transport allowances', 'expense', 'allowance_expense', true],
        ['6030', 'Gratuity expense', 'expense', 'gratuity_expense', true],
        ['6040', 'Medical insurance', 'expense', null, false],
        ['6050', 'Visa and labour fees', 'expense', null, false],
        ['6100', 'Office rent', 'expense', null, false],
        ['6110', 'Utilities (DEWA)', 'expense', null, false],
        ['6120', 'Internet and phones', 'expense', null, false],
        ['6200', 'Software subscriptions', 'expense', null, false],
        ['6210', 'Cloud hosting (internal)', 'expense', null, false],
        ['6300', 'Travel', 'expense', null, false],
        ['6310', 'Meals and entertainment', 'expense', null, false],
        ['6400', 'Marketing', 'expense', null, false],
        ['6500', 'Professional fees (audit, legal)', 'expense', null, false],
        ['6600', 'Bank charges', 'expense', null, false],
        ['6610', 'Foreign exchange loss', 'expense', null, false],
        ['6700', 'Depreciation', 'expense', null, false],
        ['6800', 'Trade licence and government fees', 'expense', null, false],
        ['6900', 'Other expenses', 'expense', null, false],
    ];

    public function run(): void
    {
        if (Account::exists()) {
            return;
        }

        foreach (self::ACCOUNTS as [$code, $name, $type, $subtype, $system]) {
            Account::create(compact('code', 'name', 'type', 'subtype') + ['is_system' => $system]);
        }

        $output = Account::where('code', '2200')->value('id');
        $input = Account::where('code', '1300')->value('id');

        $codes = [
            ['S-SR', 'Sales, standard rated 5%', 'sales', 'standard', 500],
            ['S-ZR', 'Sales, zero rated (exports, international services)', 'sales', 'zero', 0],
            ['S-EX', 'Sales, exempt', 'sales', 'exempt', 0],
            ['S-OOS', 'Sales, out of scope', 'sales', 'out_of_scope', 0],
            ['P-SR', 'Purchases, standard rated 5%', 'purchase', 'standard', 500],
            ['P-RC', 'Purchases from abroad, reverse charge 5%', 'purchase', 'reverse_charge', 500],
            ['P-ZR', 'Purchases, zero rated', 'purchase', 'zero', 0],
            ['P-EX', 'Purchases, exempt', 'purchase', 'exempt', 0],
            ['P-OOS', 'Purchases, out of scope (salaries, government fees)', 'purchase', 'out_of_scope', 0],
        ];
        foreach ($codes as [$code, $name, $direction, $kind, $rate]) {
            TaxCode::create([
                'code' => $code, 'name' => $name, 'direction' => $direction, 'kind' => $kind, 'rate_bp' => $rate,
                'output_account_id' => $output, 'input_account_id' => $input,
            ]);
        }
    }
}
