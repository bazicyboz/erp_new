<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\NumberSeries;
use App\Models\SalesDocument;
use App\Models\TaxCode;
use App\Models\TimesheetEntry;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Quotations, invoices, credit notes and customer payments. Everything that reaches the books goes through the
 * Ledger: issuing an invoice debits Accounts receivable and credits income with VAT, a credit note does the opposite,
 * and a payment moves money from Accounts receivable to the bank.
 */
class Sales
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
            $milli = self::quantityMilli((string) $row['quantity']);
            if ($milli === null || $milli <= 0) {
                $errors["lines.$i.quantity"] = "Line $n: the quantity must be a number above zero, with up to 3 decimals.";

                continue;
            }
            $tax = $row['tax_code_id'] ? $taxCodes->get($row['tax_code_id']) : null;
            if ($tax && $tax->direction !== 'sales') {
                $errors["lines.$i.tax_code_id"] = "Line $n: pick a sales VAT code.";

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

    /** Create or update a draft invoice or a quotation. */
    public function save(?SalesDocument $doc, string $type, array $header, array $rows, ?User $user): SalesDocument
    {
        if ($doc && ! $doc->isEditable()) {
            throw ValidationException::withMessages(['document' => 'This '.strtolower($doc->typeLabel()).' can\'t be changed any more.']);
        }
        $lines = $this->priceLines($rows);
        $customer = Customer::findOrFail($header['customer_id']);

        return DB::transaction(function () use ($doc, $type, $header, $lines, $user, $customer) {
            $doc ??= new SalesDocument(['type' => $type, 'status' => 'draft', 'created_by' => $user?->id]);
            $issue = Carbon::parse($header['issue_date']);
            $doc->fill([
                'customer_id' => $customer->id,
                'issue_date' => $issue->toDateString(),
                'supply_date' => $header['supply_date'] ?? null,
                'due_date' => $type === 'invoice' ? ($header['due_date'] ?? $issue->copy()->addDays($customer->payment_terms_days)->toDateString()) : null,
                'valid_until' => $type === 'quotation' ? ($header['valid_until'] ?? $issue->copy()->addDays(30)->toDateString()) : null,
                'emirate' => $header['emirate'] ?? $customer->emirate,
                'reference' => $header['reference'] ?? null,
                'notes' => $header['notes'] ?? null,
            ]);
            if (array_key_exists('project_id', $header)) {
                $doc->project_id = $header['project_id'] ?: null;
            }
            if ($type === 'quotation' && ! $doc->number) {
                $doc->number = NumberSeries::take('quotation');
            }
            $this->fillTotals($doc, $lines);
            $doc->save();

            $doc->lines()->delete();
            foreach ($lines as $i => $line) {
                $doc->lines()->create($line + ['line_no' => $i + 1]);
            }

            return $doc->load('lines');
        });
    }

    public function deleteDraft(SalesDocument $doc): void
    {
        if (! $doc->isDraft() || $doc->type === 'credit_note') {
            throw ValidationException::withMessages(['document' => 'Only drafts can be deleted. Void an issued invoice instead.']);
        }
        DB::transaction(function () use ($doc) {
            SalesDocument::where('related_id', $doc->id)->update(['related_id' => null]);
            TimesheetEntry::where('sales_document_id', $doc->id)->update(['sales_document_id' => null]);
            $doc->delete();
        });
    }

    /** Give the invoice its number and post it to the books. */
    public function issue(SalesDocument $doc, ?User $user): SalesDocument
    {
        return DB::transaction(function () use ($doc, $user) {
            $doc = SalesDocument::whereKey($doc->id)->lockForUpdate()->with(['lines.taxCode', 'customer'])->firstOrFail();
            if ($doc->type !== 'invoice' || ! $doc->isDraft()) {
                throw ValidationException::withMessages(['document' => 'Only draft invoices can be issued.']);
            }
            if ($doc->total <= 0) {
                throw ValidationException::withMessages(['document' => 'An invoice total must be above zero. Use a credit note to give money back.']);
            }

            $number = NumberSeries::take('sales_invoice');
            $rows = [['account_id' => $this->receivableAccountId(), 'description' => $doc->customer->name, 'debit' => $doc->total, 'credit' => 0]];
            foreach ($doc->lines as $line) {
                if ($line->net !== 0) {
                    $rows[] = $this->incomeRow($line, $doc->emirate, credit: $line->net > 0);
                }
            }
            $entry = $this->ledger->record([
                'entry_date' => $doc->issue_date->toDateString(),
                'reference' => $number,
                'memo' => 'Invoice: '.$doc->customer->name,
            ], $rows, $user, $doc);

            $doc->forceFill([
                'number' => $number, 'status' => 'issued', 'journal_entry_id' => $entry->id,
                'issued_by' => $user?->id, 'issued_at' => now(),
            ])->save();

            return $doc;
        });
    }

    /**
     * Issue a credit note against an invoice for some or all of its lines, up to what is still unpaid.
     *
     * @param  array<int, array{line_id:int, quantity:string}>  $credit
     */
    public function creditNote(SalesDocument $invoice, string $date, string $reason, array $credit, ?User $user): SalesDocument
    {
        return DB::transaction(function () use ($invoice, $date, $reason, $credit, $user) {
            $invoice = SalesDocument::whereKey($invoice->id)->lockForUpdate()->with(['lines.taxCode', 'customer'])->firstOrFail();
            if ($invoice->type !== 'invoice' || $invoice->status !== 'issued') {
                throw ValidationException::withMessages(['document' => 'Credit notes can only be raised on issued invoices.']);
            }
            if (Carbon::parse($date)->lt($invoice->issue_date)) {
                throw ValidationException::withMessages(['credit_date' => 'The credit note can\'t be dated before the invoice.']);
            }

            $rows = [];
            foreach ($credit as $c) {
                $line = $invoice->lines->firstWhere('id', (int) $c['line_id']);
                $milli = self::quantityMilli((string) ($c['quantity'] ?? ''));
                if (! $line || $milli === null || $milli <= 0) {
                    continue;
                }
                if ($milli > (int) round((float) $line->quantity * 1000)) {
                    throw ValidationException::withMessages(['credit' => "You can't credit more than the {$line->quantityText()} invoiced on \"{$line->description}\"."]);
                }
                $rows[] = [
                    'description' => $line->description, 'quantity' => $milli / 1000, 'unit_price' => $line->unit_price,
                    'account_id' => $line->account_id, 'tax_code_id' => $line->tax_code_id,
                ];
            }
            if ($rows === []) {
                throw ValidationException::withMessages(['credit' => 'Enter a quantity to credit on at least one line.']);
            }
            $lines = $this->priceLines(array_map(fn ($r) => ['quantity' => number_format($r['quantity'], 3, '.', '')] + $r, $rows));

            $note = new SalesDocument([
                'type' => 'credit_note', 'status' => 'issued', 'customer_id' => $invoice->customer_id, 'project_id' => $invoice->project_id,
                'issue_date' => $date, 'emirate' => $invoice->emirate, 'reference' => $invoice->number,
                'notes' => $reason, 'related_id' => $invoice->id, 'created_by' => $user?->id,
            ]);
            $this->fillTotals($note, $lines);
            if ($note->total <= 0) {
                throw ValidationException::withMessages(['credit' => 'The credit note total must be above zero.']);
            }
            if ($note->total > $invoice->balance()) {
                throw ValidationException::withMessages(['credit' => sprintf(
                    'The credit note (%s) is more than what is still unpaid on %s (%s). If the customer already paid, record the refund in Accounting.',
                    Money::format($note->total), $invoice->number, Money::format($invoice->balance()))]);
            }
            $note->number = NumberSeries::take('credit_note');
            $note->forceFill(['issued_by' => $user?->id, 'issued_at' => now()])->save();
            foreach ($lines as $i => $line) {
                $note->lines()->create($line + ['line_no' => $i + 1]);
            }
            $note->load('lines.taxCode');

            $ledgerRows = [['account_id' => $this->receivableAccountId(), 'description' => $invoice->customer->name, 'debit' => 0, 'credit' => $note->total]];
            foreach ($note->lines as $line) {
                if ($line->net !== 0) {
                    $ledgerRows[] = $this->incomeRow($line, $note->emirate, credit: $line->net < 0);
                }
            }
            $entry = $this->ledger->record([
                'entry_date' => $date, 'reference' => $note->number,
                'memo' => 'Credit note for '.$invoice->number.': '.$reason,
            ], $ledgerRows, $user, $note);
            $note->forceFill(['journal_entry_id' => $entry->id])->save();

            $invoice->increment('amount_credited', $note->total);

            return $note;
        });
    }

    /** Cancel an issued invoice that nothing has been paid or credited against, by reversing its entry. */
    public function void(SalesDocument $doc, string $date, string $reason, ?User $user): SalesDocument
    {
        return DB::transaction(function () use ($doc, $date, $reason, $user) {
            $doc = SalesDocument::whereKey($doc->id)->lockForUpdate()->with('journalEntry')->firstOrFail();
            if ($doc->type !== 'invoice' || $doc->status !== 'issued') {
                throw ValidationException::withMessages(['document' => 'Only issued invoices can be voided.']);
            }
            if ($doc->amount_paid > 0 || $doc->amount_credited > 0) {
                throw ValidationException::withMessages(['document' => 'This invoice has payments or credit notes against it. Raise a credit note for what is left instead.']);
            }
            $this->ledger->reverse($doc->journalEntry, $date, $user, 'Invoice voided: '.$reason);
            TimesheetEntry::where('sales_document_id', $doc->id)->update(['sales_document_id' => null]);
            $doc->forceFill(['status' => 'void', 'voided_at' => Carbon::parse($date)->startOfDay(), 'void_reason' => $reason])->save();

            return $doc;
        });
    }

    /** Copy an accepted or sent quotation into a new draft invoice. */
    public function convertQuotation(SalesDocument $quote, ?User $user): SalesDocument
    {
        if ($quote->type !== 'quotation' || in_array($quote->status, ['invoiced', 'declined'], true)) {
            throw ValidationException::withMessages(['document' => 'This quotation can\'t be turned into an invoice.']);
        }

        return DB::transaction(function () use ($quote, $user) {
            $today = now(Company::current()->timezone)->toDateString();
            $invoice = $this->save(null, 'invoice', [
                'customer_id' => $quote->customer_id, 'issue_date' => $today, 'emirate' => $quote->emirate,
                'reference' => $quote->reference, 'notes' => $quote->notes,
            ], $quote->lines->map(fn ($l) => $l->only(['description', 'quantity', 'unit_price', 'account_id', 'tax_code_id']))->all(), $user);
            $invoice->forceFill(['related_id' => $quote->id])->save();
            $quote->forceFill(['status' => 'invoiced'])->save();

            return $invoice;
        });
    }

    public function setQuotationStatus(SalesDocument $quote, string $status): void
    {
        if ($quote->type !== 'quotation' || $quote->status === 'invoiced' || ! in_array($status, ['draft', 'sent', 'accepted', 'declined'], true)) {
            throw ValidationException::withMessages(['document' => 'That status change isn\'t possible.']);
        }
        $quote->update(['status' => $status, 'sent_at' => $status === 'sent' ? ($quote->sent_at ?? now()) : $quote->sent_at]);
    }

    /**
     * Record money received from a customer and set it against their invoices.
     * With no allocations given, it pays the oldest invoices first.
     *
     * @param  array<int, int>  $allocations  invoice id => fils
     */
    public function receivePayment(array $data, array $allocations, ?User $user): CustomerPayment
    {
        return DB::transaction(function () use ($data, $allocations, $user) {
            $amount = (int) $data['amount'];
            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'The amount must be above zero.']);
            }
            $bank = Account::whereKey($data['account_id'])->whereIn('subtype', ['bank', 'cash'])->where('is_active', true)->first();
            if (! $bank) {
                throw ValidationException::withMessages(['account_id' => 'Pick the bank or cash account the money went into.']);
            }
            $invoices = SalesDocument::where('customer_id', $data['customer_id'])->openInvoices()
                ->orderBy('due_date')->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $allocations = array_filter($allocations, fn ($a) => $a !== 0);
            if ($allocations === []) {
                $left = $amount;
                foreach ($invoices as $inv) {
                    if ($left === 0) {
                        break;
                    }
                    $allocations[$inv->id] = min($left, $inv->balance());
                    $left -= $allocations[$inv->id];
                }
            }
            foreach ($allocations as $id => $fils) {
                $inv = $invoices->get($id);
                if (! $inv || $fils < 0 || $fils > $inv->balance()) {
                    throw ValidationException::withMessages(['allocations' => 'Each amount must be no more than what is still owed on that invoice.']);
                }
            }
            if (array_sum($allocations) !== $amount) {
                throw ValidationException::withMessages(['allocations' => sprintf(
                    'The payment is %s but %s is set against invoices. They must match. Record any advance in Accounting.',
                    Money::format($amount), Money::format(array_sum($allocations)))]);
            }

            $customer = Customer::findOrFail($data['customer_id']);
            $payment = CustomerPayment::create([
                'number' => NumberSeries::take('customer_payment'),
                'customer_id' => $customer->id, 'payment_date' => $data['payment_date'], 'account_id' => $bank->id,
                'amount' => $amount, 'method' => $data['method'] ?? 'bank_transfer',
                'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null, 'created_by' => $user?->id,
            ]);
            foreach ($allocations as $id => $fils) {
                $payment->allocations()->create(['sales_document_id' => $id, 'amount' => $fils]);
                $invoices->get($id)->increment('amount_paid', $fils);
            }

            $entry = $this->ledger->record([
                'entry_date' => $payment->payment_date->toDateString(), 'reference' => $payment->number,
                'memo' => 'Payment from '.$customer->name.($payment->reference ? ' ('.$payment->reference.')' : ''),
            ], [
                ['account_id' => $bank->id, 'description' => $customer->name, 'debit' => $amount, 'credit' => 0],
                ['account_id' => $this->receivableAccountId(), 'description' => $customer->name, 'debit' => 0, 'credit' => $amount],
            ], $user, $payment);
            $payment->forceFill(['journal_entry_id' => $entry->id])->save();

            return $payment;
        });
    }

    /** Undo a payment recorded by mistake, for example a bounced cheque. The invoices become unpaid again. */
    public function reversePayment(CustomerPayment $payment, string $date, string $reason, ?User $user): CustomerPayment
    {
        return DB::transaction(function () use ($payment, $date, $reason, $user) {
            $payment = CustomerPayment::whereKey($payment->id)->lockForUpdate()->with(['allocations.document', 'journalEntry'])->firstOrFail();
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

    /** Receivables by age on a date, per customer. Buckets count days past the due date. */
    public function aging(Carbon $asOf): array
    {
        $buckets = ['current' => 'Not yet due', 'd30' => '1 to 30 days', 'd60' => '31 to 60 days', 'd90' => '61 to 90 days', 'older' => 'Over 90 days'];
        $rows = [];
        $totals = array_fill_keys(array_keys($buckets), 0) + ['total' => 0];

        $invoices = SalesDocument::with('customer')->openInvoices()->whereDate('issue_date', '<=', $asOf)->orderBy('due_date')->get();
        foreach ($invoices as $inv) {
            $days = $inv->due_date && $inv->due_date->lt($asOf) ? (int) $inv->due_date->diffInDays($asOf) : 0;
            $bucket = match (true) {
                $days <= 0 => 'current',
                $days <= 30 => 'd30',
                $days <= 60 => 'd60',
                $days <= 90 => 'd90',
                default => 'older',
            };
            $id = $inv->customer_id;
            $rows[$id] ??= ['customer' => $inv->customer, 'invoices' => []] + array_fill_keys(array_keys($buckets), 0) + ['total' => 0];
            $rows[$id][$bucket] += $inv->balance();
            $rows[$id]['total'] += $inv->balance();
            $rows[$id]['invoices'][] = $inv;
            $totals[$bucket] += $inv->balance();
            $totals['total'] += $inv->balance();
        }

        uasort($rows, fn ($a, $b) => $b['total'] <=> $a['total']);

        return ['buckets' => $buckets, 'rows' => array_values($rows), 'totals' => $totals];
    }

    /** "2.5" -> 2500, "abc" -> null. */
    public static function quantityMilli(string $input): ?int
    {
        $v = str_replace([',', ' '], '', trim($input));
        if (! preg_match('/^(\d+)(?:\.(\d{0,3}))?$/', $v, $m)) {
            return null;
        }

        return (int) $m[1] * 1000 + (int) str_pad($m[2] ?? '', 3, '0');
    }

    private function fillTotals(SalesDocument $doc, array $lines): void
    {
        $doc->subtotal = array_sum(array_column($lines, 'net'));
        $doc->vat_total = array_sum(array_column($lines, 'vat'));
        $doc->total = $doc->subtotal + $doc->vat_total;
    }

    private function incomeRow($line, ?string $emirate, bool $credit): array
    {
        $net = abs($line->net);

        return [
            'account_id' => $line->account_id,
            'description' => $line->description,
            'debit' => $credit ? 0 : $net,
            'credit' => $credit ? $net : 0,
            'tax_code_id' => $line->tax_code_id,
            'emirate' => $emirate,
        ];
    }

    private function receivableAccountId(): int
    {
        return Account::bySubtype('receivable')?->id
            ?? throw ValidationException::withMessages(['document' => 'There is no Accounts receivable account. Add one with the type "Customers owe us" in the chart of accounts.']);
    }
}
