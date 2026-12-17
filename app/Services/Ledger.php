<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\JournalEntry;
use App\Models\NumberSeries;
use App\Models\TaxCode;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place that writes to the books. Every entry balances, VAT lines are worked out here,
 * posted entries are never edited (they are reversed), and nothing is posted into a locked period.
 */
class Ledger
{
    /**
     * Turn the lines a person typed into the lines that get stored, adding VAT lines.
     *
     * @param  array<int, array{account_id:int, description?:?string, debit:int, credit:int, tax_code_id?:?int, emirate?:?string}>  $rows
     * @return array<int, array<string, mixed>> each with an optional '_vat_of' index pointing at its net line
     */
    public function buildLines(array $rows): array
    {
        $taxCodes = TaxCode::whereIn('id', array_filter(array_column($rows, 'tax_code_id')))->get()->keyBy('id');
        $company = Company::current();
        $lines = [];
        $errors = [];

        foreach (array_values($rows) as $i => $row) {
            $n = $i + 1;
            $debit = (int) ($row['debit'] ?? 0);
            $credit = (int) ($row['credit'] ?? 0);
            if (($debit > 0) === ($credit > 0) || $debit < 0 || $credit < 0) {
                $errors["lines.$i.debit"] = "Line $n needs an amount in either Debit or Credit, not both.";

                continue;
            }

            $tax = isset($row['tax_code_id']) && $row['tax_code_id'] ? $taxCodes->get($row['tax_code_id']) : null;
            $emirate = $row['emirate'] ?? null;
            if ($tax?->needsEmirate()) {
                $emirate = $emirate ?: $company->emirate;
                if (! $emirate) {
                    $errors["lines.$i.emirate"] = "Line $n is a standard-rated sale, so it needs the emirate where it was supplied.";
                }
            }

            $side = $debit > 0 ? 'debit' : 'credit';
            $net = $debit + $credit;
            $vat = $tax && $tax->rate_bp > 0 ? Money::percentOf($net, $tax->rate_bp) : 0;

            $lines[] = [
                'account_id' => (int) $row['account_id'],
                'description' => $row['description'] ?? null,
                'debit' => $debit,
                'credit' => $credit,
                'tax_code_id' => $tax?->id,
                'tax_amount' => $vat,
                'emirate' => $tax?->needsEmirate() ? $emirate : null,
            ];
            $netIndex = array_key_last($lines);

            if ($vat > 0) {
                $other = $side === 'debit' ? 'credit' : 'debit';
                $vatLine = fn (int $accountId, string $onSide) => [
                    'account_id' => $accountId,
                    'description' => 'VAT '.$tax->ratePercent().' ('.$tax->code.')',
                    'debit' => $onSide === 'debit' ? $vat : 0,
                    'credit' => $onSide === 'credit' ? $vat : 0,
                    'tax_code_id' => null,
                    'tax_amount' => 0,
                    'emirate' => null,
                    '_vat_of' => $netIndex,
                ];

                if ($tax->kind === 'reverse_charge') {
                    // Self-assess: VAT payable and VAT reclaimable at the same time.
                    $lines[] = $vatLine($tax->input_account_id, $side);
                    $lines[] = $vatLine($tax->output_account_id, $other);
                } else {
                    $accountId = $tax->direction === 'sales' ? $tax->output_account_id : $tax->input_account_id;
                    $lines[] = $vatLine($accountId, $side);
                }
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $lines;
    }

    /** Create or replace a draft. Throws if it doesn't balance. */
    public function saveDraft(?JournalEntry $entry, array $header, array $rows, ?User $user): JournalEntry
    {
        if ($entry && ! $entry->isDraft()) {
            throw ValidationException::withMessages(['entry' => 'Posted entries can\'t be changed. Reverse it instead.']);
        }

        $lines = $this->buildLines($rows);
        $this->assertBalanced($lines);

        return DB::transaction(function () use ($entry, $header, $lines, $user) {
            $entry ??= new JournalEntry(['status' => 'draft', 'created_by' => $user?->id]);
            $entry->fill([
                'entry_date' => $header['entry_date'],
                'reference' => $header['reference'] ?? null,
                'memo' => $header['memo'] ?? null,
            ])->save();

            $entry->lines()->delete();
            $this->storeLines($entry, $lines);

            return $entry->load('lines');
        });
    }

    public function post(JournalEntry $entry, ?User $user): JournalEntry
    {
        return DB::transaction(function () use ($entry, $user) {
            $entry = JournalEntry::whereKey($entry->id)->lockForUpdate()->firstOrFail();
            if (! $entry->isDraft()) {
                throw ValidationException::withMessages(['entry' => 'This entry is already posted.']);
            }
            $this->assertOpen($entry->entry_date);
            $entry->load('lines');
            if ($entry->lines->count() < 2) {
                throw ValidationException::withMessages(['entry' => 'An entry needs at least two lines.']);
            }
            $this->assertBalanced($entry->lines->toArray());

            $entry->forceFill([
                'number' => NumberSeries::take('journal_entry'),
                'status' => 'posted',
                'posted_by' => $user?->id,
                'posted_at' => now(),
            ])->save();

            return $entry;
        });
    }

    /** Post straight away, for entries the app makes itself (invoices, payroll) and for opening balances. */
    public function record(array $header, array $rows, ?User $user, ?object $source = null): JournalEntry
    {
        return DB::transaction(function () use ($header, $rows, $user, $source) {
            $entry = $this->saveDraft(null, $header, $rows, $user);
            if ($source) {
                $entry->source()->associate($source)->save();
            }

            return $this->post($entry, $user);
        });
    }

    public function reverse(JournalEntry $entry, string $date, ?User $user, ?string $reason = null): JournalEntry
    {
        return DB::transaction(function () use ($entry, $date, $user, $reason) {
            $entry = JournalEntry::whereKey($entry->id)->lockForUpdate()->with('lines')->firstOrFail();
            if ($entry->status !== 'posted') {
                throw ValidationException::withMessages(['entry' => 'Only posted entries can be reversed, and only once.']);
            }
            if (Carbon::parse($date)->lt($entry->entry_date)) {
                throw ValidationException::withMessages(['reverse_date' => 'The reversal can\'t be dated before the entry it reverses.']);
            }
            $this->assertOpen($date);

            $reversal = JournalEntry::create([
                'entry_date' => $date,
                'reference' => $entry->number,
                'memo' => 'Reverses '.$entry->number.($reason ? ': '.$reason : ''),
                'status' => 'draft',
                'reversal_of_id' => $entry->id,
                'created_by' => $user?->id,
            ]);

            $map = [];
            $lines = $entry->lines->map(function ($line) use (&$map) {
                return [
                    'account_id' => $line->account_id,
                    'description' => $line->description,
                    'debit' => $line->credit,
                    'credit' => $line->debit,
                    'tax_code_id' => $line->tax_code_id,
                    'tax_amount' => $line->tax_amount,
                    'emirate' => $line->emirate,
                    '_old_id' => $line->id,
                    '_old_vat_of' => $line->tax_for_line_id,
                ];
            })->all();
            $oldIndex = array_flip(array_column($lines, '_old_id'));
            foreach ($lines as $i => $l) {
                if ($l['_old_vat_of']) {
                    $lines[$i]['_vat_of'] = $oldIndex[$l['_old_vat_of']];
                }
                unset($lines[$i]['_old_id'], $lines[$i]['_old_vat_of']);
            }
            $this->storeLines($reversal, $lines);

            $reversal->forceFill([
                'number' => NumberSeries::take('journal_entry'),
                'status' => 'posted',
                'posted_by' => $user?->id,
                'posted_at' => now(),
            ])->save();
            $entry->forceFill(['status' => 'reversed', 'reversed_by_id' => $reversal->id])->save();

            return $reversal;
        });
    }

    public function deleteDraft(JournalEntry $entry): void
    {
        if (! $entry->isDraft()) {
            throw ValidationException::withMessages(['entry' => 'Posted entries can\'t be deleted. Reverse it instead.']);
        }
        $entry->delete();
    }

    public function lockBooks(?string $date, ?User $user): void
    {
        $company = Company::current();
        $old = $company->books_locked_until?->toDateString();
        $company->update(['books_locked_until' => $date]);
        AuditLog::record('books_locked', $company, ['books_locked_until' => $old], ['books_locked_until' => $date], $date ? 'Books locked up to '.$date : 'Books lock date removed');
    }

    private function storeLines(JournalEntry $entry, array $lines): void
    {
        $ids = [];
        foreach (array_values($lines) as $i => $line) {
            $vatOf = $line['_vat_of'] ?? null;
            unset($line['_vat_of']);
            $created = $entry->lines()->create([
                ...$line,
                'line_no' => $i + 1,
                'tax_for_line_id' => $vatOf !== null ? $ids[$vatOf] : null,
            ]);
            $ids[$i] = $created->id;
        }
    }

    private function assertBalanced(array $lines): void
    {
        $debit = array_sum(array_column($lines, 'debit'));
        $credit = array_sum(array_column($lines, 'credit'));
        if ($debit === 0 || $debit !== $credit) {
            throw ValidationException::withMessages([
                'lines' => sprintf('Debits (%s) and credits (%s) must be equal, VAT lines included. The difference is %s.',
                    Money::format($debit), Money::format($credit), Money::format(abs($debit - $credit))),
            ]);
        }
    }

    private function assertOpen(Carbon|string $date): void
    {
        $company = Company::current();
        if ($company->isLocked($date)) {
            throw ValidationException::withMessages([
                'entry_date' => 'The books are locked up to '.$company->books_locked_until->format('j M Y').'. Pick a later date.',
            ]);
        }
    }
}
