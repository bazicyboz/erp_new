<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class NumberSeries extends Model
{
    use Auditable;

    protected $table = 'number_series';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['include_year' => 'boolean', 'next_number' => 'integer', 'padding' => 'integer'];
    }

    public function format(int $number, ?int $year = null): string
    {
        $parts = [$this->prefix];
        if ($this->include_year) {
            $parts[] = $year ?? (int) now()->format('Y');
        }
        $parts[] = str_pad((string) $number, $this->padding, '0', STR_PAD_LEFT);

        return implode('-', $parts);
    }

    public function preview(): string
    {
        return $this->format($this->next_number);
    }

    /** Take the next number for a document type. Safe when two people save at once. */
    public static function take(string $documentType): string
    {
        return DB::transaction(function () use ($documentType) {
            $series = static::where('document_type', $documentType)->lockForUpdate()->firstOrFail();
            $number = $series->next_number;
            $series->timestamps = false;
            static::withoutEvents(fn () => $series->forceFill(['next_number' => $number + 1])->save());

            return $series->format($number);
        });
    }
}
