<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class JournalEntry extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['entry_date' => 'date', 'posted_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('line_no');
    }

    /** The invoice, bill, payroll run or VAT return that made this entry, if the app made it. */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_by_id');
    }

    /** Entries that count in the books: posted, and posted-then-reversed (their reversal cancels them out). */
    public function scopeInBooks(Builder $query): Builder
    {
        return $query->whereIn('status', ['posted', 'reversed']);
    }

    /** Entries posted by an invoice, credit note or customer payment are undone from Sales, not here. */
    public function isFromSales(): bool
    {
        return in_array($this->source_type, [SalesDocument::class, CustomerPayment::class], true);
    }

    /** Where the app-made entry came from, for a link on the entry's screen. */
    public function sourceLink(): ?array
    {
        $source = $this->source;

        return match (true) {
            $source instanceof SalesDocument => [$source->typeLabel().' '.$source->displayNumber(), route(match ($source->type) {
                'invoice' => 'sales.invoices.show', 'credit_note' => 'sales.credit-notes.show', default => 'sales.quotations.show',
            }, $source)],
            $source instanceof CustomerPayment => ['Customer payment '.$source->number, route('sales.payments.show', $source)],
            $source instanceof VatReturn => ['VAT return', route('accounting.vat.index')],
            default => null,
        };
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function displayNumber(): string
    {
        return $this->number ?? 'Draft '.$this->id;
    }

    public function totalDebit(): int
    {
        return (int) $this->lines->sum('debit');
    }

    public function totalCredit(): int
    {
        return (int) $this->lines->sum('credit');
    }
}
