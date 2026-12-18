<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseDocumentLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['unit_price' => 'integer', 'net' => 'integer', 'vat' => 'integer'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(PurchaseDocument::class, 'purchase_document_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function taxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class);
    }

    public function isReverseCharge(): bool
    {
        return $this->taxCode?->kind === 'reverse_charge';
    }

    public function quantityText(): string
    {
        return rtrim(rtrim((string) $this->quantity, '0'), '.');
    }
}
