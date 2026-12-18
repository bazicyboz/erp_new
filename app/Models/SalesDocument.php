<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class SalesDocument extends Model
{
    use Auditable;

    public const TYPES = [
        'quotation' => 'Quotation',
        'invoice' => 'Invoice',
        'credit_note' => 'Credit note',
    ];

    public const QUOTE_STATUSES = [
        'draft' => 'Draft',
        'sent' => 'Sent',
        'accepted' => 'Accepted',
        'declined' => 'Declined',
        'invoiced' => 'Invoiced',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'supply_date' => 'date',
            'due_date' => 'date',
            'valid_until' => 'date',
            'issued_at' => 'datetime',
            'sent_at' => 'datetime',
            'voided_at' => 'datetime',
            'subtotal' => 'integer',
            'vat_total' => 'integer',
            'total' => 'integer',
            'amount_paid' => 'integer',
            'amount_credited' => 'integer',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SalesDocumentLine::class)->orderBy('line_no');
    }

    public function related(): BelongsTo
    {
        return $this->belongsTo(self::class, 'related_id');
    }

    /** Credit notes issued against this invoice. */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(self::class, 'related_id')->where('type', 'credit_note');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    /** Issued invoices that still have something to pay. */
    public function scopeOpenInvoices(Builder $query): Builder
    {
        return $query->where('type', 'invoice')->where('status', 'issued')->whereRaw(self::BALANCE_SQL.' > 0');
    }

    /** SQL for what is still owed on an invoice. */
    public const BALANCE_SQL = '(total - amount_paid - amount_credited)';

    public function balance(): int
    {
        return $this->total - $this->amount_paid - $this->amount_credited;
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isEditable(): bool
    {
        return $this->type === 'quotation' ? in_array($this->status, ['draft', 'sent'], true) : $this->isDraft();
    }

    public function isOverdue(?Carbon $today = null): bool
    {
        return $this->type === 'invoice' && $this->status === 'issued' && $this->balance() > 0
            && $this->due_date && $this->due_date->lt(($today ?? now())->startOfDay());
    }

    public function daysOverdue(?Carbon $today = null): int
    {
        return $this->isOverdue($today) ? (int) $this->due_date->diffInDays(($today ?? now())->startOfDay()) : 0;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type];
    }

    public function displayNumber(): string
    {
        return $this->number ?? 'Draft '.strtolower($this->typeLabel()).' '.$this->id;
    }

    /** Status as people read it, with a tag colour for the list screens. */
    public function statusLabel(): array
    {
        if ($this->type === 'quotation') {
            return [self::QUOTE_STATUSES[$this->status], ['accepted' => 'ok', 'invoiced' => 'dark', 'declined' => 'red'][$this->status] ?? ''];
        }
        if ($this->status === 'draft') {
            return ['Draft', ''];
        }
        if ($this->status === 'void') {
            return ['Void', 'dark'];
        }
        if ($this->type === 'credit_note') {
            return ['Issued', 'ok'];
        }
        if ($this->balance() <= 0) {
            return ['Paid', 'ok'];
        }
        if ($this->isOverdue()) {
            return ['Overdue', 'red'];
        }

        return [$this->amount_paid + $this->amount_credited > 0 ? 'Part paid' : 'Unpaid', ''];
    }

    public function printTitle(bool $vatRegistered): string
    {
        return match ($this->type) {
            'invoice' => $vatRegistered ? 'Tax Invoice' : 'Invoice',
            'credit_note' => $vatRegistered ? 'Tax Credit Note' : 'Credit Note',
            default => 'Quotation',
        };
    }

    /** VAT totals grouped by rate, for the foot of a printed invoice. */
    public function vatSummary(): array
    {
        return $this->lines->groupBy(fn ($l) => $l->taxCode?->code ?? '-')
            ->map(fn ($group) => [
                'label' => $group->first()->taxCode?->name ?? 'No VAT',
                'rate' => $group->first()->taxCode?->ratePercent() ?? '0%',
                'net' => (int) $group->sum('net'),
                'vat' => (int) $group->sum('vat'),
            ])->values()->all();
    }
}
