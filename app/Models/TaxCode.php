<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxCode extends Model
{
    use Auditable;

    public const KINDS = [
        'standard' => 'Standard rated 5%',
        'zero' => 'Zero rated',
        'exempt' => 'Exempt',
        'out_of_scope' => 'Out of scope',
        'reverse_charge' => 'Reverse charge',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rate_bp' => 'integer', 'is_active' => 'boolean'];
    }

    public function outputAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'output_account_id');
    }

    public function inputAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'input_account_id');
    }

    public function ratePercent(): string
    {
        return rtrim(rtrim(number_format($this->rate_bp / 100, 2), '0'), '.').'%';
    }

    public function needsEmirate(): bool
    {
        return $this->direction === 'sales' && $this->kind === 'standard';
    }
}
