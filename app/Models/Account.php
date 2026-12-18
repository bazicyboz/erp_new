<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    use Auditable;

    public const TYPES = [
        'asset' => 'Assets',
        'liability' => 'Liabilities',
        'equity' => 'Equity',
        'income' => 'Income',
        'expense' => 'Expenses',
    ];

    public const SUBTYPES = [
        'bank' => 'Bank account',
        'cash' => 'Cash',
        'receivable' => 'Customers owe us',
        'payable' => 'We owe suppliers',
        'claims_payable' => 'We owe staff for expenses',
        'salaries_payable' => 'Salaries we owe staff',
        'gratuity_provision' => 'Gratuity we owe staff',
        'employee_advances' => 'Advances to staff',
        'salary_expense' => 'Salaries (payroll)',
        'allowance_expense' => 'Allowances (payroll)',
        'gratuity_expense' => 'Gratuity (payroll)',
        'vat_input' => 'VAT we can reclaim',
        'vat_output' => 'VAT we collected',
        'vat_due' => 'VAT owed to the FTA',
        'fixed_asset' => 'Fixed asset',
        'cost_of_sales' => 'Cost of sales',
        'retained_earnings' => 'Retained earnings',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_system' => 'boolean'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Assets and expenses grow with debits; the rest grow with credits. */
    public function isDebitNormal(): bool
    {
        return in_array($this->type, ['asset', 'expense'], true);
    }

    public function label(): string
    {
        return $this->code.' · '.$this->name;
    }

    public static function bySubtype(string $subtype): ?self
    {
        return static::where('subtype', $subtype)->orderBy('code')->first();
    }
}
