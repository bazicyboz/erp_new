<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Timesheet extends Model
{
    use Auditable;

    public const STATUSES = [
        'draft' => 'Not sent',
        'submitted' => 'Waiting for approval',
        'approved' => 'Approved',
        'rejected' => 'Sent back',
    ];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'draft', 'total_minutes' => 0];

    /** Keep plain Y-m-d in the column, so date comparisons work the same on SQLite and MySQL. */
    public function setWeekStartAttribute($value): void
    {
        $this->attributes['week_start'] = Carbon::parse($value)->toDateString();
    }

    protected function casts(): array
    {
        return [
            'week_start' => 'date',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'total_minutes' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TimesheetEntry::class)->orderBy('work_date');
    }

    /** Monday of the week that holds this date. */
    public static function weekOf(Carbon|string $date): Carbon
    {
        return Carbon::parse($date)->startOfDay()->startOfWeek(Carbon::MONDAY);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'rejected'], true);
    }

    public function weekLabel(): string
    {
        $end = $this->week_start->copy()->addDays(6);

        return $this->week_start->format('j M').' to '.$end->format('j M Y');
    }

    public function statusLabel(): array
    {
        return [self::STATUSES[$this->status] ?? $this->status, match ($this->status) {
            'approved' => 'ok', 'rejected' => 'red', 'submitted' => 'dark', default => '',
        }];
    }
}
