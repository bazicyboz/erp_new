<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ExpenseClaim;
use App\Models\JournalLine;
use App\Models\Project;
use App\Models\PurchaseDocument;
use App\Models\Supplier;
use App\Models\TaxCode;
use App\Models\User;
use App\Services\Expenses;
use App\Services\Projects;
use App\Services\Purchases;
use App\Services\VatReturnReport;
use App\Support\Money;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PurchasesTest extends TestCase
{
    use RefreshDatabase;

    private Purchases $purchases;

    private Expenses $expenses;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Company::current()->update(['emirate' => 'Dubai', 'vat_registered' => true, 'trn' => '100123456700003']);
        $this->purchases = app(Purchases::class);
        $this->expenses = app(Expenses::class);
        Carbon::setTestNow('2026-12-18 09:00:00');
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role = 'Staff'): User
    {
        return tap(User::factory()->create())->assignRole($role);
    }

    private function supplier(array $attrs = []): Supplier
    {
        return Supplier::create($attrs + ['name' => 'Emirates Telecom', 'country' => Supplier::UAE, 'trn' => '100123456700099', 'payment_terms_days' => 30, 'is_active' => true]);
    }

    private function acc(string $code): int
    {
        return Account::where('code', $code)->value('id');
    }

    private function tax(string $code): int
    {
        return TaxCode::where('code', $code)->value('id');
    }

    private function line(string $price, string $account = '6120', ?string $tax = 'P-SR', string $qty = '1'): array
    {
        return ['description' => 'Item', 'quantity' => $qty, 'unit_price' => Money::parse($price), 'account_id' => $this->acc($account), 'tax_code_id' => $tax ? $this->tax($tax) : null];
    }

    private function bill(Supplier $supplier, array $lines, array $header = [], bool $post = true, ?User $user = null): PurchaseDocument
    {
        $doc = $this->purchases->save(null, 'bill', $header + ['supplier_id' => $supplier->id, 'issue_date' => '2026-12-01', 'supplier_reference' => 'INV-'.random_int(1000, 99999)], $lines, $user);

        return $post ? $this->purchases->postBill($doc, $user) : $doc;
    }

    private function order(Supplier $supplier, array $lines, User $user, array $header = []): PurchaseDocument
    {
        return $this->purchases->save(null, 'order', $header + ['supplier_id' => $supplier->id, 'issue_date' => '2026-12-10'], $lines, $user);
    }

    private function accountTotal(string $code): int
    {
        return (int) JournalLine::whereHas('entry', fn ($q) => $q->inBooks())
            ->where('account_id', $this->acc($code))
            ->selectRaw('coalesce(sum(debit) - sum(credit), 0) as b')->value('b');
    }

    private function receipt(string $name = 'receipt.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 20, 20);
    }

    public function test_posting_a_bill_books_the_cost_vat_and_what_we_owe(): void
    {
        $draft = $this->bill($this->supplier(), [$this->line('1000')], post: false);
        $this->assertNull($draft->number);
        $this->assertSame(0, JournalLine::count(), 'A draft bill must not touch the books.');

        $bill = $this->purchases->postBill($draft, null);

        $this->assertStringStartsWith('BILL-', $bill->number);
        $this->assertSame('posted', $bill->status);
        $this->assertSame(105000, $bill->total);
        $this->assertSame(100000, $this->accountTotal('6120'));
        $this->assertSame(5000, $this->accountTotal('1300'));
        $this->assertSame(-105000, $this->accountTotal('2010'));
        $this->assertSame('2026-12-31', $bill->due_date->toDateString(), 'The due date follows the supplier\'s 30 days.');
    }

    public function test_reverse_charge_is_not_owed_to_the_supplier_and_fills_boxes_3_9_and_10(): void
    {
        $local = $this->supplier();
        $abroad = $this->supplier(['name' => 'Nimbus Cloud', 'country' => 'United States', 'trn' => null]);
        $this->assertSame($this->tax('P-RC'), $abroad->suggestedTaxCodeId());
        $this->assertSame($this->tax('P-SR'), $local->suggestedTaxCodeId());

        $this->bill($local, [$this->line('2000', '6100')]);
        $rc = $this->bill($abroad, [$this->line('1000', '6210', 'P-RC')]);

        $this->assertSame(100000, $rc->total, 'The supplier abroad is owed the net only.');
        $this->assertSame(0, $rc->vat_total);
        $this->assertSame(5000, $rc->reverse_charge_vat);
        $this->assertSame(-(210000 + 100000), $this->accountTotal('2010'));

        $r = app(VatReturnReport::class)->build('2026-10-01', '2026-12-31');
        $this->assertSame(['amount' => 200000, 'vat' => 10000], $r['b9']);
        $this->assertSame(['amount' => 100000, 'vat' => 5000], $r['b3']);
        $this->assertSame(['amount' => 100000, 'vat' => 5000], $r['b10']);
        $this->assertTrue($r['matches_ledger']);
    }

    public function test_a_bill_needs_the_suppliers_invoice_number_and_it_cannot_be_entered_twice(): void
    {
        $supplier = $this->supplier();
        $draft = $this->bill($supplier, [$this->line('100')], ['supplier_reference' => null], post: false);
        try {
            $this->purchases->postBill($draft, null);
            $this->fail('A bill without the supplier\'s invoice number was posted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('supplier_reference', $e->errors());
        }

        $first = $this->bill($supplier, [$this->line('100')], ['supplier_reference' => 'ETB-1']);
        $this->expectException(ValidationException::class);
        $this->bill($supplier, [$this->line('100')], ['supplier_reference' => 'ETB-1']);
        $this->assertNotNull($first);
    }

    public function test_a_voided_bill_frees_its_invoice_number_and_reverses_the_books(): void
    {
        $supplier = $this->supplier();
        $bill = $this->bill($supplier, [$this->line('100')], ['supplier_reference' => 'ETB-7']);
        $this->purchases->voidBill($bill, '2026-12-18', 'Entered twice', null);

        $this->assertSame('void', $bill->fresh()->status);
        $this->assertSame(0, $this->accountTotal('2010'));
        $this->assertSame(0, $this->accountTotal('6120'));
        $this->assertNotNull($this->bill($supplier, [$this->line('100')], ['supplier_reference' => 'ETB-7']));
    }

    public function test_orders_within_the_limit_are_approved_and_larger_ones_wait(): void
    {
        $finance = $this->user('Finance');
        $supplier = $this->supplier();
        $this->assertSame(500000, $this->purchases->approvalLimit());

        $small = $this->purchases->submitOrder($this->order($supplier, [$this->line('5000')], $finance), $finance);
        $this->assertSame('approved', $small->status, 'Exactly the limit, before VAT, is within it.');
        $this->assertStringStartsWith('PO-', $small->number);

        $big = $this->purchases->submitOrder($this->order($supplier, [$this->line('5000.01')], $finance), $finance);
        $this->assertSame('pending', $big->status);
        $this->assertSame(0, JournalLine::count(), 'Orders never touch the books.');

        Company::current()->update(['purchase_approval_limit' => 0]);
        $any = $this->purchases->submitOrder($this->order($supplier, [$this->line('10')], $finance), $finance);
        $this->assertSame('pending', $any->status, 'A limit of 0 sends every order for approval.');
    }

    public function test_only_someone_else_with_approval_rights_can_approve_an_order(): void
    {
        $director = $this->user('Director');
        $otherDirector = $this->user('Director');
        $finance = $this->user('Finance');
        $order = $this->purchases->submitOrder($this->order($this->supplier(), [$this->line('8000')], $finance), $finance);

        $this->assertFalse($this->purchases->canApprove($order, $finance), 'Finance has no approval rights by default.');
        $this->actingAs($finance)->post(route('purchases.orders.approve', $order))->assertForbidden();
        $this->actingAs($director)->post(route('purchases.orders.approve', $order))->assertRedirect();
        $this->assertSame('approved', $order->fresh()->status);
        $this->assertSame($director->id, $order->fresh()->approved_by);

        // A Director can approve their own order; the protected role is trusted.
        $own = $this->purchases->submitOrder($this->order($this->supplier(['name' => 'B', 'trn' => null]), [$this->line('9000')], $otherDirector), $otherDirector);
        $this->assertTrue($this->purchases->canApprove($own, $otherDirector));
    }

    public function test_an_approver_can_send_an_order_back_with_a_reason(): void
    {
        $director = $this->user('Director');
        $finance = $this->user('Finance');
        $order = $this->purchases->submitOrder($this->order($this->supplier(), [$this->line('8000')], $finance), $finance);

        $this->actingAs($director)->post(route('purchases.orders.reject', $order), ['review_note' => 'Get a second quote'])->assertRedirect();

        $order->refresh();
        $this->assertSame('draft', $order->status);
        $this->assertSame(['Sent back', 'red'], $order->statusLabel());
        $this->actingAs($finance)->get(route('purchases.orders.show', $order))->assertOk()->assertSee('Get a second quote');
    }

    public function test_an_approved_order_becomes_a_draft_bill_and_deleting_that_bill_reopens_the_order(): void
    {
        $finance = $this->user('Finance');
        $order = $this->purchases->submitOrder($this->order($this->supplier(), [$this->line('1150', '1500', 'P-SR', '3')], $finance), $finance);

        $bill = $this->purchases->billFromOrder($order->load('lines'), $finance);
        $this->assertSame('draft', $bill->status);
        $this->assertSame($order->id, $bill->related_id);
        $this->assertSame(345000, $bill->subtotal);
        $this->assertSame('billed', $order->fresh()->status);

        $this->purchases->deleteDraft($bill);
        $this->assertSame('approved', $order->fresh()->status);

        $bill = $this->purchases->billFromOrder($order->fresh('lines'), $finance);
        $bill->update(['supplier_reference' => 'DC-1']);
        $this->purchases->postBill($bill->fresh(), $finance);
        $this->purchases->voidBill($bill->fresh(), '2026-12-18', 'Wrong amounts', $finance);
        $this->assertSame('approved', $order->fresh()->status, 'Voiding the bill lets the order be billed again.');
    }

    public function test_paying_bills_in_parts_and_reversing_a_payment(): void
    {
        $supplier = $this->supplier();
        $older = $this->bill($supplier, [$this->line('1000')], ['issue_date' => '2026-10-15']);
        $newer = $this->bill($supplier, [$this->line('2000')], ['issue_date' => '2026-12-01']);
        $data = ['supplier_id' => $supplier->id, 'payment_date' => '2026-12-18', 'account_id' => $this->acc('1020'), 'method' => 'bank_transfer'];

        $first = $this->purchases->paySupplier($data + ['amount' => 150000], [], null);
        $this->assertStringStartsWith('PV-', $first->number);
        $this->assertSame(0, $older->fresh()->balance(), 'With no split given, the bill due first is paid first.');
        $this->assertSame(165000, $newer->fresh()->balance());
        $this->assertSame(['Part paid', ''], $newer->fresh()->statusLabel());
        $this->assertSame(-150000, $this->accountTotal('1020'));
        $this->assertSame(-165000, $this->accountTotal('2010'));

        try {
            $this->purchases->paySupplier($data + ['amount' => 200000], [$newer->id => 200000], null);
            $this->fail('A payment above what is owed was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('allocations', $e->errors());
        }

        try {
            $this->purchases->voidBill($older->fresh(), '2026-12-18', 'x', null);
            $this->fail('A paid bill was voided.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('document', $e->errors());
        }

        $this->purchases->reversePayment($first, '2026-12-18', 'Bounced', null);
        $this->assertSame(105000, $older->fresh()->balance());
        $this->assertSame(0, $this->accountTotal('1020'));
        $this->assertSame(-315000, $this->accountTotal('2010'));
    }

    public function test_who_we_owe_groups_unpaid_bills_by_days_late(): void
    {
        $supplier = $this->supplier(['payment_terms_days' => 0]);
        $this->bill($supplier, [$this->line('100')], ['issue_date' => '2026-12-18']);
        $this->bill($supplier, [$this->line('200')], ['issue_date' => '2026-12-01']);
        $this->bill($supplier, [$this->line('300')], ['issue_date' => '2026-08-01']);

        $aging = $this->purchases->aging(Carbon::parse('2026-12-18'));

        $this->assertSame(10500, $aging['totals']['current']);
        $this->assertSame(21000, $aging['totals']['d30']);
        $this->assertSame(31500, $aging['totals']['older']);
        $this->assertSame(-$aging['totals']['total'], $this->accountTotal('2010'));
    }

    public function test_an_expense_claim_with_vat_needs_a_receipt_before_it_is_sent(): void
    {
        $staff = $this->user();
        $claim = $this->expenses->save(null, $staff, ['title' => 'Client visit'], [[
            'expense_date' => '2026-12-10', 'merchant' => 'Careem', 'description' => 'Taxi', 'account_id' => $this->acc('6300'),
            'tax_code_id' => $this->tax('P-SR'), 'amount' => 10500,
        ]]);
        $this->assertSame(10000, $claim->lines->first()->net);
        $this->assertSame(500, $claim->lines->first()->vat);

        $this->expectException(ValidationException::class);
        $this->expenses->submit($claim);
    }

    public function test_expense_claim_from_receipt_to_approval_to_payment(): void
    {
        $staff = $this->user();
        $lead = $this->user('Project Lead');
        $finance = $this->user('Finance');

        $this->actingAs($staff)->post(route('purchases.expenses.store'), [
            'title' => 'Abu Dhabi client visit', 'action' => 'submit',
            'lines' => [
                ['expense_date' => '2026-12-09', 'merchant' => 'Careem', 'description' => 'Taxi', 'account_id' => $this->acc('6300'), 'tax_code_id' => $this->tax('P-SR'), 'amount' => '336', 'receipt' => $this->receipt('taxi.jpg')],
                ['expense_date' => '2026-12-09', 'merchant' => 'Salik', 'description' => 'Tolls', 'account_id' => $this->acc('6300'), 'tax_code_id' => '', 'amount' => '24'],
                ['expense_date' => '', 'description' => '', 'amount' => ''],
            ],
        ])->assertRedirect();

        $claim = ExpenseClaim::firstOrFail();
        $this->assertSame('submitted', $claim->status);
        $this->assertStringStartsWith('EXP-', $claim->number);
        $this->assertSame(36000, $claim->total);
        $this->assertSame(1600, $claim->vat_total);
        $path = $claim->lines->first()->receipt_path;
        $this->assertStringStartsWith('receipts/'.$claim->id.'/', $path);
        Storage::disk('local')->assertExists($path);

        // Receipts are private to the claimant, approvers and Finance.
        $line = $claim->lines->first();
        $this->actingAs($this->user())->get(route('purchases.expenses.receipt', [$claim, $line]))->assertForbidden();
        $this->actingAs($staff)->get(route('purchases.expenses.receipt', [$claim, $line]))->assertOk();
        $this->actingAs($staff)->post(route('purchases.expenses.approve', $claim))->assertForbidden();

        $this->actingAs($lead)->post(route('purchases.expenses.approve', $claim))->assertRedirect();
        $claim->refresh();
        $this->assertSame('approved', $claim->status);
        $this->assertSame(32000 + 2400, $this->accountTotal('6300'));
        $this->assertSame(1600, $this->accountTotal('1300'));
        $this->assertSame(-36000, $this->accountTotal('2120'));

        $this->actingAs($finance)->post(route('purchases.expenses.pay'), [
            'claims' => [$claim->id], 'payment_date' => '2026-12-18', 'account_id' => $this->acc('1020'), 'reference' => 'TRF-1',
        ])->assertRedirect(route('purchases.expenses.to-pay'));
        $this->assertSame('paid', $claim->fresh()->status);
        $this->assertSame(0, $this->accountTotal('2120'));
        $this->assertSame(-36000, $this->accountTotal('1020'));
    }

    public function test_nobody_approves_their_own_claim_except_a_director(): void
    {
        $lead = $this->user('Project Lead');
        $claim = $this->expenses->submit($this->expenses->save(null, $lead, ['title' => 'Books'], [[
            'expense_date' => '2026-12-10', 'merchant' => 'Shop', 'description' => 'Book', 'account_id' => $this->acc('6900'), 'tax_code_id' => null, 'amount' => 5000,
        ]]));
        $this->assertFalse($this->expenses->canReview($claim, $lead));

        $this->actingAs($lead)->post(route('purchases.expenses.reject', $claim), ['review_note' => 'x'])->assertSessionHasErrors();
        $this->assertSame('submitted', $claim->fresh()->status);
        $this->actingAs($this->user('Finance'))->post(route('purchases.expenses.reject', $claim), ['review_note' => 'Which project?'])->assertRedirect();
        $this->assertSame('rejected', $claim->fresh()->status);

        $this->actingAs($lead)->get(route('purchases.expenses.edit', $claim))->assertOk()->assertSee('Which project?');
    }

    public function test_receipt_totals_that_cannot_split_exactly_still_balance_the_books(): void
    {
        $gross = null;
        foreach (range(100, 3000) as $fils) {
            [$net, $vat] = Expenses::split($fils, 500);
            if ($net + Money::percentOf($net, 500) !== $fils) {
                $gross = $fils;
                break;
            }
        }
        $this->assertNotNull($gross, 'Some receipt totals have no exact split at 5%.');

        $staff = $this->user();
        $claim = $this->expenses->save(null, $staff, ['title' => 'Coffee'], [[
            'expense_date' => '2026-12-10', 'merchant' => 'Cafe', 'description' => 'Coffee', 'account_id' => $this->acc('6310'),
            'tax_code_id' => $this->tax('P-SR'), 'amount' => $gross, 'receipt' => $this->receipt(),
        ]]);
        $this->expenses->approve($this->expenses->submit($claim), $this->user('Finance'));

        $this->assertSame(-$gross, $this->accountTotal('2120'), 'The claimant is owed exactly the receipt total.');
        $this->assertSame(0, (int) JournalLine::selectRaw('coalesce(sum(debit) - sum(credit), 0) as b')->value('b'));
    }

    public function test_bills_and_claims_count_against_the_project_profit(): void
    {
        $customer = Customer::create(['name' => 'Palm Retail', 'emirate' => 'Dubai', 'country' => Customer::UAE, 'payment_terms_days' => 30]);
        $project = Project::create(['code' => 'PRJ-0001', 'name' => 'App', 'customer_id' => $customer->id, 'status' => 'active', 'billing_type' => 'fixed', 'contract_value' => 1000000]);
        $this->bill($this->supplier(), [$this->line('2000', '5010')], ['project_id' => $project->id]);
        $this->bill($this->supplier(['name' => 'Other', 'trn' => null]), [$this->line('999', '5010')]);
        $claim = $this->expenses->save(null, $this->user(), ['title' => 'Taxi', 'project_id' => $project->id], [[
            'expense_date' => '2026-12-10', 'merchant' => 'RTA', 'description' => 'Taxi', 'account_id' => $this->acc('6300'), 'tax_code_id' => null, 'amount' => 5000,
        ]]);
        $this->expenses->approve($this->expenses->submit($claim), $this->user('Finance'));

        $stats = app(Projects::class)->stats($project);
        $this->assertSame(200000 + 5000, $stats['other_costs'], 'Costs are counted before VAT.');
    }

    public function test_the_approval_limit_is_set_in_company_settings(): void
    {
        $director = $this->user('Director');
        $company = Company::current();
        $this->actingAs($director)->put(route('admin.company.update'), [
            'name' => $company->name, 'fiscal_year_start_month' => 1, 'vat_return_period' => 'quarterly', 'purchase_approval_limit' => '12,500',
        ])->assertRedirect();
        $this->assertSame(1250000, Company::current()->purchase_approval_limit);

        $this->actingAs($director)->put(route('admin.company.update'), [
            'name' => $company->name, 'fiscal_year_start_month' => 1, 'vat_return_period' => 'quarterly', 'purchase_approval_limit' => 'lots',
        ])->assertSessionHasErrors('purchase_approval_limit');
    }

    public function test_every_purchases_screen_opens_for_a_director(): void
    {
        $director = $this->user('Director');
        $supplier = $this->supplier();
        $bill = $this->bill($supplier, [$this->line('100')]);
        $draft = $this->bill($supplier, [$this->line('50')], post: false);
        $order = $this->purchases->submitOrder($this->order($supplier, [$this->line('9000')], $director), $director);
        $payment = $this->purchases->paySupplier(['supplier_id' => $supplier->id, 'payment_date' => '2026-12-18', 'account_id' => $this->acc('1020'), 'method' => 'cheque', 'amount' => 5000], [], $director);
        $claim = $this->expenses->submit($this->expenses->save(null, $this->user(), ['title' => 'Taxi'], [[
            'expense_date' => '2026-12-10', 'merchant' => 'RTA', 'description' => 'Taxi', 'account_id' => $this->acc('6300'), 'tax_code_id' => $this->tax('P-SR'), 'amount' => 2100, 'receipt' => $this->receipt(),
        ]]));

        foreach ([
            route('purchases.bills.index'), route('purchases.bills.index', ['status' => 'overdue']), route('purchases.bills.create'),
            route('purchases.bills.show', $bill), route('purchases.bills.show', $draft), route('purchases.bills.edit', $draft),
            route('purchases.orders.index'), route('purchases.orders.create'), route('purchases.orders.show', $order), route('purchases.orders.approvals'),
            route('purchases.payments.index'), route('purchases.payments.create'), route('purchases.payments.create', ['bill' => $bill->id]), route('purchases.payments.show', $payment),
            route('purchases.suppliers.index'), route('purchases.suppliers.create'), route('purchases.suppliers.show', $supplier), route('purchases.suppliers.edit', $supplier),
            route('purchases.payables'), route('purchases.expenses.mine'), route('purchases.expenses.create'), route('purchases.expenses.approvals'),
            route('purchases.expenses.to-pay'), route('purchases.expenses.show', $claim), route('admin.company.edit'),
        ] as $url) {
            $this->actingAs($director)->get($url)->assertOk();
        }
        $this->actingAs($director)->get(route('purchases.home'))->assertRedirect(route('purchases.bills.index'));
    }

    public function test_staff_only_see_their_own_expense_claims(): void
    {
        $staff = $this->user();
        $this->actingAs($staff)->get(route('purchases.home'))->assertRedirect(route('purchases.expenses.mine'));
        $this->actingAs($staff)->get(route('purchases.expenses.mine'))->assertOk()->assertDontSee('Bills');
        $this->actingAs($staff)->get(route('purchases.bills.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('purchases.suppliers.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('purchases.expenses.approvals'))->assertForbidden();
        $this->actingAs($staff)->get(route('purchases.expenses.to-pay'))->assertForbidden();

        $other = $this->expenses->save(null, $this->user(), ['title' => 'Not mine'], [[
            'expense_date' => '2026-12-10', 'merchant' => 'X', 'description' => 'Y', 'account_id' => $this->acc('6900'), 'tax_code_id' => null, 'amount' => 100,
        ]]);
        $this->actingAs($staff)->get(route('purchases.expenses.show', $other))->assertForbidden();
        $this->actingAs($staff)->get(route('purchases.expenses.edit', $other))->assertForbidden();
    }

    public function test_a_supplier_can_be_added_from_the_form(): void
    {
        $finance = $this->user('Finance');
        $this->actingAs($finance)->post(route('purchases.suppliers.store'), [
            'name' => 'Desk & Co', 'country' => Supplier::UAE, 'trn' => '1001', 'payment_terms_days' => 30,
        ])->assertSessionHasErrors('trn');

        $this->actingAs($finance)->post(route('purchases.suppliers.store'), [
            'name' => 'Desk & Co', 'country' => Supplier::UAE, 'trn' => '100888111200003', 'payment_terms_days' => 30,
            'default_account_id' => $this->acc('1500'), 'is_active' => '1',
        ])->assertRedirect();
        $this->assertSame($this->acc('1500'), Supplier::where('name', 'Desk & Co')->value('default_account_id'));
    }
}
