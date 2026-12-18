<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\PayrollRun;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Leave under the UAE Labour Law (Federal Decree-Law 33 of 2021, article 29):
 * nothing in the first 6 months, then 2 days for each month served, and from the first anniversary the yearly
 * entitlement (30 days unless the contract gives more), earned month by month.
 * Days are counted as calendar days, as the law does, unless the company counts working days (Monday to Friday,
 * skipping the holidays on the list).
 */
class Leave
{
    public function today(): Carbon
    {
        return now(Company::current()->timezone)->startOfDay();
    }

    /** How many days a leave from start to end takes, on the company's basis. */
    public function countDays(Carbon|string $start, Carbon|string $end): float
    {
        $start = Carbon::parse($start)->startOfDay();
        $end = Carbon::parse($end)->startOfDay();
        if ($end->lt($start)) {
            return 0;
        }
        if (Company::current()->leave_day_basis !== 'working') {
            return (float) ((int) $start->diffInDays($end) + 1);
        }
        $holidays = Holiday::whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->pluck('date')->map(fn ($d) => $d->toDateString())->flip();
        $days = 0;
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            if (! $d->isWeekend() && ! isset($holidays[$d->toDateString()])) {
                $days++;
            }
        }

        return (float) $days;
    }

    /** Whole months served by a date. */
    public function serviceMonths(Employee $employee, Carbon|string $date): int
    {
        $date = Carbon::parse($date)->startOfDay();
        if ($date->lt($employee->joining_date)) {
            return 0;
        }

        return (int) $employee->joining_date->diffInMonths($date->copy()->addDay());
    }

    /** Annual leave earned from joining up to a date. */
    public function earned(Employee $employee, Carbon|string $date): float
    {
        $months = $this->serviceMonths($employee, $date);
        if ($months < 6) {
            return 0;
        }
        if ($months < 12) {
            return 2.0 * $months;
        }

        return round($employee->annual_leave_days * $months / 12, 1);
    }

    /** Annual leave days approved, optionally only those starting on or after a date. */
    public function taken(Employee $employee, ?Carbon $from = null, ?int $exceptId = null): float
    {
        return (float) $employee->leaveRequests()->where('type', 'annual')->where('status', 'approved')
            ->when($from, fn ($q) => $q->where('start_date', '>=', $from->toDateString()))
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->sum('days');
    }

    /**
     * Annual leave left on a date: earned so far, less every approved annual leave (future ones too, since those
     * days are spoken for). With an opening balance, counting starts from the day it was counted.
     */
    public function balance(Employee $employee, Carbon|string|null $date = null, ?int $exceptId = null): float
    {
        $date = $date ? Carbon::parse($date) : $this->today();
        if ($employee->leave_balance_as_of) {
            $asOf = $employee->leave_balance_as_of;

            return round($employee->leave_opening_balance + $this->earned($employee, $date) - $this->earned($employee, $asOf)
                - $this->taken($employee, $asOf->copy()->addDay(), $exceptId), 1);
        }

        return round($this->earned($employee, $date) - $this->taken($employee, null, $exceptId), 1);
    }

    public function pendingDays(Employee $employee): float
    {
        return (float) $employee->leaveRequests()->where('type', 'annual')->where('status', 'pending')->sum('days');
    }

    /**
     * Ask for leave, or record it as approved when HR enters it.
     *
     * @param  array{type:string, start_date:string, end_date:string, reason?:?string}  $data
     */
    public function request(Employee $employee, array $data, User $by, bool $recordApproved = false): LeaveRequest
    {
        return DB::transaction(function () use ($employee, $data, $by, $recordApproved) {
            $employee = Employee::whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $start = Carbon::parse($data['start_date'])->startOfDay();
            $end = Carbon::parse($data['end_date'])->startOfDay();
            if ($end->lt($start)) {
                throw ValidationException::withMessages(['end_date' => 'The last day can\'t be before the first day.']);
            }
            if ($start->lt($employee->joining_date)) {
                throw ValidationException::withMessages(['start_date' => 'The leave starts before the joining date, '.$employee->joining_date->format('j M Y').'.']);
            }
            if ($employee->leaving_date && $end->gt($employee->leaving_date)) {
                throw ValidationException::withMessages(['end_date' => 'The leave runs past the last working day, '.$employee->leaving_date->format('j M Y').'.']);
            }
            $days = $this->countDays($start, $end);
            if ($days <= 0) {
                throw ValidationException::withMessages(['end_date' => 'Those dates are all weekends or holidays, so there\'s nothing to take.']);
            }
            $overlap = $employee->leaveRequests()->whereIn('status', ['pending', 'approved'])
                ->where('start_date', '<=', $end->toDateString())->where('end_date', '>=', $start->toDateString())->first();
            if ($overlap) {
                throw ValidationException::withMessages(['start_date' => 'This overlaps leave already asked for: '.$overlap->typeLabel().', '.$overlap->dates().'.']);
            }
            if ($data['type'] === 'annual' && ! $this->beforeOpening($employee, $start)) {
                $left = $this->balance($employee, $end) - $this->pendingDays($employee);
                if ($days > $left + 0.001) {
                    throw ValidationException::withMessages(['end_date' => sprintf(
                        'This takes %s, but only %s of annual leave are free by then. Ask for unpaid leave for the rest, or ask HR.',
                        LeaveRequest::formatDays($days), LeaveRequest::formatDays(max(0, $left)))]);
                }
            }
            $this->assertPayrollOpen($employee, $data['type'], $start, $end);

            return $employee->leaveRequests()->create([
                'type' => $data['type'], 'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(),
                'days' => $days, 'reason' => $data['reason'] ?? null, 'created_by' => $by->id,
            ] + ($recordApproved ? ['status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now()] : []));
        });
    }

    /** Approvers: HR for anyone, otherwise the person's manager or department head. Nobody decides their own, except the Director. */
    public function canDecide(LeaveRequest $leave, User $user): bool
    {
        if (! $user->can('leave.approve')) {
            return false;
        }
        $owner = $leave->employee->user;
        if ($owner->id === $user->id) {
            return $user->hasRole(config('erp.protected_role'));
        }

        return $user->can('hr.manage') || $user->hasRole(config('erp.protected_role'))
            || $owner->manager_id === $user->id || $owner->department?->manager_id === $user->id;
    }

    public function approve(LeaveRequest $leave, User $by): LeaveRequest
    {
        return DB::transaction(function () use ($leave, $by) {
            $leave = LeaveRequest::whereKey($leave->id)->lockForUpdate()->with('employee.user.department')->firstOrFail();
            $this->assertDecide($leave, $by);
            if ($leave->type === 'annual' && ! $this->beforeOpening($leave->employee, $leave->start_date)) {
                $left = $this->balance($leave->employee, $leave->end_date);
                if ($leave->days > $left + 0.001) {
                    throw ValidationException::withMessages(['leave' => sprintf('Only %s of annual leave are free by then, so this can\'t be approved as annual leave.', LeaveRequest::formatDays(max(0, $left)))]);
                }
            }
            $leave->forceFill(['status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => null])->save();

            return $leave;
        });
    }

    public function reject(LeaveRequest $leave, User $by, string $note): LeaveRequest
    {
        return DB::transaction(function () use ($leave, $by, $note) {
            $leave = LeaveRequest::whereKey($leave->id)->lockForUpdate()->with('employee.user.department')->firstOrFail();
            $this->assertDecide($leave, $by);
            $leave->forceFill(['status' => 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note])->save();

            return $leave;
        });
    }

    /** The person can cancel leave that hasn't started or is still waiting; HR can cancel any approved leave not yet paid for. */
    public function cancel(LeaveRequest $leave, User $by): LeaveRequest
    {
        return DB::transaction(function () use ($leave, $by) {
            $leave = LeaveRequest::whereKey($leave->id)->lockForUpdate()->with('employee.user')->firstOrFail();
            $own = $leave->employee->user_id === $by->id;
            $allowed = match ($leave->status) {
                'pending' => $own || $by->can('hr.manage'),
                'approved' => $by->can('hr.manage') || ($own && $leave->start_date->gt($this->today())),
                default => false,
            };
            if (! $allowed) {
                throw ValidationException::withMessages(['leave' => $leave->status === 'approved'
                    ? 'This leave has started. Ask HR to change it.'
                    : 'This leave can\'t be cancelled.']);
            }
            $this->assertPayrollOpen($leave->employee, $leave->type, $leave->start_date, $leave->end_date);
            $leave->forceFill(['status' => 'cancelled'])->save();

            return $leave;
        });
    }

    /** Approved leave overlapping a period, for the "who's away" list. */
    public function away(Carbon $from, Carbon $to): Collection
    {
        return LeaveRequest::with('employee.user')->where('status', 'approved')
            ->where('start_date', '<=', $to->toDateString())->where('end_date', '>=', $from->toDateString())
            ->orderBy('start_date')->get();
    }

    /** Unpaid leave changes pay, so it can't move inside a month whose payroll is already approved. */
    private function assertPayrollOpen(Employee $employee, string $type, Carbon $start, Carbon $end): void
    {
        if ($type !== 'unpaid') {
            return;
        }
        for ($m = $start->copy()->startOfMonth(); $m->lte($end); $m->addMonth()) {
            $run = PayrollRun::where('year', $m->year)->where('month', $m->month)->where('status', '!=', 'draft')->first();
            if ($run && $run->lines()->where('employee_id', $employee->id)->exists()) {
                throw ValidationException::withMessages(['start_date' => 'Payroll for '.$m->format('F Y').' is already approved, so unpaid leave in that month can\'t change. Ask Finance to reopen it first.']);
            }
        }
    }

    /** Leave from before the opening balance was counted is already in that balance, so it isn't checked or taken off again. */
    private function beforeOpening(Employee $employee, Carbon $start): bool
    {
        return $employee->leave_balance_as_of !== null && $start->lte($employee->leave_balance_as_of);
    }

    private function assertDecide(LeaveRequest $leave, User $by): void
    {
        if ($leave->status !== 'pending') {
            throw ValidationException::withMessages(['leave' => 'This request has already been decided.']);
        }
        if (! $this->canDecide($leave, $by)) {
            throw ValidationException::withMessages(['leave' => $leave->employee->user_id === $by->id
                ? 'Someone else needs to approve your own leave.'
                : 'Only HR or this person\'s manager can decide on this request.']);
        }
    }
}
