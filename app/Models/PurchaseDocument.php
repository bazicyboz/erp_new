<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class PurchaseDocument extends Model
{
    use Auditable;

    public const TYPES = [
        'order' => 'Purchase order',
        'bill' => 'Bill',
    ];

    public const ORDER_STATUSES = [
        'draft' => 'Draft',
        'pending' => 'Waiting for approval',
        'approved' => 'Approved',
        'billed' => 'Billed',
        'cancelled' => 'Cancelled',
    ];

    /** SQL for what is still owed on a bill. */
    public const BALANCE_SQL = '(total - amount_paid)';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'due_date' => 'date',
            'expected_date' => 'date',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'posted_at' => 'datetime',
            'voided_at' => 'datetime',
            'subtotal' => 'integer',
            'vat_total' => 'integer',
            'reverse_charge_vat' => 'integer',
            'total' => 'integer',
            'amount_paid' => 'integer',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseDocumentLine::class)->orderBy('line_no');
    }

    /** Bill: the order it came from. */
    public function related(): BelongsTo
    {
        return $this->belongsTo(self::class, 'related_id');
    }

    /** Order: the bill made from it, if it isn't void. */
    public function bill(): HasOne
    {
        return $this->hasOne(self::class, 'related_id')->where('type', 'bill')->where('status', '!=', 'void');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    /** Posted bills that still have something to pay. */
    public function scopeOpenBills(Builder $query): Builder
    {
        return $query->where('type', 'bill')->where('status', 'posted')->whereRaw(self::BALANCE_SQL.' > 0');
    }

    public function balance(): int
    {
        return $this->total - $this->amount_paid;
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isEditable(): bool
    {
        return $this->status === 'draft';
    }

    public function isOverdue(?Carbon $today = null): bool
    {
        return $this->type === 'bill' && $this->status === 'posted' && $this->balance() > 0
            && $this->due_date && $this->due_date->lt(($today ?? now())->startOfDay());
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type];
    }

    public function displayNumber(): string
    {
        return $this->number ?? 'Draft '.strtolower($this->typeLabel()).' '.$this->id;
    }

    /** Status as people read it, with a tag colour. */
    public function statusLabel(): array
    {
        if ($this->type === 'order') {
            if ($this->status === 'draft' && $this->review_note) {
                return ['Sent back', 'red'];
            }

            return [self::ORDER_STATUSES[$this->status], ['pending' => 'warn', 'approved' => 'ok', 'billed' => 'dark', 'cancelled' => 'dark'][$this->status] ?? ''];
        }

        return match (true) {
            $this->status === 'draft' => ['Draft', ''],
            $this->status === 'void' => ['Void', 'dark'],
            $this->balance() <= 0 => ['Paid', 'ok'],
            $this->isOverdue() => ['Overdue', 'red'],
            $this->amount_paid > 0 => ['Part paid', ''],
            default => ['To pay', ''],
        };
    }
}
