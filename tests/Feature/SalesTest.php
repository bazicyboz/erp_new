<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\SalesDocument;
use App\Models\TaxCode;
use App\Models\User;
use App\Services\Reports;
use App\Services\Sales;
use App\Services\VatReturnReport;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SalesTest extends TestCase
{
    use RefreshDatabase;

    private Sales $sales;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Company::current()->update(['emirate' => 'Dubai', 'vat_registered' => true, 'trn' => '100123456700003', 'name' => 'Example Tech']);
        $this->sales = app(Sales::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role = 'Finance'): User
    {
        return tap(User::factory()->create())->assignRole($role);
    }

    private function customer(array $attrs = []): Customer
    {
        return Customer::create($attrs + ['name' => 'Al Noor Trading', 'emirate' => 'Abu Dhabi', 'country' => Customer::UAE, 'payment_terms_days' => 30, 'trn' => '100234567800003']);
    }

    private function line(string $text, string $qty, int $priceAed, string $tax = 'S-SR', string $account = '4010'): array
    {
        return [
            'description' => $text, 'quantity' => $qty, 'unit_price' => $priceAed * 100,
            'account_id' => Account::where('code', $account)->value('id'),
            'tax_code_id' => TaxCode::where('code', $tax)->value('id'),
        ];
    }

    private function invoice(Customer $customer, string $date, array $lines, bool $issue = true): SalesDocument
    {
        $doc = $this->sales->save(null, 'invoice', ['customer_id' => $customer->id, 'issue_date' => $date], $lines, null);

        return $issue ? $this->sales->issue($doc, null) : $doc;
    }

    private function balance(string $code, string $to = '2026-12-31'): int
    {
        $row = collect(app(Reports::class)->trialBalance('2026-01-01', $to)['rows'] ?? [])->first(fn ($r) => ($r['account']->code ?? null) === $code);

        return $row ? ($row['debit'] - $row['credit']) : 0;
    }

    private function accountTotal(string $code): int
    {
        return (int) JournalLine::whereHas('entry', fn ($q) => $q->inBooks())
            ->where('account_id', Account::where('code', $code)->value('id'))
            ->selectRaw('coalesce(sum(debit) - sum(credit), 0) as b')->value('b');
    }

    public function test_issuing_an_invoice_numbers_it_and_posts_receivable_income_and_vat(): void
    {
        $inv = $this->invoice($this->customer(), '2026-11-03', [
            $this->line('Consulting (hours)', '12.5', 800),
            $this->line('Loyalty discount', '1', -500),
        ]);

        $this->assertMatchesRegularExpression('/^INV-\d{4}-00001$/', $inv->number);
        $this->assertSame(950000, $inv->subtotal);          // 12.5 x 800 - 500
        $this->assertSame(47500, $inv->vat_total);
        $this->assertSame(997500, $inv->total);
        $this->assertSame('issued', $inv->status);
        $this->assertSame('2026-12-03', $inv->due_date->toDateString());

        $entry = $inv->journalEntry()->with('lines')->first();
        $this->assertSame('posted', $entry->status);
        $this->assertSame($entry->totalDebit(), $entry->totalCredit());
        $this->assertSame(997500, $this->accountTotal('1100'));
        $this->assertSame(-47500, $this->accountTotal('2200'));
        $this->assertSame(-950000, $this->accountTotal('4010'));

        $vat = app(VatReturnReport::class)->build('2026-10-01', '2026-12-31');
        $this->assertSame(950000, $vat['box1']['Abu Dhabi']['amount']);
        $this->assertSame(47500, $vat['box1']['Abu Dhabi']['vat']);
    }

    public function test_a_draft_invoice_has_no_number_and_stays_out_of_the_books(): void
    {
        $draft = $this->invoice($this->customer(), '2026-11-03', [$this->line('Work', '1', 1000)], issue: false);

        $this->assertNull($draft->number);
        $this->assertSame(0, JournalEntry::count());
        $this->assertSame(0, $this->customer(['name' => 'Other'])->balance());

        $this->sales->issue($draft, null);
        $this->expectException(ValidationException::class);
        $this->sales->issue($draft->fresh(), null);
    }

    public function test_issued_invoices_cannot_be_edited(): void
    {
        $inv = $this->invoice($this->customer(), '2026-11-03', [$this->line('Work', '1', 1000)]);

        $this->expectException(ValidationException::class);
        $this->sales->save($inv, 'invoice', ['customer_id' => $inv->customer_id, 'issue_date' => '2026-11-03'], [$this->line('Changed', '1', 5)], null);
    }

    public function test_exports_of_services_are_zero_rated_and_go_to_box_4(): void
    {
        $customer = $this->customer(['name' => 'Nordlicht Software', 'country' => 'Germany', 'emirate' => null, 'trn' => null]);
        $this->assertSame(TaxCode::where('code', 'S-ZR')->value('id'), $customer->suggestedTaxCodeId());

        $inv = $this->invoice($customer, '2026-10-20', [$this->line('API work', '1', 38000, 'S-ZR')]);
        $this->assertSame(0, $inv->vat_total);

        $vat = app(VatReturnReport::class)->build('2026-10-01', '2026-12-31');
        $this->assertSame(3800000, $vat['b4']['amount']);
    }

    public function test_a_credit_note_reduces_the_invoice_and_the_vat_return(): void
    {
        $inv = $this->invoice($this->customer(['emirate' => 'Sharjah']), '2026-11-18', [$this->line('Support (months)', '3', 10000, 'S-SR', '4030')]);
        $note = $this->sales->creditNote($inv, '2026-12-14', 'Support paused', [['line_id' => $inv->lines->first()->id, 'quantity' => '0.5']], null);

        $this->assertMatchesRegularExpression('/^CN-\d{4}-00001$/', $note->number);
        $this->assertSame(525000, $note->total);
        $this->assertSame(2625000, $inv->fresh()->balance());
        $this->assertSame(2625000, $this->accountTotal('1100'));

        $vat = app(VatReturnReport::class)->build('2026-10-01', '2026-12-31');
        $this->assertSame(2500000, $vat['box1']['Sharjah']['amount']);
        $this->assertSame(125000, $vat['box1']['Sharjah']['vat']);

        $this->expectException(ValidationException::class);
        $this->sales->creditNote($inv->fresh(), '2026-12-14', 'Too much', [['line_id' => $inv->lines->first()->id, 'quantity' => '3']], null);
    }

    public function test_a_payment_pays_the_oldest_invoices_first_and_posts_to_the_bank(): void
    {
        $customer = $this->customer();
        $old = $this->invoice($customer, '2026-10-01', [$this->line('Phase 1', '1', 1000)]);   // 1,050.00
        $new = $this->invoice($customer, '2026-11-01', [$this->line('Phase 2', '1', 2000)]);   // 2,100.00
        $bank = Account::where('code', '1020')->value('id');

        $payment = $this->sales->receivePayment(['customer_id' => $customer->id, 'payment_date' => '2026-11-15', 'account_id' => $bank, 'amount' => 200000], [], null);

        $this->assertMatchesRegularExpression('/^RCPT-\d{4}-00001$/', $payment->number);
        $this->assertSame(0, $old->fresh()->balance());
        $this->assertSame(115000, $new->fresh()->balance());
        $this->assertSame(['Paid', 'ok'], $old->fresh()->statusLabel());
        $this->assertSame(200000, $this->accountTotal('1020'));
        $this->assertSame(115000, $this->accountTotal('1100'));
        $this->assertSame(115000, $customer->balance());
    }

    public function test_a_payment_must_match_what_is_set_against_invoices(): void
    {
        $customer = $this->customer();
        $inv = $this->invoice($customer, '2026-10-01', [$this->line('Phase 1', '1', 1000)]);
        $bank = Account::where('code', '1020')->value('id');

        foreach ([[$inv->id => 50000], [$inv->id => 200000]] as $alloc) {
            try {
                $this->sales->receivePayment(['customer_id' => $customer->id, 'payment_date' => '2026-11-15', 'account_id' => $bank, 'amount' => 100000], $alloc, null);
                $this->fail('Expected a mismatch to be refused.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('allocations', $e->errors());
            }
        }
        $this->assertSame(0, JournalEntry::where('source_type', CustomerPayment::class)->count());
    }

    public function test_reversing_a_payment_reopens_the_invoice(): void
    {
        $customer = $this->customer();
        $inv = $this->invoice($customer, '2026-10-01', [$this->line('Phase 1', '1', 1000)]);
        $payment = $this->sales->receivePayment(['customer_id' => $customer->id, 'payment_date' => '2026-10-20', 'account_id' => Account::where('code', '1020')->value('id'), 'amount' => 105000], [], null);

        $this->sales->reversePayment($payment, '2026-10-25', 'Cheque bounced', null);

        $this->assertSame('reversed', $payment->fresh()->status);
        $this->assertSame(105000, $inv->fresh()->balance());
        $this->assertSame(0, $this->accountTotal('1020'));
        $this->assertSame(105000, $this->accountTotal('1100'));
    }

    public function test_voiding_reverses_the_entry_but_not_once_paid(): void
    {
        $customer = $this->customer();
        $inv = $this->invoice($customer, '2026-10-01', [$this->line('Mistake', '1', 1000)]);
        $this->sales->void($inv, '2026-10-02', 'Issued to the wrong customer', null);

        $this->assertSame('void', $inv->fresh()->status);
        $this->assertSame('reversed', $inv->journalEntry->fresh()->status);
        $this->assertSame(0, $this->accountTotal('1100'));
        $this->assertSame(0, app(VatReturnReport::class)->build('2026-10-01', '2026-12-31')['box1']['Abu Dhabi']['amount']);

        $paid = $this->invoice($customer, '2026-10-05', [$this->line('Real work', '1', 1000)]);
        $this->sales->receivePayment(['customer_id' => $customer->id, 'payment_date' => '2026-10-20', 'account_id' => Account::where('code', '1020')->value('id'), 'amount' => 105000], [], null);
        $this->expectException(ValidationException::class);
        $this->sales->void($paid->fresh(), '2026-10-21', 'Too late', null);
    }

    public function test_an_invoice_cannot_be_issued_into_locked_books(): void
    {
        Company::current()->update(['books_locked_until' => '2026-09-30']);
        $draft = $this->invoice($this->customer(), '2026-09-15', [$this->line('Work', '1', 1000)], issue: false);

        try {
            $this->sales->issue($draft, null);
            $this->fail('Expected the lock date to stop it.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('entry_date', $e->errors());
        }
        $this->assertSame('draft', $draft->fresh()->status);
        $this->assertNull($draft->fresh()->number);
    }

    public function test_a_quotation_becomes_a_draft_invoice(): void
    {
        $quote = $this->sales->save(null, 'quotation', ['customer_id' => $this->customer()->id, 'issue_date' => '2026-12-01'], [$this->line('Phase 3', '1', 9500)], null);
        $this->assertMatchesRegularExpression('/^QT-\d{4}-00001$/', $quote->number);
        $this->assertSame(0, JournalEntry::count());

        $invoice = $this->sales->convertQuotation($quote, null);

        $this->assertSame('invoice', $invoice->type);
        $this->assertSame('draft', $invoice->status);
        $this->assertSame($quote->total, $invoice->total);
        $this->assertSame($quote->id, $invoice->related_id);
        $this->assertSame('invoiced', $quote->fresh()->status);
    }

    public function test_aging_matches_accounts_receivable(): void
    {
        Carbon::setTestNow('2026-12-17 09:00:00');
        $customer = $this->customer(['payment_terms_days' => 15]);
        $this->invoice($customer, '2026-10-20', [$this->line('Late', '1', 1000)]);     // due Nov 4, 43 days late
        $this->invoice($customer, '2026-12-10', [$this->line('Current', '1', 2000)]);  // due Dec 25

        $aging = $this->sales->aging(now()->startOfDay());

        $this->assertSame(105000, $aging['totals']['d60']);
        $this->assertSame(210000, $aging['totals']['current']);
        $this->assertSame($this->accountTotal('1100'), $aging['totals']['total']);
    }

    public function test_the_sales_role_issues_invoices_but_cannot_void_or_take_payments(): void
    {
        $customer = $this->customer();
        $sales = $this->user('Sales');

        $this->actingAs($sales)->post(route('sales.invoices.store'), [
            'customer_id' => $customer->id, 'issue_date' => '2026-12-01', 'action' => 'issue',
            'lines' => [['description' => 'Discovery workshop', 'quantity' => '2', 'unit_price' => '3,500.00',
                'account_id' => Account::where('code', '4020')->value('id'), 'tax_code_id' => TaxCode::where('code', 'S-SR')->value('id')]],
        ])->assertRedirect();

        $inv = SalesDocument::ofType('invoice')->firstOrFail();
        $this->assertSame('issued', $inv->status);
        $this->assertSame(735000, $inv->total);

        $this->actingAs($sales)->get(route('sales.invoices.show', $inv))->assertOk()->assertSee($inv->number);
        $this->actingAs($sales)->post(route('sales.invoices.void', $inv), ['void_date' => '2026-12-02', 'reason' => 'x'])->assertForbidden();
        $this->actingAs($sales)->get(route('sales.payments.create'))->assertForbidden();
        $this->actingAs($this->user('Staff'))->get(route('sales.overview'))->assertForbidden();
    }

    public function test_the_printed_invoice_is_a_tax_invoice_with_both_trns(): void
    {
        $inv = $this->invoice($this->customer(), '2026-11-03', [$this->line('CRM build', '1', 120000)]);

        $this->actingAs($this->user())->get(route('sales.invoices.print', $inv))
            ->assertOk()
            ->assertSee('Tax Invoice')
            ->assertSee('TRN 100123456700003')
            ->assertSee('TRN 100234567800003')
            ->assertSee('126,000.00');
    }

    public function test_every_sales_screen_opens(): void
    {
        $customer = $this->customer();
        $inv = $this->invoice($customer, '2026-11-03', [$this->line('CRM build', '1', 120000)]);
        $quote = $this->sales->save(null, 'quotation', ['customer_id' => $customer->id, 'issue_date' => '2026-12-01'], [$this->line('Phase 3', '1', 9500)], null);
        $payment = $this->sales->receivePayment(['customer_id' => $customer->id, 'payment_date' => '2026-11-20', 'account_id' => Account::where('code', '1020')->value('id'), 'amount' => 50000], [], null);
        $note = $this->sales->creditNote($inv->fresh(), '2026-11-25', 'Fix', [['line_id' => $inv->lines->first()->id, 'quantity' => '0.1']], null);
        $admin = $this->user('Director');

        foreach ([
            route('sales.overview'), route('sales.receivables'), route('sales.customers.index'), route('sales.customers.create'),
            route('sales.customers.show', $customer), route('sales.customers.edit', $customer),
            route('sales.invoices.index'), route('sales.invoices.create'), route('sales.invoices.show', $inv), route('sales.invoices.credit', $inv),
            route('sales.quotations.index'), route('sales.quotations.create'), route('sales.quotations.show', $quote), route('sales.quotations.edit', $quote), route('sales.quotations.print', $quote),
            route('sales.credit-notes.index'), route('sales.credit-notes.show', $note), route('sales.credit-notes.print', $note),
            route('sales.payments.index'), route('sales.payments.create', ['customer' => $customer->id]), route('sales.payments.show', $payment),
            route('accounting.journals.show', $inv->journal_entry_id), route('dashboard'),
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
        $this->actingAs($admin)->get(route('sales.credit-notes.show', $inv))->assertNotFound();
    }

    public function test_entries_made_by_sales_cannot_be_reversed_from_accounting(): void
    {
        $inv = $this->invoice($this->customer(), '2026-11-03', [$this->line('Work', '1', 1000)]);

        $this->actingAs($this->user())->post(route('accounting.journals.reverse', $inv->journal_entry_id), ['reverse_date' => '2026-11-04'])
            ->assertSessionHasErrors('entry');
        $this->assertSame('posted', $inv->journalEntry->fresh()->status);
    }

    public function test_a_permission_added_later_reaches_the_roles_that_list_it(): void
    {
        $finance = Role::findByName('Finance');
        Permission::findByName('payments.receive')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertFalse($finance->fresh()->hasPermissionTo('invoices.void') && $finance->fresh()->permissions->contains('name', 'payments.receive'));

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertTrue($finance->fresh()->permissions->contains('name', 'payments.receive'));
        $this->assertFalse(Role::findByName('Sales')->permissions->contains('name', 'payments.receive'));
    }
}
