<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class ExpenseClaimLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expense_date' => 'date', 'amount' => 'integer', 'net' => 'integer', 'vat' => 'integer'];
    }

    /** Store the date plainly, so lookups by date work the same on SQLite and MySQL. */
    public function setExpenseDateAttribute($value): void
    {
        $this->attributes['expense_date'] = $value === null ? null : Carbon::parse($value)->toDateString();
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(ExpenseClaim::class, 'expense_claim_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function taxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class);
    }
}
