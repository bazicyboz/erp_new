<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Company extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'vat_registered' => 'boolean',
            'fiscal_year_start_month' => 'integer',
            'books_locked_until' => 'date',
            'purchase_approval_limit' => 'integer',
            'leave_day_basis' => 'string',
        ];
    }

    /** The single company record. Created with a placeholder name on first use. */
    public static function current(): self
    {
        return static::query()->oldest('id')->first()
            ?? static::create(['name' => config('app.name', 'Company')]);
    }

    /** Start of the financial year that contains the given date. */
    public function fiscalYearStart(\DateTimeInterface|string|null $date = null): Carbon
    {
        $date = Carbon::parse($date ?? now($this->timezone))->startOfDay();
        $start = $date->copy()->setDate($date->year, $this->fiscal_year_start_month, 1);

        return $start->greaterThan($date) ? $start->subYear() : $start;
    }

    public function isLocked(\DateTimeInterface|string $date): bool
    {
        return $this->books_locked_until !== null
            && Carbon::parse($date)->startOfDay()->lessThanOrEqualTo($this->books_locked_until);
    }

    /** Setup items still missing, used on the dashboard checklist. */
    public function missingSetup(): array
    {
        $missing = [];
        if (blank($this->legal_name)) {
            $missing[] = 'Legal name as on the trade licence';
        }
        if ($this->vat_registered && blank($this->trn)) {
            $missing[] = 'VAT TRN (15 digits)';
        }
        if (blank($this->emirate)) {
            $missing[] = 'Emirate';
        }
        if (blank($this->mohre_employer_id)) {
            $missing[] = 'MOHRE employer ID for WPS';
        }
        if (blank($this->wps_bank_routing_code)) {
            $missing[] = 'WPS bank routing code';
        }

        return $missing;
    }
}
