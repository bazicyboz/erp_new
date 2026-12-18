<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Company;
use App\Models\NumberSeries;
use App\Models\PurchaseDocument;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\TaxCode;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Purchase orders, supplier bills and supplier payments.
 *
 * Orders don't touch the books. Above the company's approval limit, an order waits for someone with
 * purchases.approve, and nobody approves their own order except the Director. Posting a bill debits each line's
 * expense account, puts the VAT in VAT recoverable and credits Accounts payable. A reverse-charge line (imported
 * services) also self-assesses the VAT, so it is both payable and recoverable and the supplier is paid the net only.
 */
class Purchases
{
    public function __construct(private Ledger $ledger) {}

    /**
     * Work out each line's net and VAT. Quantities keep 3 decimals; amounts are fils.
     *
     * @param  array<int, array{description:string, quantity:string|int|float, unit_price:int, account_id:int, tax_code_id:?int}>  $rows
     */
    public function priceLines(array $rows): array
    {
        $taxCodes = TaxCode::whereIn('id', array_filter(array_column($rows, 'tax_code_id')))->get()->keyBy('id');
        $lines = [];
        $errors = [];

        foreach (array_values($rows) as $i => $row) {
            $n = $i + 1;
            $milli = Sales::quantityMilli((string) $row['quantity']);
            if ($milli === null || $milli <= 0) {
                $errors["lines.$i.quantity"] = "Line $n: the quantity must be a number above zero, with up to 3 decimals.";

                continue;
            }
            $tax = $row['tax_code_id'] ? $taxCodes->get($row['tax_code_id']) : null;
            if ($tax && $tax->direction !== 'purchase') {
                $errors["lines.$i.tax_code_id"] = "Line $n: pick a purchase VAT code.";

                continue;
            }
            $price = (int) $row['unit_price'];
            $product = $milli * $price;
            $net = ($product < 0 ? -1 : 1) * intdiv(abs($product) + 500, 1000);
            $lines[] = [
                'description' => $row['description'],
                'quantity' => number_format($milli / 1000, 3, '.', ''),
                'unit_price' => $price,
                'account_id' => (int) $row['account_id'],
                'tax_code_id' => $tax?->id,
                'net' => $net,
                'vat' => $tax ? Money::percentOf($net, $tax->rate_bp) : 0,
                '_rc' => $tax?->kind === 'reverse_charge',
            ];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Add at least one line.']);
        }

        return $lines;
    }

    /** Create or update a draft order or bill. */
    public function save(?PurchaseDocument $doc, string $type, array $header, array $rows, ?User $user): PurchaseDocument
    {
        if ($doc && ! $doc->isEditable()) {
            throw ValidationException::withMessages(['document' => 'This '.strtolower($doc->typeLabel()).' can\'t be changed any more.']);
        }
        $lines = $this->priceLines($rows);
        $supplier = Supplier::findOrFail($header['supplier_id']);
        if ($type === 'bill' && filled($header['supplier_reference'] ?? null)) {
            $this->assertNewReference($supplier, $header['supplier_reference'], $doc);
        }

        return DB::transaction(function () use ($doc, $type, $header, $lines, $user, $supplier) {
            $doc ??= new PurchaseDocument(['type' => $type, 'status' => 'draft', 'created_by' => $user?->id]);
            $date = Carbon::parse($header['issue_date']);
            $doc->fill([
                'supplier_id' => $supplier->id,
                'issue_date' => $date->toDateString(),
                'due_date' => $type === 'bill' ? (($header['due_date'] ?? null) ?: $date->copy()->addDays($supplier->payment_terms_days)->toDateString()) : null,
                'expected_date' => $type === 'order' ? ($header['expected_date'] ?? null) : null,
                'supplier_reference' => $header['supplier_reference'] ?? null,
                'notes' => $header['notes'] ?? null,
            ]);
            if (array_key_exists('project_id', $header)) {
                $doc->project_id = $header['project_id'] ?: null;
            }
            if ($type === 'order' && ! $doc->number) {
                $doc->number = NumberSeries::take('purchase_order');
            }
            $this->fillTotals($doc, $lines);
            $doc->save();

            $doc->lines()->delete();
            foreach ($lines as $i => $line) {
                unset($line['_rc']);
                $doc->lines()->create($line + ['line_no' => $i + 1]);
            }

            return $doc->load('lines');
        });
    }

    public function deleteDraft(PurchaseDocument $doc): void
    {
        if (! $doc->isDraft()) {
            throw ValidationException::withMessages(['document' => $doc->type === 'bill'
                ? 'Only draft bills can be deleted. Void a posted bill instead.'
                : 'Only draft orders can be deleted. Cancel this order instead.']);
        }
        DB::transaction(function () use ($doc) {
            if ($doc->type === 'bill' && $doc->related_id) {
                PurchaseDocument::whereKey($doc->related_id)->where('status', 'billed')->update(['status' => 'approved']);
            }
            $doc->delete();
        });
    }

    /** The approval limit in fils, from company settings. */
    public function approvalLimit(): int
    {
        return (int) Company::current()->purchase_approval_limit;
    }

    /** Send an order on. Up to the approval limit it is approved straight away; above it, it waits for an approver. */
    public function submitOrder(PurchaseDocument $order, ?User $user): PurchaseDocument
    {
        return DB::transaction(function () use ($order, $user) {
            $order = PurchaseDocument::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->type !== 'order' || $order->status !== 'draft') {
                throw ValidationException::withMessages(['document' => 'Only a draft order can be sent for approval.']);
            }
            $order->submitted_at = now();
            $order->review_note = null;
            if ($order->subtotal <= $this->approvalLimit()) {
                $order->forceFill(['status' => 'approved', 'approved_by' => $user?->id, 'approved_at' => now()]);
            } else {
                $order->status = 'pending';
            }
            $order->save();

            return $order;
        });
    }

    public function canApprove(PurchaseDocument $order, User $user): bool
    {
        return $user->can('purchases.approve')
            && ($order->created_by !== $user->id || $user->hasRole(config('erp.protected_role')));
    }

    public function approveOrder(PurchaseDocument $order, User $approver): PurchaseDocument
    {
        return DB::transaction(function () use ($order, $approver) {
            $order = PurchaseDocument::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertPending($order, $approver);
            $order->forceFill(['status' => 'approved', 'approved_by' => $approver->id, 'approved_at' => now(), 'review_note' => null])->save();

            return $order;
        });
    }

    public function rejectOrder(PurchaseDocument $order, User $approver, string $note): PurchaseDocument
    {
        return DB::transaction(function () use ($order, $approver, $note) {
            $order = PurchaseDocument::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertPending($order, $approver);
            $order->forceFill(['status' => 'draft', 'review_note' => $note, 'approved_by' => $approver->id, 'approved_at' => null])->save();

            return $order;
        });
    }

    public function cancelOrder(PurchaseDocument $order, string $reason): PurchaseDocument
    {
        if ($order->type !== 'order' || ! in_array($order->status, ['draft', 'pending', 'approved'], true)) {
            throw ValidationException::withMessages(['document' => 'Only orders that aren\'t billed yet can be cancelled.']);
        }
        $order->forceFill(['status' => 'cancelled', 'void_reason' => $reason, 'voided_at' => now()])->save();

        return $order;
    }

    /** Copy an approved order into a draft bill. The supplier's invoice number is added when the bill arrives. */
    public function billFromOrder(PurchaseDocument $order, ?User $user): PurchaseDocument
    {
        if ($order->type !== 'order' || $order->status !== 'approved') {
            throw ValidationException::withMessages(['document' => 'Only an approved order can be turned into a bill.']);
        }

        return DB::transaction(function () use ($order, $user) {
            $bill = $this->save(null, 'bill', [
                'supplier_id' => $order->supplier_id,
                'issue_date' => now(Company::current()->timezone)->toDateString(),
                'project_id' => $order->project_id,
                'notes' => $order->notes,
            ], $order->lines->map(fn ($l) => $l->only(['description', 'quantity', 'unit_price', 'account_id', 'tax_code_id']))->all(), $user);
            $bill->forceFill(['related_id' => $order->id])->save();
            $order->forceFill(['status' => 'billed'])->save();

            return $bill;
        });
    }

    /** Give the bill its number and post it to the books. */
    public function postBill(PurchaseDocument $doc, ?User $user): PurchaseDocument
    {
        return DB::transaction(function () use ($doc, $user) {
            $doc = PurchaseDocument::whereKey($doc->id)->lockForUpdate()->with(['lines.taxCode', 'supplier'])->firstOrFail();
            if ($doc->type !== 'bill' || ! $doc->isDraft()) {
                throw ValidationException::withMessages(['document' => 'Only draft bills can be posted.']);
            }
            if (blank($doc->supplier_reference)) {
                throw ValidationException::withMessages(['supplier_reference' => 'Add the supplier\'s invoice number before posting, so the same bill can\'t be entered twice.']);
            }
            $this->assertNewReference($doc->supplier, $doc->supplier_reference, $doc);
            if ($doc->total <= 0) {
                throw ValidationException::withMessages(['document' => 'A bill total must be above zero.']);
            }

            $number = NumberSeries::take('supplier_bill');
            $rows = [];
            foreach ($doc->lines as $line) {
                if ($line->net !== 0) {
                    $net = abs($line->net);
                    $rows[] = [
                        'account_id' => $line->account_id, 'description' => $line->description,
                        'debit' => $line->net > 0 ? $net : 0, 'credit' => $line->net > 0 ? 0 : $net,
                        'tax_code_id' => $line->tax_code_id,
                    ];
                }
            }
            $rows[] = ['account_id' => $this->payableAccountId(), 'description' => $doc->supplier->name.' '.$doc->supplier_reference, 'debit' => 0, 'credit' => $doc->total];

            $entry = $this->ledger->record([
                'entry_date' => $doc->issue_date->toDateString(),
                'reference' => $number,
                'memo' => 'Bill from '.$doc->supplier->name.' ('.$doc->supplier_reference.')',
            ], $rows, $user, $doc);

            $doc->forceFill([
                'number' => $number, 'status' => 'posted', 'journal_entry_id' => $entry->id,
                'posted_by' => $user?->id, 'posted_at' => now(),
            ])->save();

            return $doc;
        });
    }

    /** Cancel a posted bill that nothing has been paid against, by reversing its entry. Its order can be billed again. */
    public function voidBill(PurchaseDocument $doc, string $date, string $reason, ?User $user): PurchaseDocument
    {
        return DB::transaction(function () use ($doc, $date, $reason, $user) {
            $doc = PurchaseDocument::whereKey($doc->id)->lockForUpdate()->with('journalEntry')->firstOrFail();
            if ($doc->type !== 'bill' || $doc->status !== 'posted') {
                throw ValidationException::withMessages(['document' => 'Only posted bills can be voided.']);
            }
            if ($doc->amount_paid > 0) {
                throw ValidationException::withMessages(['document' => 'This bill has payments against it. Reverse those payments first.']);
            }
            $this->ledger->reverse($doc->journalEntry, $date, $user, 'Bill voided: '.$reason);
            $doc->forceFill(['status' => 'void', 'voided_at' => Carbon::parse($date)->startOfDay(), 'void_reason' => $reason])->save();
            if ($doc->related_id) {
                PurchaseDocument::whereKey($doc->related_id)->where('status', 'billed')->update(['status' => 'approved']);
            }

            return $doc;
        });
    }

    /**
     * Record money paid to a supplier and set it against their bills. With no allocations given, it pays the
     * bills due first.
     *
     * @param  array<int, int>  $allocations  bill id => fils
     */
    public function paySupplier(array $data, array $allocations, ?User $user): SupplierPayment
    {
        return DB::transaction(function () use ($data, $allocations, $user) {
            $amount = (int) $data['amount'];
            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'The amount must be above zero.']);
            }
            $bank = Account::whereKey($data['account_id'])->whereIn('subtype', ['bank', 'cash'])->where('is_active', true)->first();
            if (! $bank) {
                throw ValidationException::withMessages(['account_id' => 'Pick the bank or cash account the money was paid from.']);
            }
            $bills = PurchaseDocument::where('supplier_id', $data['supplier_id'])->openBills()
                ->orderBy('due_date')->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $allocations = array_filter($allocations, fn ($a) => $a !== 0);
            if ($allocations === []) {
                $left = $amount;
                foreach ($bills as $bill) {
                    if ($left === 0) {
                        break;
                    }
                    $allocations[$bill->id] = min($left, $bill->balance());
                    $left -= $allocations[$bill->id];
                }
            }
            foreach ($allocations as $id => $fils) {
                $bill = $bills->get($id);
                if (! $bill || $fils < 0 || $fils > $bill->balance()) {
                    throw ValidationException::withMessages(['allocations' => 'Each amount must be no more than what is still owed on that bill.']);
                }
            }
            if (array_sum($allocations) !== $amount) {
                throw ValidationException::withMessages(['allocations' => sprintf(
                    'The payment is %s but %s is set against bills. They must match. Record any advance in Accounting.',
                    Money::format($amount), Money::format(array_sum($allocations)))]);
            }

            $supplier = Supplier::findOrFail($data['supplier_id']);
            $payment = SupplierPayment::create([
                'number' => NumberSeries::take('supplier_payment'),
                'supplier_id' => $supplier->id, 'payment_date' => $data['payment_date'], 'account_id' => $bank->id,
                'amount' => $amount, 'method' => $data['method'] ?? 'bank_transfer',
                'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null, 'created_by' => $user?->id,
            ]);
            foreach ($allocations as $id => $fils) {
                $payment->allocations()->create(['purchase_document_id' => $id, 'amount' => $fils]);
                $bills->get($id)->increment('amount_paid', $fils);
            }

            $entry = $this->ledger->record([
                'entry_date' => $payment->payment_date->toDateString(), 'reference' => $payment->number,
                'memo' => 'Payment to '.$supplier->name.($payment->reference ? ' ('.$payment->reference.')' : ''),
            ], [
                ['account_id' => $this->payableAccountId(), 'description' => $supplier->name, 'debit' => $amount, 'credit' => 0],
                ['account_id' => $bank->id, 'description' => $supplier->name, 'debit' => 0, 'credit' => $amount],
            ], $user, $payment);
            $payment->forceFill(['journal_entry_id' => $entry->id])->save();

            return $payment;
        });
    }

    /** Undo a payment recorded by mistake. The bills it paid are open again. */
    public function reversePayment(SupplierPayment $payment, string $date, string $reason, ?User $user): SupplierPayment
    {
        return DB::transaction(function () use ($payment, $date, $reason, $user) {
            $payment = SupplierPayment::whereKey($payment->id)->lockForUpdate()->with(['allocations.document', 'journalEntry'])->firstOrFail();
            if ($payment->status !== 'posted') {
                throw ValidationException::withMessages(['payment' => 'This payment is already reversed.']);
            }
            $this->ledger->reverse($payment->journalEntry, $date, $user, 'Payment reversed: '.$reason);
            foreach ($payment->allocations as $a) {
                $a->document->decrement('amount_paid', $a->amount);
            }
            $payment->forceFill(['status' => 'reversed', 'notes' => trim(($payment->notes ? $payment->notes.' · ' : '').'Reversed: '.$reason)])->save();

            return $payment;
        });
    }

    /** What we owe suppliers on a date, by days past the due date. */
    public function aging(Carbon $asOf): array
    {
        $buckets = ['current' => 'Not yet due', 'd30' => '1 to 30 days', 'd60' => '31 to 60 days', 'd90' => '61 to 90 days', 'older' => 'Over 90 days'];
        $rows = [];
        $totals = array_fill_keys(array_keys($buckets), 0) + ['total' => 0];

        $bills = PurchaseDocument::with('supplier')->openBills()->whereDate('issue_date', '<=', $asOf)->orderBy('due_date')->get();
        foreach ($bills as $bill) {
            $days = $bill->due_date && $bill->due_date->lt($asOf) ? (int) $bill->due_date->diffInDays($asOf) : 0;
            $bucket = match (true) {
                $days <= 0 => 'current',
                $days <= 30 => 'd30',
                $days <= 60 => 'd60',
                $days <= 90 => 'd90',
                default => 'older',
            };
            $id = $bill->supplier_id;
            $rows[$id] ??= ['supplier' => $bill->supplier, 'bills' => []] + array_fill_keys(array_keys($buckets), 0) + ['total' => 0];
            $rows[$id][$bucket] += $bill->balance();
            $rows[$id]['total'] += $bill->balance();
            $rows[$id]['bills'][] = $bill;
            $totals[$bucket] += $bill->balance();
            $totals['total'] += $bill->balance();
        }

        uasort($rows, fn ($a, $b) => $b['total'] <=> $a['total']);

        return ['buckets' => $buckets, 'rows' => array_values($rows), 'totals' => $totals];
    }

    private function fillTotals(PurchaseDocument $doc, array $lines): void
    {
        $rc = array_filter($lines, fn ($l) => $l['_rc']);
        $doc->subtotal = array_sum(array_column($lines, 'net'));
        $doc->reverse_charge_vat = array_sum(array_column($rc, 'vat'));
        $doc->vat_total = array_sum(array_column($lines, 'vat')) - $doc->reverse_charge_vat;
        $doc->total = $doc->subtotal + $doc->vat_total;
    }

    private function assertNewReference(Supplier $supplier, string $reference, ?PurchaseDocument $except): void
    {
        $clash = PurchaseDocument::where('type', 'bill')->where('supplier_id', $supplier->id)
            ->where('supplier_reference', $reference)->where('status', '!=', 'void')
            ->when($except?->id, fn ($q, $id) => $q->whereKeyNot($id))->first();
        if ($clash) {
            throw ValidationException::withMessages(['supplier_reference' => "{$supplier->name}'s invoice {$reference} is already entered as {$clash->displayNumber()}."]);
        }
    }

    private function assertPending(PurchaseDocument $order, User $approver): void
    {
        if ($order->type !== 'order' || $order->status !== 'pending') {
            throw ValidationException::withMessages(['document' => 'Only an order waiting for approval can be approved or sent back.']);
        }
        if (! $this->canApprove($order, $approver)) {
            throw ValidationException::withMessages(['document' => $approver->can('purchases.approve')
                ? 'Someone else needs to approve your own order.'
                : 'You can\'t approve orders above the limit.']);
        }
    }

    private function payableAccountId(): int
    {
        return Account::bySubtype('payable')?->id
            ?? throw ValidationException::withMessages(['document' => 'There is no Accounts payable account. Add one with the type "We owe suppliers" in the chart of accounts.']);
    }
}
