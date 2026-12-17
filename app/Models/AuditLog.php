<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    private static function describe(string $event, ?Model $subject): string
    {
        if (! $subject) {
            return Str::headline($event);
        }
        $label = $subject->getAttribute('name') ?? $subject->getAttribute('label') ?? '#'.$subject->getKey();

        return Str::headline(class_basename($subject)).' '.$label.' '.str_replace('_', ' ', $event);
    }

    public static function record(string $event, ?Model $subject = null, array $old = [], array $new = [], ?string $description = null): self
    {
        $request = app()->runningInConsole() ? null : request();

        return static::create([
            'user_id' => auth()->id(),
            'event' => $event,
            'auditable_type' => $subject ? class_basename($subject) : null,
            'auditable_id' => $subject?->getKey(),
            'description' => $description ?? static::describe($event, $subject),
            'old_values' => $old ?: null,
            'new_values' => $new ?: null,
            'ip_address' => $request?->ip(),
        ]);
    }
}
