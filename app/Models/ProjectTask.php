<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectTask extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_billable' => 'boolean', 'is_open' => 'boolean', 'estimate_hours' => 'decimal:2'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
