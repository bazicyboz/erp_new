<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseClaim extends Model
{
    use Auditable;

    public const STATUSES = [
        'draft' => 'Not sent',
        'submitted' => 'Waiting for approval',
        'approved' => 'Approved, to pay',
        'rejected' => 'Sent back',
        'paid' => 'Paid',
    ];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'draft', 'total' => 0, 'vat_total' => 0];

    protected function casts(): array
    {
        return [
            'total' => 'integer',
            'vat_total' => 'integer',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'paid_on' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ExpenseClaimLine::class)->orderBy('line_no');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function paymentEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'payment_entry_id');
    }

    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'payment_account_id');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'rejected'], true);
    }

    public function displayNumber(): string
    {
        return $this->number ?? 'Draft claim '.$this->id;
    }

    public function statusLabel(): array
    {
        return [self::STATUSES[$this->status], ['submitted' => 'warn', 'approved' => 'ok', 'rejected' => 'red', 'paid' => 'dark'][$this->status] ?? ''];
    }
}
