<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\JournalEntry;
use App\Models\TaxCode;
use App\Models\User;
use App\Models\VatReturn;
use App\Services\Ledger;
use App\Services\Reports;
use App\Services\VatReturnReport;
use App\Support\Money;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AccountingTest extends TestCase
{
    use RefreshDatabase;

    private Ledger $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Company::current()->update(['emirate' => 'Dubai']);
        $this->ledger = app(Ledger::class);
    }

    private function user(string $role = 'Finance'): User
    {
        return tap(User::factory()->create())->assignRole($role);
    }

    private function line(string $account, int $debitAed, int $creditAed, ?string $tax = null, ?string $emirate = null): array
    {
        return [
            'account_id' => Account::where('code', $account)->value('id'),
            'debit' => $debitAed * 100, 'credit' => $creditAed * 100,
            'tax_code_id' => $tax ? TaxCode::where('code', $tax)->value('id') : null,
            'emirate' => $emirate,
        ];
    }

    private function book(string $date, array $lines): JournalEntry
    {
        return $this->ledger->record(['entry_date' => $date, 'memo' => 'Test'], $lines, null);
    }

    public function test_money_parses_and_formats_without_floats(): void
    {
        $this->assertSame(125050, Money::parse('1,250.5'));
        $this->assertSame(10, Money::parse('0.10'));
        $this->assertSame(0, Money::parse(''));
        $this->assertFalse(Money::isValid('12.345'));
        $this->assertSame('1,250.50', Money::format(125050));
        $this->assertSame('(3.00)', Money::format(-300, true));
        $this->assertSame(3, Money::percentOf(50, 500));   // 2.5 fils rounds up
        $this->assertSame(5000, Money::percentOf(100000, 500));
    }

    public function test_the_chart_of_accounts_and_vat_codes_are_seeded_once(): void
    {
        $this->assertSame(count(ChartOfAccountsSeeder::ACCOUNTS), Account::count());
        $this->assertSame(9, TaxCode::count());
        Account::where('code', '6900')->update(['name' => 'Sundry']);
        $this->seed(DatabaseSeeder::class);
        $this->assertSame('Sundry', Account::where('code', '6900')->value('name'));
    }

    public function test_unbalanced_entries_are_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->book('2026-11-01', [$this->line('1020', 100, 0), $this->line('3010', 0, 90)]);
    }

    public function test_a_standard_rated_sale_adds_an_output_vat_line(): void
    {
        $entry = $this->book('2026-11-01', [$this->line('1100', 1050, 0), $this->line('4010', 0, 1000, 'S-SR', 'Abu Dhabi')]);

        $this->assertSame('posted', $entry->status);
        $this->assertMatchesRegularExpression('/^JV-'.now()->year.'-0*1$/', $entry->number);
        $this->assertCount(3, $entry->lines);
        $vat = $entry->lines->firstWhere('tax_for_line_id', '!=', null);
        $this->assertSame('2200', $vat->account->code);
        $this->assertSame(5000, $vat->credit);
        $this->assertSame(105000, $entry->totalDebit());
    }

    public function test_a_standard_rated_sale_falls_back_to_the_company_emirate(): void
    {
        $entry = $this->book('2026-11-01', [$this->line('1100', 105, 0), $this->line('4010', 0, 100, 'S-SR')]);
        $this->assertSame('Dubai', $entry->lines->firstWhere('tax_code_id', '!=', null)->emirate);
    }

    public function test_reverse_charge_posts_both_input_and_output_vat(): void
    {
        $entry = $this->book('2026-11-01', [$this->line('6210', 2000, 0, 'P-RC'), $this->line('1020', 0, 2000)]);

        $vatLines = $entry->lines->whereNotNull('tax_for_line_id');
        $this->assertCount(2, $vatLines);
        $this->assertSame(10000, $vatLines->firstWhere('account.code', '1300')->debit);
        $this->assertSame(10000, $vatLines->firstWhere('account.code', '2200')->credit);
    }

    public function test_drafts_get_no_number_and_stay_out_of_the_books(): void
    {
        $draft = $this->ledger->saveDraft(null, ['entry_date' => '2026-11-01'], [$this->line('1020', 500, 0), $this->line('3010', 0, 500)], null);

        $this->assertNull($draft->number);
        $this->assertSame(0, app(Reports::class)->trialBalance('2026-12-31')['debit']);

        $posted = $this->ledger->post($draft, null);
        $this->assertNotNull($posted->number);
        $this->assertSame(50000, app(Reports::class)->trialBalance('2026-12-31')['debit']);
    }

    public function test_reversing_cancels_the_entry_and_keeps_both(): void
    {
        $entry = $this->book('2026-11-01', [$this->line('1100', 1050, 0), $this->line('4010', 0, 1000, 'S-SR', 'Dubai')]);
        $reversal = $this->ledger->reverse($entry, '2026-11-02', null, 'Wrong customer');

        $this->assertSame('reversed', $entry->fresh()->status);
        $this->assertSame($entry->id, $reversal->reversal_of_id);
        $this->assertSame(0, app(Reports::class)->balanceOfSubtype('receivable', '2026-12-31'));
        $vat = app(VatReturnReport::class)->build('2026-10-01', '2026-12-31');
        $this->assertSame(0, $vat['box1']['Dubai']['amount']);
        $this->assertSame(0, $vat['b14']);

        $this->expectException(ValidationException::class);
        $this->ledger->reverse($entry->fresh(), '2026-11-03', null);
    }

    public function test_nothing_posts_into_locked_dates(): void
    {
        Company::current()->update(['books_locked_until' => '2026-09-30']);

        $this->expectException(ValidationException::class);
        $this->book('2026-09-30', [$this->line('1020', 100, 0), $this->line('3010', 0, 100)]);
    }

    public function test_vat_201_boxes_for_a_quarter(): void
    {
        $this->book('2026-10-05', [$this->line('1100', 10500, 0), $this->line('4010', 0, 10000, 'S-SR', 'Dubai')]);
        $this->book('2026-10-06', [$this->line('1100', 4200, 0), $this->line('4020', 0, 4000, 'S-SR', 'Sharjah')]);
        $this->book('2026-10-07', [$this->line('1100', 3000, 0), $this->line('4010', 0, 3000, 'S-ZR')]);
        $this->book('2026-10-08', [$this->line('6100', 2000, 0, 'P-SR'), $this->line('1020', 0, 2100)]);
        $this->book('2026-10-09', [$this->line('6210', 1000, 0, 'P-RC'), $this->line('1020', 0, 1000)]);
        $this->book('2026-10-10', [$this->line('6010', 5000, 0, 'P-OOS'), $this->line('1020', 0, 5000)]);
        // Credit note on the Dubai sale, and something outside the quarter
        $this->book('2026-11-01', [$this->line('4010', 1000, 0, 'S-SR', 'Dubai'), $this->line('1100', 0, 1050)]);
        $this->book('2027-01-02', [$this->line('1100', 1050, 0), $this->line('4010', 0, 1000, 'S-SR', 'Dubai')]);

        $r = app(VatReturnReport::class)->build('2026-10-01', '2026-12-31');

        $this->assertSame(900000, $r['box1']['Dubai']['amount']);
        $this->assertSame(45000, $r['box1']['Dubai']['vat']);
        $this->assertSame(400000, $r['box1']['Sharjah']['amount']);
        $this->assertSame(['amount' => 100000, 'vat' => 5000], $r['b3']);
        $this->assertSame(300000, $r['b4']['amount']);
        $this->assertSame(['amount' => 200000, 'vat' => 10000], $r['b9']);
        $this->assertSame(['amount' => 100000, 'vat' => 5000], $r['b10']);
        $this->assertSame(45000 + 20000 + 5000, $r['b12']);
        $this->assertSame(15000, $r['b13']);
        $this->assertSame(55000, $r['b14']);
        $this->assertTrue($r['matches_ledger']);
    }

    public function test_profit_and_loss_and_balance_sheet_agree(): void
    {
        Company::current()->update(['fiscal_year_start_month' => 1]);
        $this->book('2025-06-01', [$this->line('1020', 50000, 0), $this->line('3010', 0, 50000)]);
        $this->book('2025-07-01', [$this->line('1020', 10000, 0), $this->line('4020', 0, 10000)]);   // last year's profit
        $this->book('2026-03-01', [$this->line('1100', 21000, 0), $this->line('4010', 0, 20000, 'S-SR', 'Dubai')]);
        $this->book('2026-03-05', [$this->line('5010', 6000, 0), $this->line('2010', 0, 6000)]);
        $this->book('2026-03-28', [$this->line('6010', 8000, 0), $this->line('1020', 0, 8000)]);

        $pl = app(Reports::class)->profitAndLoss('2026-01-01', '2026-12-31');
        $this->assertSame(2000000, $pl['total_income']);
        $this->assertSame(1400000, $pl['gross_profit']);
        $this->assertSame(600000, $pl['net_profit']);

        $bs = app(Reports::class)->balanceSheet('2026-12-31');
        $this->assertTrue($bs['balanced']);
        $this->assertSame(5000000 + 1000000 - 800000 + 2100000, $bs['total_assets']);
        $this->assertSame(600000 + 100000, $bs['total_liabilities']);
    }

    public function test_recording_a_vat_return_moves_vat_and_locks_the_books(): void
    {
        $this->book('2026-10-05', [$this->line('1100', 10500, 0), $this->line('4010', 0, 10000, 'S-SR', 'Dubai')]);
        $this->book('2026-10-08', [$this->line('6100', 2000, 0, 'P-SR'), $this->line('1020', 0, 2100)]);
        $user = $this->user();

        $this->actingAs($user)->post('/accounting/vat', ['from' => '2026-10-01', 'to' => '2026-12-31'])
            ->assertSessionHasErrors('confirm');
        $this->actingAs($user)->post('/accounting/vat', ['from' => '2026-10-01', 'to' => '2026-12-31', 'confirm' => '1'])
            ->assertRedirect();

        $return = VatReturn::sole();
        $this->assertSame(40000, $return->net_vat_due);
        $this->assertSame('2026-12-31', Company::current()->books_locked_until->toDateString());
        $reports = app(Reports::class);
        $this->assertSame(0, $reports->balanceOfSubtype(['vat_output', 'vat_input'], '2026-12-31'));
        $this->assertSame(40000, $reports->balanceOfSubtype('vat_due', '2026-12-31'));
        // The closing entry doesn't change the return itself
        $this->assertSame(40000, app(VatReturnReport::class)->build('2026-10-01', '2026-12-31')['b14']);

        // The lock can't be moved back past a filed return
        $this->actingAs($user)->put('/accounting/settings/lock', ['books_locked_until' => '2026-06-30'])
            ->assertSessionHasErrors('books_locked_until');
    }

    public function test_journal_entry_screen_saves_and_posts(): void
    {
        $user = $this->user();
        $acc = fn ($c) => Account::where('code', $c)->value('id');

        $this->actingAs($user)->post('/accounting/journals', [
            'entry_date' => '2026-12-01', 'memo' => 'Laptop', 'action' => 'post',
            'lines' => [
                ['account_id' => $acc('1500'), 'debit' => '4,000', 'credit' => '', 'tax_code_id' => TaxCode::where('code', 'P-SR')->value('id')],
                ['account_id' => $acc('2010'), 'debit' => '', 'credit' => '4200.00'],
                ['account_id' => '', 'debit' => '', 'credit' => ''],
            ],
        ])->assertRedirect();

        $entry = JournalEntry::sole();
        $this->assertSame('posted', $entry->status);
        $this->assertSame(420000, $entry->totalDebit());
        $this->actingAs($user)->get('/accounting/journals/'.$entry->id)->assertOk()->assertSee('4,200.00');

        $this->actingAs($user)->post('/accounting/journals', [
            'entry_date' => '2026-12-01',
            'lines' => [['account_id' => $acc('1500'), 'debit' => 'abc'], ['account_id' => $acc('2010'), 'credit' => '10']],
        ])->assertSessionHasErrors('lines.0.debit');
    }

    public function test_permissions(): void
    {
        $staff = $this->user('Staff');
        $this->actingAs($staff)->get('/accounting')->assertForbidden();

        $lead = $this->user('Project Lead');
        $this->actingAs($lead)->get('/accounting/vat')->assertForbidden();

        $finance = $this->user('Finance');
        foreach (['/accounting', '/accounting/accounts', '/accounting/journals', '/accounting/journals/create',
            '/accounting/reports/profit-and-loss', '/accounting/reports/balance-sheet', '/accounting/reports/trial-balance',
            '/accounting/vat', '/accounting/settings'] as $url) {
            $this->actingAs($finance)->get($url)->assertOk();
        }

        $viewer = tap(User::factory()->create())->givePermissionTo('accounting.view');
        $this->actingAs($viewer)->get('/accounting/journals/create')->assertForbidden();
        $this->actingAs($viewer)->post('/accounting/vat', ['confirm' => 1])->assertForbidden();
    }

    public function test_system_accounts_keep_their_type(): void
    {
        $bank = Account::where('code', '1020')->first();
        $this->actingAs($this->user())->put('/accounting/accounts/'.$bank->id, [
            'code' => '1020', 'name' => 'Emirates NBD current', 'type' => 'expense', 'subtype' => '', 'is_active' => '0',
        ])->assertRedirect();

        $bank->refresh();
        $this->assertSame('Emirates NBD current', $bank->name);
        $this->assertSame('asset', $bank->type);
        $this->assertSame('bank', $bank->subtype);
        $this->assertTrue($bank->is_active);
    }
}
