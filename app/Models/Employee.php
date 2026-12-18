<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Employee extends Model
{
    use Auditable;

    public const PAYMENT_METHODS = [
        'wps' => 'Bank transfer through WPS',
        'bank' => 'Bank transfer, outside WPS',
        'cash' => 'Cash or cheque',
    ];

    public const LEAVING_REASONS = [
        'resigned' => 'Resigned',
        'terminated' => 'Employer ended the contract',
        'contract_end' => 'Contract ended',
        'other' => 'Other',
    ];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'active', 'payment_method' => 'wps', 'annual_leave_days' => 30];

    protected function casts(): array
    {
        return [
            'joining_date' => 'date',
            'probation_end_date' => 'date',
            'contract_end_date' => 'date',
            'visa_expiry' => 'date',
            'emirates_id_expiry' => 'date',
            'passport_expiry' => 'date',
            'leave_balance_as_of' => 'date',
            'leaving_date' => 'date',
            'leave_opening_balance' => 'float',
            'basic_salary' => 'integer',
            'housing_allowance' => 'integer',
            'transport_allowance' => 'integer',
            'other_allowance' => 'integer',
            'annual_leave_days' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function payrollLines(): HasMany
    {
        return $this->hasMany(PayrollLine::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function displayName(): string
    {
        return $this->user?->name ?? 'Employee '.$this->id;
    }

    /** Basic plus every fixed allowance, a month. */
    public function monthlyPay(): int
    {
        return $this->basic_salary + $this->housing_allowance + $this->transport_allowance + $this->other_allowance;
    }

    /** Still on the payroll on this date: joined by then and not left before it. */
    public function isEmployedOn(Carbon|string $date): bool
    {
        $date = Carbon::parse($date)->startOfDay();

        return $this->joining_date->lte($date) && (! $this->leaving_date || $this->leaving_date->gte($date));
    }

    /** What's missing for this person to go in the WPS salary file. */
    public function wpsProblems(): array
    {
        if ($this->payment_method !== 'wps') {
            return [];
        }
        $problems = [];
        if (! preg_match('/^\d{14}$/', (string) $this->person_code)) {
            $problems[] = 'MOHRE personal number (14 digits)';
        }
        if (! preg_match('/^\d{9}$/', (string) $this->bank_routing_code)) {
            $problems[] = 'bank routing code (9 digits)';
        }
        if (! self::validIban((string) $this->iban)) {
            $problems[] = 'a valid UAE IBAN';
        }

        return $problems;
    }

    /** UAE IBANs: AE, 2 check digits, 3-digit bank code, 16-digit account. Checked with the standard mod-97 test. */
    public static function validIban(string $iban): bool
    {
        $iban = strtoupper(str_replace(' ', '', $iban));
        if (! preg_match('/^AE\d{21}$/', $iban)) {
            return false;
        }
        $digits = '';
        foreach (str_split(substr($iban, 4).substr($iban, 0, 4)) as $ch) {
            $digits .= ctype_alpha($ch) ? (string) (ord($ch) - 55) : $ch;
        }
        $remainder = 0;
        foreach (str_split($digits, 7) as $chunk) {
            $remainder = (int) ($remainder.$chunk) % 97;
        }

        return $remainder === 1;
    }

    /** Documents that run out within the given number of days, soonest first. */
    public function expiringDocuments(Carbon $today, int $withinDays = 60): array
    {
        $out = [];
        foreach (['visa_expiry' => 'Visa', 'emirates_id_expiry' => 'Emirates ID', 'passport_expiry' => 'Passport', 'contract_end_date' => 'Contract'] as $field => $label) {
            $date = $this->{$field};
            if ($date && $date->lte($today->copy()->addDays($withinDays))) {
                $out[] = ['label' => $label, 'date' => $date, 'past' => $date->lt($today)];
            }
        }

        return collect($out)->sortBy('date')->values()->all();
    }

    public function statusLabel(): array
    {
        return $this->status === 'left' ? ['Left', 'dark'] : ['Active', 'ok'];
    }
}
