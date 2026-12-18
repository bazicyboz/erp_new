<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Customer extends Model
{
    use Auditable;

    public const UAE = 'United Arab Emirates';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'payment_terms_days' => 'integer'];
    }

    public function documents(): HasMany
    {
        return $this->hasMany(SalesDocument::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CustomerPayment::class);
    }

    public function defaultTaxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class, 'default_tax_code_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isInUae(): bool
    {
        return $this->country === self::UAE;
    }

    /** VAT code for new lines: the one set on the customer, else 5% in the UAE and zero rated for exports of services. */
    public function suggestedTaxCodeId(): ?int
    {
        return $this->default_tax_code_id
            ?? TaxCode::where('code', $this->isInUae() ? 'S-SR' : 'S-ZR')->value('id');
    }

    public function printName(): string
    {
        return $this->legal_name ?: $this->name;
    }

    /** What the customer owes: issued invoices less payments and credit notes. */
    public function balance(): int
    {
        return (int) $this->documents()->openInvoices()->sum(DB::raw(SalesDocument::BALANCE_SQL));
    }
}
