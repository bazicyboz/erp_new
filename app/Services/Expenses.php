<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Company;
use App\Models\ExpenseClaim;
use App\Models\NumberSeries;
use App\Models\TaxCode;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Staff expense claims. People type each receipt's amount as printed, VAT included, and the app splits out the VAT.
 * Approval posts the claim: expenses and reclaimable VAT are debited and "Staff expense claims payable" is credited.
 * Paying it moves that amount from the bank. Nobody approves their own claim except the Director.
 */
class Expenses
{
    /** Receipts live on the private local disk, never under public_html. */
    public const DISK = 'local';

    public function __construct(private Ledger $ledger) {}

    /**
     * Split a receipt total into net and VAT so that net + VAT is exactly the receipt total where possible.
     *
     * @return array{0:int, 1:int} [net, vat]
     */
    public static function split(int $gross, int $rateBp): array
    {
        if ($rateBp <= 0) {
            return [$gross, 0];
        }
        $guess = intdiv($gross * 10000 + intdiv(10000 + $rateBp, 2), 10000 + $rateBp);
        foreach ([0, -1, 1, -2, 2] as $d) {
            $net = $guess + $d;
            if ($net + Money::percentOf($net, $rateBp) === $gross) {
                return [$net, $gross - $net];
            }
        }

        return [$guess, $gross - $guess];
    }

    /**
     * Create or update a claim that hasn't been sent, or one that was sent back.
     *
     * @param  array<int, array{expense_date:string, merchant:?string, description:string, account_id:int, tax_code_id:?int, amount:int, receipt?:?UploadedFile, receipt_path?:?string, receipt_name?:?string}>  $rows
     */
    public function save(?ExpenseClaim $claim, User $owner, array $header, array $rows): ExpenseClaim
    {
        if ($claim && ! $claim->isEditable()) {
            throw ValidationException::withMessages(['claim' => 'This claim is with an approver, so it can\'t be changed. Take it back first.']);
        }
        if ($rows === []) {
            throw ValidationException::withMessages(['lines' => 'Add at least one receipt.']);
        }
        $taxCodes = TaxCode::whereIn('id', array_filter(array_column($rows, 'tax_code_id')))->get()->keyBy('id');
        $today = now(Company::current()->timezone)->toDateString();
        $lines = [];
        $errors = [];
        foreach (array_values($rows) as $i => $row) {
            $n = $i + 1;
            $tax = $row['tax_code_id'] ? $taxCodes->get($row['tax_code_id']) : null;
            if ($tax && ($tax->direction !== 'purchase' || $tax->kind === 'reverse_charge')) {
                $errors["lines.$i.tax_code_id"] = "Line $n: pick 5% VAT or no VAT.";
            }
            if ((int) $row['amount'] <= 0) {
                $errors["lines.$i.amount"] = "Line $n: the amount must be above zero.";
            }
            if ($row['expense_date'] > $today) {
                $errors["lines.$i.expense_date"] = "Line $n: the date can't be in the future.";
            }
            [$net, $vat] = self::split((int) $row['amount'], $tax?->rate_bp ?? 0);
            $lines[] = [
                'expense_date' => $row['expense_date'], 'merchant' => $row['merchant'] ?? null, 'description' => $row['description'],
                'account_id' => (int) $row['account_id'], 'tax_code_id' => $tax?->id,
                'amount' => (int) $row['amount'], 'net' => $net, 'vat' => $vat,
                'receipt' => $row['receipt'] ?? null, 'receipt_path' => $row['receipt_path'] ?? null, 'receipt_name' => $row['receipt_name'] ?? null,
            ];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($claim, $owner, $header, $lines) {
            $claim ??= new ExpenseClaim(['user_id' => $owner->id]);
            $claim->fill(['title' => $header['title'], 'project_id' => ($header['project_id'] ?? null) ?: null]);
            $claim->total = array_sum(array_column($lines, 'amount'));
            $claim->vat_total = array_sum(array_column($lines, 'vat'));
            $claim->save();

            $kept = [];
            $claim->lines()->delete();
            foreach ($lines as $i => $line) {
                if ($line['receipt'] instanceof UploadedFile) {
                    $file = $line['receipt'];
                    $line['receipt_path'] = $file->storeAs('receipts/'.$claim->id, Str::uuid().'.'.strtolower($file->getClientOriginalExtension() ?: 'bin'), self::DISK);
                    $line['receipt_name'] = Str::limit($file->getClientOriginalName(), 140, '');
                } elseif ($line['receipt_path'] && ! str_starts_with($line['receipt_path'], 'receipts/'.$claim->id.'/')) {
                    // Only keep receipts that already belong to this claim.
                    $line['receipt_path'] = $line['receipt_name'] = null;
                }
                $kept[] = $line['receipt_path'];
                unset($line['receipt']);
                $claim->lines()->create($line + ['line_no' => $i + 1]);
            }
            $this->removeUnusedReceipts($claim, array_filter($kept));

            return $claim->load('lines');
        });
    }

    public function delete(ExpenseClaim $claim): void
    {
        if ($claim->status !== 'draft' || $claim->number) {
            throw ValidationException::withMessages(['claim' => 'Only a claim that was never sent can be deleted.']);
        }
        DB::transaction(function () use ($claim) {
            $claim->delete();
            Storage::disk(self::DISK)->deleteDirectory('receipts/'.$claim->id);
        });
    }

    public function submit(ExpenseClaim $claim): ExpenseClaim
    {
        return DB::transaction(function () use ($claim) {
            $claim = ExpenseClaim::whereKey($claim->id)->lockForUpdate()->with('lines.taxCode')->firstOrFail();
            if (! $claim->isEditable()) {
                throw ValidationException::withMessages(['claim' => 'This claim is already sent.']);
            }
            if ($claim->lines->isEmpty()) {
                throw ValidationException::withMessages(['claim' => 'Add at least one receipt before sending.']);
            }
            foreach ($claim->lines as $line) {
                if ($line->vat > 0 && ! $line->receipt_path) {
                    throw ValidationException::withMessages(['claim' => "Line {$line->line_no} claims VAT back, so it needs a photo or PDF of the tax invoice. Attach it, or set the line to no VAT."]);
                }
            }
            $claim->forceFill([
                'number' => $claim->number ?? NumberSeries::take('expense_claim'),
                'status' => 'submitted', 'submitted_at' => now(), 'review_note' => null,
            ])->save();

            return $claim;
        });
    }

    public function recall(ExpenseClaim $claim): ExpenseClaim
    {
        if ($claim->status !== 'submitted') {
            throw ValidationException::withMessages(['claim' => 'Only a claim waiting for approval can be taken back.']);
        }
        $claim->forceFill(['status' => 'draft', 'submitted_at' => null])->save();

        return $claim;
    }

    public function canReview(ExpenseClaim $claim, User $user): bool
    {
        return $user->can('expenses.approve')
            && ($claim->user_id !== $user->id || $user->hasRole(config('erp.protected_role')));
    }

    /** Approve and post the claim. The company now owes the amount to the person. */
    public function approve(ExpenseClaim $claim, User $approver): ExpenseClaim
    {
        return DB::transaction(function () use ($claim, $approver) {
            $claim = ExpenseClaim::whereKey($claim->id)->lockForUpdate()->with(['lines', 'user'])->firstOrFail();
            $this->assertReview($claim, $approver);
            $date = now(Company::current()->timezone)->toDateString();

            $rows = [];
            foreach ($claim->lines as $line) {
                $rows[] = [
                    'account_id' => $line->account_id, 'description' => trim($line->description.($line->merchant ? ', '.$line->merchant : '')),
                    'debit' => $line->net, 'credit' => 0, 'tax_code_id' => $line->tax_code_id,
                ];
            }
            $rows[] = ['account_id' => $this->claimsPayableId(), 'description' => $claim->user->name, 'debit' => 0, 'credit' => $claim->total];
            $rows = $this->absorbRounding($rows, $claim->lines);

            $entry = $this->ledger->record([
                'entry_date' => $date, 'reference' => $claim->number,
                'memo' => 'Expense claim: '.$claim->user->name.', '.$claim->title,
            ], $rows, $approver, $claim);

            $claim->forceFill([
                'status' => 'approved', 'reviewed_by' => $approver->id, 'reviewed_at' => now(),
                'review_note' => null, 'journal_entry_id' => $entry->id,
            ])->save();

            return $claim;
        });
    }

    public function reject(ExpenseClaim $claim, User $approver, string $note): ExpenseClaim
    {
        return DB::transaction(function () use ($claim, $approver, $note) {
            $claim = ExpenseClaim::whereKey($claim->id)->lockForUpdate()->firstOrFail();
            $this->assertReview($claim, $approver);
            $claim->forceFill(['status' => 'rejected', 'reviewed_by' => $approver->id, 'reviewed_at' => now(), 'review_note' => $note])->save();

            return $claim;
        });
    }

    /**
     * Pay approved claims from one bank account in one entry, for example on payroll day.
     *
     * @param  Collection<int, ExpenseClaim>|array<int, int>  $claims
     */
    public function pay(Collection|array $claims, array $data, ?User $user): Collection
    {
        return DB::transaction(function () use ($claims, $data, $user) {
            $ids = $claims instanceof Collection ? $claims->pluck('id')->all() : $claims;
            $claims = ExpenseClaim::whereKey($ids)->lockForUpdate()->with('user')->get();
            if ($claims->isEmpty()) {
                throw ValidationException::withMessages(['claims' => 'Tick at least one claim to pay.']);
            }
            if ($claims->contains(fn ($c) => $c->status !== 'approved')) {
                throw ValidationException::withMessages(['claims' => 'Only approved claims can be paid.']);
            }
            $bank = Account::whereKey($data['account_id'])->whereIn('subtype', ['bank', 'cash'])->where('is_active', true)->first();
            if (! $bank) {
                throw ValidationException::withMessages(['account_id' => 'Pick the bank or cash account the money was paid from.']);
            }
            $total = (int) $claims->sum('total');
            $numbers = $claims->pluck('number')->implode(', ');
            $entry = $this->ledger->record([
                'entry_date' => $data['payment_date'], 'reference' => $data['reference'] ?? Str::limit($numbers, 60, ''),
                'memo' => 'Expense claims paid: '.Str::limit($numbers, 150),
            ], [
                ['account_id' => $this->claimsPayableId(), 'description' => $claims->pluck('user.name')->unique()->implode(', '), 'debit' => $total, 'credit' => 0],
                ['account_id' => $bank->id, 'description' => 'Expense claims', 'debit' => 0, 'credit' => $total],
            ], $user);

            foreach ($claims as $claim) {
                $claim->forceFill([
                    'status' => 'paid', 'paid_on' => $data['payment_date'], 'payment_account_id' => $bank->id,
                    'payment_entry_id' => $entry->id, 'payment_reference' => $data['reference'] ?? null,
                ])->save();
            }

            return $claims;
        });
    }

    /** Who can open a receipt: the person who claimed it, approvers, and Finance. */
    public function canSeeReceipts(ExpenseClaim $claim, User $user): bool
    {
        return $claim->user_id === $user->id || $user->can('expenses.approve') || $user->can('payments.make') || $user->can('accounting.view');
    }

    /**
     * The ledger works VAT out from each net amount, which can differ from the receipt by a fils when no exact split
     * exists. Book any such fils on the first line's account, so the entry balances and the claim total stays as typed.
     */
    private function absorbRounding(array $rows, Collection $lines): array
    {
        $ledgerVat = 0;
        $codes = TaxCode::whereIn('id', $lines->pluck('tax_code_id')->filter())->get()->keyBy('id');
        foreach ($lines as $line) {
            $ledgerVat += $line->tax_code_id ? Money::percentOf($line->net, $codes[$line->tax_code_id]->rate_bp) : 0;
        }
        $diff = (int) $lines->sum('vat') - $ledgerVat;
        if ($diff !== 0) {
            $rows[] = ['account_id' => $rows[0]['account_id'], 'description' => 'Rounding on receipt VAT', 'debit' => max($diff, 0), 'credit' => max(-$diff, 0)];
        }

        return $rows;
    }

    private function assertReview(ExpenseClaim $claim, User $reviewer): void
    {
        if ($claim->status !== 'submitted') {
            throw ValidationException::withMessages(['claim' => 'Only a claim waiting for approval can be approved or sent back.']);
        }
        if (! $this->canReview($claim, $reviewer)) {
            throw ValidationException::withMessages(['claim' => 'Someone else needs to approve your own claim.']);
        }
    }

    private function removeUnusedReceipts(ExpenseClaim $claim, array $kept): void
    {
        $disk = Storage::disk(self::DISK);
        foreach ($disk->files('receipts/'.$claim->id) as $path) {
            if (! in_array($path, $kept, true)) {
                $disk->delete($path);
            }
        }
    }

    private function claimsPayableId(): int
    {
        return Account::bySubtype('claims_payable')?->id
            ?? throw ValidationException::withMessages(['claim' => 'There is no account for staff expense claims. Add a liability account with the type "We owe staff for expenses" in the chart of accounts.']);
    }
}
