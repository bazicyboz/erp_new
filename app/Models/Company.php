<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'vat_registered' => 'boolean',
            'fiscal_year_start_month' => 'integer',
        ];
    }

    /** The single company record. Created with a placeholder name on first use. */
    public static function current(): self
    {
        return static::query()->oldest('id')->first()
            ?? static::create(['name' => config('app.name', 'Company')]);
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
