<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use Auditable;

    public const STATUSES = [
        'planned' => 'Planned',
        'active' => 'Active',
        'on_hold' => 'On hold',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    public const BILLING = [
        'time' => 'Time and materials',
        'fixed' => 'Fixed price',
        'internal' => 'Internal, not billed',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'hourly_rate' => 'integer',
            'contract_value' => 'integer',
            'budget_hours' => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function incomeAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'income_account_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class)->orderBy('sort')->orderBy('id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_members')->withPivot('hourly_rate')->withTimestamps()->orderBy('name');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TimesheetEntry::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(SalesDocument::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', ['planned', 'active', 'on_hold']);
    }

    /** Projects this person can book time to: open ones they are a member of, or every open one when it has no members. */
    public function scopeBookableBy(Builder $query, User $user): Builder
    {
        return $query->whereIn('status', ['planned', 'active'])->where(fn ($q) => $q
            ->whereHas('members', fn ($m) => $m->where('users.id', $user->id))
            ->orWhereDoesntHave('members'));
    }

    public function isBillable(): bool
    {
        return $this->billing_type !== 'internal';
    }

    public function statusLabel(): array
    {
        return [self::STATUSES[$this->status] ?? $this->status, match ($this->status) {
            'active' => 'ok', 'on_hold' => 'red', 'completed' => 'dark', default => '',
        }];
    }

    public function label(): string
    {
        return $this->code.' · '.$this->name;
    }

    /** Fils per hour billed for this person's time. */
    public function rateFor(int $userId): int
    {
        $member = $this->relationLoaded('members')
            ? $this->members->firstWhere('id', $userId)
            : $this->members()->where('users.id', $userId)->first();

        return (int) ($member?->pivot->hourly_rate ?? $this->hourly_rate);
    }
}
