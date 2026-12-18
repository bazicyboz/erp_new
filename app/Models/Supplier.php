<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Supplier extends Model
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
        return $this->hasMany(PurchaseDocument::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    public function defaultAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'default_account_id');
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

    /**
     * VAT code for new lines: the one set on the supplier, else 5% from a UAE supplier with a TRN,
     * reverse charge from abroad, and no VAT from a UAE supplier that isn't registered.
     */
    public function suggestedTaxCodeId(): ?int
    {
        if ($this->default_tax_code_id) {
            return $this->default_tax_code_id;
        }
        $code = ! $this->isInUae() ? 'P-RC' : ($this->trn ? 'P-SR' : 'P-OOS');

        return TaxCode::where('code', $code)->value('id');
    }

    /** What we still owe: posted bills less payments. */
    public function balance(): int
    {
        return (int) $this->documents()->openBills()->sum(DB::raw(PurchaseDocument::BALANCE_SQL));
    }
}
