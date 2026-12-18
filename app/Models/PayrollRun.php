<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class PayrollRun extends Model
{
    use Auditable;

    public const STATUSES = [
        'draft' => 'Being prepared',
        'approved' => 'Approved, to pay',
        'paid' => 'Paid',
    ];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'pay_date' => 'date',
            'paid_on' => 'date',
            'approved_at' => 'datetime',
            'year' => 'integer',
            'month' => 'integer',
            'gross_total' => 'integer',
            'deductions_total' => 'integer',
            'net_total' => 'integer',
            'gratuity_accrual' => 'integer',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollLine::class);
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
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

    public function periodStart(): Carbon
    {
        return Carbon::create($this->year, $this->month, 1)->startOfDay();
    }

    public function periodEnd(): Carbon
    {
        return $this->periodStart()->endOfMonth()->startOfDay();
    }

    public function periodLabel(): string
    {
        return $this->periodStart()->format('F Y');
    }

    public function displayNumber(): string
    {
        return $this->number ?? 'Payroll '.$this->periodLabel();
    }

    public function statusLabel(): array
    {
        return [self::STATUSES[$this->status], ['draft' => 'warn', 'approved' => 'ok', 'paid' => 'dark'][$this->status] ?? ''];
    }
}
