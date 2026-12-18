<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        $ints = ['days_paid', 'basic', 'housing', 'transport', 'other_allowance', 'other_earnings', 'gratuity', 'leave_encashment',
            'unpaid_days', 'unpaid_deduction', 'advance_recovery', 'other_deductions', 'gross', 'deductions', 'net'];

        return array_fill_keys($ints, 'integer') + ['leave_encashment_days' => 'float'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function allowances(): int
    {
        return $this->housing + $this->transport + $this->other_allowance;
    }

    /** Fixed pay as the WPS file needs it: what's paid less the variable part, never below zero. */
    public function wpsVariable(): int
    {
        return min($this->net, $this->other_earnings + $this->gratuity + $this->leave_encashment);
    }

    public function wpsFixed(): int
    {
        return $this->net - $this->wpsVariable();
    }

    /** Recalculate the totals from the parts. */
    public function total(): void
    {
        $this->gross = $this->basic + $this->allowances() + $this->other_earnings + $this->gratuity + $this->leave_encashment;
        $this->deductions = $this->unpaid_deduction + $this->advance_recovery + $this->other_deductions;
        $this->net = $this->gross - $this->deductions;
    }
}
