<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveRequest extends Model
{
    use Auditable;

    /** Label, and whether it is paid. Annual leave comes out of the balance; unpaid leave comes off the salary. */
    public const TYPES = [
        'annual' => ['Annual leave', true],
        'sick' => ['Sick leave', true],
        'unpaid' => ['Unpaid leave', false],
        'parental' => ['Parental leave', true],
        'bereavement' => ['Bereavement leave', true],
        'other' => ['Other paid leave', true],
    ];

    public const STATUSES = [
        'pending' => 'Waiting for approval',
        'approved' => 'Approved',
        'rejected' => 'Not approved',
        'cancelled' => 'Cancelled',
    ];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'days' => 'float',
            'decided_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type][0] ?? ucfirst($this->type);
    }

    public function statusLabel(): array
    {
        return [self::STATUSES[$this->status], ['pending' => 'warn', 'approved' => 'ok', 'rejected' => 'red', 'cancelled' => ''][$this->status] ?? ''];
    }

    public function dates(): string
    {
        if ($this->start_date->eq($this->end_date)) {
            return $this->start_date->format('j M Y');
        }
        $sameYear = $this->start_date->year === $this->end_date->year;

        return $this->start_date->format($sameYear ? 'j M' : 'j M Y').' to '.$this->end_date->format('j M Y');
    }

    public static function formatDays(float $days): string
    {
        $text = rtrim(rtrim(number_format($days, 1), '0'), '.');

        return $text.' '.($days == 1 ? 'day' : 'days');
    }
}
