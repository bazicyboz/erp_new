<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class TimesheetEntry extends Model
{
    protected $guarded = ['id'];

    /** Keep plain Y-m-d in the column, so date comparisons work the same on SQLite and MySQL. */
    public function setWorkDateAttribute($value): void
    {
        $this->attributes['work_date'] = Carbon::parse($value)->toDateString();
    }

    protected function casts(): array
    {
        return ['work_date' => 'date', 'minutes' => 'integer', 'is_billable' => 'boolean'];
    }

    public function timesheet(): BelongsTo
    {
        return $this->belongsTo(Timesheet::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(ProjectTask::class, 'project_task_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'sales_document_id');
    }

    /** Approved time only: what counts for cost, profit and billing. */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->whereHas('timesheet', fn ($t) => $t->where('status', 'approved'));
    }

    public function scopeUnbilled(Builder $query): Builder
    {
        return $query->where('is_billable', true)->whereNull('sales_document_id');
    }
}
