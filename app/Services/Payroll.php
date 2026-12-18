<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Company;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\NumberSeries;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Monthly payroll.
 *
 * - A month's pay is basic plus fixed allowances. People who join or leave part way are paid for the days they were
 *   employed, at a 30th of the month's pay a day, the daily wage the UAE Labour Law uses.
 * - Each calendar day of approved unpaid leave takes off a 30th of the month's pay.
 * - Someone leaving that month also gets their end-of-service gratuity and their unused annual leave, paid on basic.
 * - Approving posts one entry: salaries and allowances against "Salaries payable", advances recovered, and the change
 *   in the gratuity provision for everyone still employed. Paying moves the net pay from the bank.
 */
class Payroll
{
    public function __construct(private Ledger $ledger, private Leave $leave, private Reports $reports) {}

    /**
     * End-of-service gratuity on a date (article 51): 21 days' basic for each of the first 5 years, 30 days' basic for
     * each year after, pro rata for part years, capped at 2 years' pay. Days of unpaid leave don't count as service.
     * Nothing is due before a full year, but the provision builds up from the first day, so pass $mustQualify false for it.
     */
    public function gratuity(Employee $employee, Carbon|string $date, bool $mustQualify = true): int
    {
        $date = Carbon::parse($date)->startOfDay();
        if ($date->lt($employee->joining_date) || $employee->basic_salary <= 0) {
            return 0;
        }
        $days = (int) $employee->joining_date->diffInDays($date) + 1 - $this->unpaidDays($employee, $employee->joining_date, $date);
        $years = max(0, $days) / 365;
        if ($mustQualify && $years < 1) {
            return 0;
        }
        $daily = $employee->basic_salary / 30;
        $amount = $daily * (21 * min($years, 5) + 30 * max($years - 5, 0));

        return (int) round(min($amount, 24 * $employee->basic_salary));
    }

    /** The gratuity provision the books should show on a date, for everyone employed after that date. */
    public function gratuityLiability(Carbon|string $date): int
    {
        $date = Carbon::parse($date)->startOfDay();

        return (int) Employee::where('joining_date', '<=', $date->toDateString())
            ->where(fn ($q) => $q->whereNull('leaving_date')->orWhere('leaving_date', '>', $date->toDateString()))
            ->get()->sum(fn (Employee $e) => $this->gratuity($e, $date, false));
    }

    /** Calendar days of approved unpaid leave between two dates. */
    public function unpaidDays(Employee $employee, Carbon $from, Carbon $to): int
    {
        return (int) $employee->leaveRequests()->where('type', 'unpaid')->where('status', 'approved')
            ->where('start_date', '<=', $to->toDateString())->where('end_date', '>=', $from->toDateString())->get()
            ->sum(fn (LeaveRequest $l) => (int) self::later($l->start_date, $from)->diffInDays(self::earlier($l->end_date, $to)) + 1);
    }

    /** The days this person is paid for in the run's month: [from, to], or null when they weren't employed. */
    public function period(PayrollRun $run, Employee $employee): ?array
    {
        $from = self::later($run->periodStart(), $employee->joining_date->copy()->startOfDay());
        $to = $employee->leaving_date ? self::earlier($run->periodEnd(), $employee->leaving_date->copy()->startOfDay()) : $run->periodEnd();

        return $to->lt($from) ? null : [$from, $to];
    }

    public function create(int $year, int $month, string $payDate, User $by): PayrollRun
    {
        if (PayrollRun::where('year', $year)->where('month', $month)->exists()) {
            throw ValidationException::withMessages(['month' => 'There is already a payroll for '.Carbon::create($year, $month, 1)->format('F Y').'.']);
        }

        return DB::transaction(function () use ($year, $month, $payDate, $by) {
            $run = PayrollRun::create(['year' => $year, 'month' => $month, 'pay_date' => $payDate, 'prepared_by' => $by->id]);
            $this->refresh($run);

            return $run->fresh();
        });
    }

    /** Rebuild a draft from the staff records and approved leave, keeping amounts typed on each line. */
    public function refresh(PayrollRun $run): PayrollRun
    {
        $this->assertDraft($run);

        return DB::transaction(function () use ($run) {
            $existing = $run->lines()->get()->keyBy('employee_id');
            $keep = [];
            $employees = Employee::with('user')
                ->where('joining_date', '<=', $run->periodEnd()->toDateString())
                ->where(fn ($q) => $q->whereNull('leaving_date')->orWhere('leaving_date', '>=', $run->periodStart()->toDateString()))
                ->get();
            foreach ($employees as $employee) {
                $line = $this->buildLine($run, $employee, $existing->get($employee->id));
                if ($line) {
                    $line->save();
                    $keep[] = $line->id;
                }
            }
            $run->lines()->whereNotIn('id', $keep)->delete();
            $this->total($run);

            return $run;
        });
    }

    private function buildLine(PayrollRun $run, Employee $employee, ?PayrollLine $line): ?PayrollLine
    {
        $period = $this->period($run, $employee);
        if (! $period || $employee->monthlyPay() <= 0) {
            return null;
        }
        [$from, $to] = $period;
        $full = $from->eq($run->periodStart()) && $to->eq($run->periodEnd());
        $daysPaid = $full ? 30 : min(30, (int) $from->diffInDays($to) + 1);
        $part = fn (int $amount) => $full ? $amount : (int) round($amount * $daysPaid / 30);

        $line ??= new PayrollLine(['payroll_run_id' => $run->id, 'employee_id' => $employee->id]);
        $line->fill([
            'days_paid' => $daysPaid,
            'basic' => $part($employee->basic_salary),
            'housing' => $part($employee->housing_allowance),
            'transport' => $part($employee->transport_allowance),
            'other_allowance' => $part($employee->other_allowance),
            'payment_method' => $employee->payment_method,
            'person_code' => $employee->person_code,
            'bank_routing_code' => $employee->bank_routing_code,
            'iban' => $employee->iban ? strtoupper(str_replace(' ', '', $employee->iban)) : null,
        ]);
        $unpaid = min($daysPaid, $this->unpaidDays($employee, $from, $to));
        $line->unpaid_days = $unpaid;
        $line->unpaid_deduction = min((int) round($employee->monthlyPay() * $unpaid / 30), $line->basic + $line->allowances());

        $leaving = $employee->leaving_date && $employee->leaving_date->lte($run->periodEnd());
        if ($leaving) {
            $line->gratuity = $this->gratuity($employee, $employee->leaving_date);
            $days = max(0, $this->leave->balance($employee, $employee->leaving_date));
            $line->leave_encashment_days = $days;
            $line->leave_encashment = (int) round($employee->basic_salary * $days / 30);
        } else {
            $line->gratuity = 0;
            $line->leave_encashment_days = 0;
            $line->leave_encashment = 0;
        }
        $line->total();

        return $line;
    }

    /** Change the amounts HR types on a line: other earnings, advance recovered and other deductions. */
    public function updateLine(PayrollLine $line, array $data): PayrollLine
    {
        $run = $line->run;
        $this->assertDraft($run);
        $line->fill([
            'other_earnings' => $data['other_earnings'], 'other_earnings_note' => $data['other_earnings_note'] ?? null,
            'advance_recovery' => $data['advance_recovery'], 'other_deductions' => $data['other_deductions'],
            'deductions_note' => $data['deductions_note'] ?? null,
        ]);
        $line->total();
        if ($line->net < 0) {
            throw ValidationException::withMessages(['other_deductions' => 'Deductions can\'t be more than the pay. Net pay would be '.Money::format($line->net).'.']);
        }
        if (($line->other_earnings > 0 && blank($line->other_earnings_note)) || (($line->advance_recovery + $line->other_deductions) > 0 && blank($line->deductions_note))) {
            throw ValidationException::withMessages(['other_earnings_note' => 'Say what each extra amount is for. It shows on the payslip.']);
        }
        $line->save();
        $this->total($run);

        return $line;
    }

    public function canApprove(PayrollRun $run, User $user): bool
    {
        return $user->can('payroll.approve') && ($run->prepared_by !== $user->id || $user->hasRole(config('erp.protected_role')));
    }

    public function approve(PayrollRun $run, User $by): PayrollRun
    {
        return DB::transaction(function () use ($run, $by) {
            $run = PayrollRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
            $this->assertDraft($run);
            if (! $this->canApprove($run, $by)) {
                throw ValidationException::withMessages(['run' => 'Someone other than the person who prepared this payroll needs to approve it.']);
            }
            $lines = $run->lines()->with('employee.user')->get();
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['run' => 'There is nobody on this payroll.']);
            }
            if ($lines->contains(fn ($l) => $l->net < 0)) {
                throw ValidationException::withMessages(['run' => 'Someone\'s deductions are more than their pay. Fix that line first.']);
            }

            $date = $run->periodEnd();
            $sum = fn (string ...$fields) => (int) $lines->sum(fn ($l) => array_sum(array_map(fn ($f) => $l->{$f}, $fields)));
            $salaries = $sum('basic', 'other_earnings', 'leave_encashment');
            $allowances = $sum('housing', 'transport', 'other_allowance');
            $deducted = $sum('unpaid_deduction', 'other_deductions');
            $advances = $sum('advance_recovery');
            $gratuityPaid = $sum('gratuity');
            $net = $sum('net');

            $provision = $this->account('gratuity_provision', 'Gratuity we owe staff');
            $held = $this->reports->balanceOfSubtype('gratuity_provision', $date->toDateString());
            $accrual = $this->gratuityLiability($date) - ($held - $gratuityPaid);

            $label = 'Payroll '.$run->periodLabel();
            $rows = array_values(array_filter([
                ['account_id' => $this->account('salary_expense', 'Salaries (payroll)'), 'description' => 'Basic salaries'.($salaries > $sum('basic') ? ', extra pay and leave paid out' : ''), 'debit' => $salaries, 'credit' => 0],
                ['account_id' => $this->account('allowance_expense', 'Allowances (payroll)'), 'description' => 'Housing, transport and other allowances', 'debit' => $allowances, 'credit' => 0],
                ['account_id' => $this->account('salary_expense', 'Salaries (payroll)'), 'description' => 'Unpaid leave and other deductions', 'debit' => 0, 'credit' => $deducted],
                ['account_id' => $this->account('employee_advances', 'Advances to staff'), 'description' => 'Advances recovered from pay', 'debit' => 0, 'credit' => $advances],
                ['account_id' => $provision, 'description' => 'Gratuity paid to leavers', 'debit' => $gratuityPaid, 'credit' => 0],
                ['account_id' => $this->account('salaries_payable', 'Salaries we owe staff'), 'description' => 'Net pay for '.$run->periodLabel(), 'debit' => 0, 'credit' => $net],
                ['account_id' => $this->account('gratuity_expense', 'Gratuity (payroll)'), 'description' => 'Gratuity provision for the month', 'debit' => max($accrual, 0), 'credit' => max(-$accrual, 0)],
                ['account_id' => $provision, 'description' => 'Gratuity provision for the month', 'debit' => max(-$accrual, 0), 'credit' => max($accrual, 0)],
            ], fn ($r) => $r['debit'] > 0 || $r['credit'] > 0));

            $run->number ??= NumberSeries::take('payroll_run');
            $entry = $this->ledger->record(['entry_date' => $date->toDateString(), 'reference' => $run->number, 'memo' => $label], $rows, $by, $run);
            $run->forceFill([
                'status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now(),
                'journal_entry_id' => $entry->id, 'gratuity_accrual' => $accrual,
            ])->save();

            return $run;
        });
    }

    /** Take an approved payroll back to draft, reversing its entry, so lines can change. Not once it's paid. */
    public function reopen(PayrollRun $run, User $by): PayrollRun
    {
        return DB::transaction(function () use ($run, $by) {
            $run = PayrollRun::whereKey($run->id)->lockForUpdate()->with('journalEntry')->firstOrFail();
            if ($run->status !== 'approved') {
                throw ValidationException::withMessages(['run' => $run->status === 'paid' ? 'This payroll is paid, so it can\'t be reopened. Put any correction in next month\'s payroll.' : 'Only an approved payroll can be reopened.']);
            }
            if ($run->journalEntry) {
                $this->ledger->reverse($run->journalEntry, $run->journalEntry->entry_date->toDateString(), $by, 'payroll reopened');
            }
            $run->forceFill(['status' => 'draft', 'approved_by' => null, 'approved_at' => null, 'journal_entry_id' => null, 'gratuity_accrual' => 0])->save();

            return $run;
        });
    }

    public function pay(PayrollRun $run, array $data, User $by): PayrollRun
    {
        return DB::transaction(function () use ($run, $data, $by) {
            $run = PayrollRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
            if ($run->status !== 'approved') {
                throw ValidationException::withMessages(['run' => 'Only an approved payroll can be paid.']);
            }
            $bank = Account::whereKey($data['account_id'])->whereIn('subtype', ['bank', 'cash'])->where('is_active', true)->first();
            if (! $bank) {
                throw ValidationException::withMessages(['account_id' => 'Pick the bank account the salaries were paid from.']);
            }
            $entry = $this->ledger->record([
                'entry_date' => $data['payment_date'], 'reference' => $data['reference'] ?? $run->number,
                'memo' => 'Salaries paid for '.$run->periodLabel(),
            ], [
                ['account_id' => $this->account('salaries_payable', 'Salaries we owe staff'), 'description' => 'Net pay for '.$run->periodLabel(), 'debit' => $run->net_total, 'credit' => 0],
                ['account_id' => $bank->id, 'description' => 'Salaries '.$run->periodLabel(), 'debit' => 0, 'credit' => $run->net_total],
            ], $by, $run);
            $run->forceFill(['status' => 'paid', 'paid_on' => $data['payment_date'], 'payment_account_id' => $bank->id, 'payment_entry_id' => $entry->id])->save();

            return $run;
        });
    }

    public function delete(PayrollRun $run): void
    {
        $this->assertDraft($run);
        if ($run->number) {
            throw ValidationException::withMessages(['run' => 'This payroll was approved once and has a number, so keep it. Change it instead.']);
        }
        $run->delete();
    }

    /**
     * What stops the WPS salary file from being made.
     *
     * @return array<int, string>
     */
    public function sifProblems(PayrollRun $run): array
    {
        $company = Company::current();
        $problems = [];
        if ($run->status === 'draft') {
            $problems[] = 'Approve the payroll first.';
        }
        if (! preg_match('/^\d{13}$/', (string) $company->mohre_employer_id)) {
            $problems[] = 'Add the 13-digit MOHRE employer ID in Company settings.';
        }
        if (! preg_match('/^\d{9}$/', (string) $company->wps_bank_routing_code)) {
            $problems[] = 'Add the 9-digit WPS bank routing code in Company settings.';
        }
        foreach ($run->lines()->with('employee.user')->where('payment_method', 'wps')->get() as $line) {
            $snapshot = new Employee(['payment_method' => 'wps', 'person_code' => $line->person_code, 'bank_routing_code' => $line->bank_routing_code, 'iban' => $line->iban]);
            if ($missing = $snapshot->wpsProblems()) {
                $problems[] = $line->employee->displayName().' needs '.implode(', ', $missing).'. Fix the staff record, then refresh the payroll.';
            }
        }

        return $problems;
    }

    /**
     * The Salary Information File for the Wage Protection System: one EDR line per person paid through WPS and an
     * SCR line with the totals, as in the Central Bank's file layout. Check the first file with your bank or exchange.
     *
     * @return array{name:string, content:string, count:int, total:int}
     */
    public function sif(PayrollRun $run, ?Carbon $at = null): array
    {
        if ($problems = $this->sifProblems($run)) {
            throw ValidationException::withMessages(['sif' => $problems]);
        }
        $company = Company::current();
        $at ??= now($company->timezone);
        $amount = fn (int $fils) => number_format($fils / 100, 2, '.', '');
        $rows = [];
        $total = 0;
        foreach ($run->lines()->with('employee')->where('payment_method', 'wps')->where('net', '>', 0)->orderBy('id')->get() as $line) {
            [$from, $to] = $this->period($run, $line->employee) ?? [$run->periodStart(), $run->periodEnd()];
            $rows[] = implode(',', [
                'EDR', $line->person_code, $line->bank_routing_code, $line->iban,
                $from->toDateString(), $to->toDateString(), (int) $from->diffInDays($to) + 1,
                $amount($line->wpsFixed()), $amount($line->wpsVariable()), $line->unpaid_days,
            ]);
            $total += $line->net;
        }
        $rows[] = implode(',', [
            'SCR', $company->mohre_employer_id, $company->wps_bank_routing_code,
            $at->toDateString(), $at->format('Hi'), $run->periodStart()->format('mY'),
            count($rows), $amount($total), 'AED', $run->number,
        ]);

        return [
            'name' => $company->mohre_employer_id.$at->format('ymdHis').'.SIF',
            'content' => implode("\r\n", $rows)."\r\n",
            'count' => count($rows) - 1,
            'total' => $total,
        ];
    }

    private static function later(Carbon $a, Carbon $b): Carbon
    {
        return $a->gt($b) ? $a : $b;
    }

    private static function earlier(Carbon $a, Carbon $b): Carbon
    {
        return $a->lt($b) ? $a : $b;
    }

    private function total(PayrollRun $run): void
    {
        $lines = $run->lines()->get();
        $run->forceFill([
            'gross_total' => (int) $lines->sum('gross'),
            'deductions_total' => (int) $lines->sum('deductions'),
            'net_total' => (int) $lines->sum('net'),
        ])->save();
    }

    private function assertDraft(PayrollRun $run): void
    {
        if ($run->status !== 'draft') {
            throw ValidationException::withMessages(['run' => 'This payroll is approved. Reopen it to make changes.']);
        }
    }

    private function account(string $subtype, string $label): int
    {
        return Account::bySubtype($subtype)?->id
            ?? throw ValidationException::withMessages(['run' => "The chart of accounts has no account with the type \"$label\". Add one, then approve again."]);
    }
}
