<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ExpenseClaim;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\PurchaseDocument;
use App\Models\SalesDocument;
use App\Models\Timesheet;
use App\Models\TimesheetEntry;
use App\Models\User;
use App\Support\Hours;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Weekly timesheets, their approval, and billing approved hours on a draft invoice. Only approved time counts for
 * cost, profit and billing. Hours on an invoice that is deleted as a draft or voided can be billed again.
 */
class Projects
{
    public const MAX_DAY_MINUTES = 24 * 60;

    public function __construct(private Sales $sales) {}

    /** The person's sheet for the week that holds $date, created empty when it doesn't exist yet. */
    public function sheetFor(User $user, Carbon|string $date): Timesheet
    {
        return Timesheet::firstOrCreate(
            ['user_id' => $user->id, 'week_start' => Timesheet::weekOf($date)->toDateString()],
            ['status' => 'draft'],
        );
    }

    /**
     * Replace the week's rows. Each row: project_id, project_task_id, is_billable, note and days (7 typed values,
     * Monday first).
     *
     * @param  array<int, array{project_id:int|string|null, project_task_id:int|string|null, is_billable?:bool|string, note?:?string, days:array<int, ?string>}>  $rows
     */
    public function saveWeek(Timesheet $sheet, array $rows): Timesheet
    {
        if (! $sheet->isEditable()) {
            throw ValidationException::withMessages(['sheet' => 'This week has been sent for approval, so it can\'t be changed.']);
        }
        $user = $sheet->user;
        $allowed = Project::bookableBy($user)->pluck('id')
            ->merge($sheet->entries()->pluck('project_id'))->unique()->all();

        $entries = [];
        $errors = [];
        $perDay = array_fill(0, 7, 0);
        foreach (array_values($rows) as $i => $row) {
            $n = $i + 1;
            $days = array_pad(array_slice(array_values($row['days'] ?? []), 0, 7), 7, null);
            $minutes = array_map(fn ($v) => Hours::parse($v), $days);
            if (in_array(null, $minutes, true)) {
                $errors["rows.$i.days"] = "Row $n: type hours like 7.5 or 7:30.";

                continue;
            }
            if (array_sum($minutes) === 0) {
                continue;
            }
            $projectId = (int) ($row['project_id'] ?? 0);
            if (! in_array($projectId, $allowed, true)) {
                $errors["rows.$i.project_id"] = "Row $n: pick one of your projects.";

                continue;
            }
            $project = Project::find($projectId);
            $taskId = $row['project_task_id'] ? (int) $row['project_task_id'] : null;
            $task = $taskId ? ProjectTask::where('project_id', $projectId)->find($taskId) : null;
            if ($taskId && ! $task) {
                $errors["rows.$i.project_task_id"] = "Row $n: that task belongs to another project.";

                continue;
            }
            $billable = $project->isBillable() && ($task ? $task->is_billable : true)
                && filter_var($row['is_billable'] ?? true, FILTER_VALIDATE_BOOL);
            foreach ($minutes as $d => $m) {
                if ($m === 0) {
                    continue;
                }
                $perDay[$d] += $m;
                $entries[] = [
                    'user_id' => $user->id,
                    'project_id' => $projectId,
                    'project_task_id' => $task?->id,
                    'work_date' => $sheet->week_start->copy()->addDays($d)->toDateString(),
                    'minutes' => $m,
                    'is_billable' => $billable,
                    'note' => filled($row['note'] ?? null) ? mb_substr(trim($row['note']), 0, 255) : null,
                ];
            }
        }
        foreach ($perDay as $d => $total) {
            if ($total > self::MAX_DAY_MINUTES) {
                $errors['days.'.$d] = $sheet->week_start->copy()->addDays($d)->format('l').' adds up to more than 24 hours.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($sheet, $entries) {
            $sheet->entries()->delete();
            foreach ($entries as $entry) {
                $sheet->entries()->create($entry);
            }
            $sheet->forceFill(['total_minutes' => array_sum(array_column($entries, 'minutes'))])->save();

            return $sheet->refresh();
        });
    }

    public function submit(Timesheet $sheet): Timesheet
    {
        if (! $sheet->isEditable()) {
            throw ValidationException::withMessages(['sheet' => 'This week has already been sent.']);
        }
        if ($sheet->total_minutes <= 0) {
            throw ValidationException::withMessages(['sheet' => 'Add some hours before you send the week for approval.']);
        }
        $sheet->forceFill(['status' => 'submitted', 'submitted_at' => now(), 'review_note' => null])->save();

        return $sheet;
    }

    /** Pull a sent week back to change it, before anyone approves it. */
    public function recall(Timesheet $sheet): Timesheet
    {
        if ($sheet->status !== 'submitted') {
            throw ValidationException::withMessages(['sheet' => 'Only a week that waits for approval can be taken back.']);
        }
        $sheet->forceFill(['status' => 'draft', 'submitted_at' => null])->save();

        return $sheet;
    }

    public function canReview(Timesheet $sheet, User $reviewer): bool
    {
        if (! $reviewer->can('timesheets.approve')) {
            return false;
        }

        return $sheet->user_id !== $reviewer->id || $reviewer->hasRole(config('erp.protected_role'));
    }

    public function approve(Timesheet $sheet, User $reviewer): Timesheet
    {
        $this->assertReview($sheet, $reviewer);
        $sheet->forceFill(['status' => 'approved', 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => null])->save();

        return $sheet;
    }

    public function reject(Timesheet $sheet, User $reviewer, string $note): Timesheet
    {
        $this->assertReview($sheet, $reviewer);
        $sheet->forceFill(['status' => 'rejected', 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => $note])->save();

        return $sheet;
    }

    /** Take back an approval, as long as none of the week's hours are on an invoice. */
    public function unapprove(Timesheet $sheet, User $reviewer): Timesheet
    {
        if ($sheet->status !== 'approved' || ! $this->canReview($sheet, $reviewer)) {
            throw ValidationException::withMessages(['sheet' => 'This approval can\'t be taken back.']);
        }
        if ($sheet->entries()->whereNotNull('sales_document_id')->exists()) {
            throw ValidationException::withMessages(['sheet' => 'Some of these hours are already on an invoice, so the approval stays.']);
        }
        $sheet->forceFill(['status' => 'submitted', 'reviewed_by' => null, 'reviewed_at' => null])->save();

        return $sheet;
    }

    /**
     * Approved, billable hours not on an invoice yet, grouped into invoice lines by task and rate.
     *
     * @return Collection<int, array{key:string, description:string, minutes:int, rate:int, amount:int, entry_ids:array<int,int>, from:Carbon, to:Carbon}>
     */
    public function unbilled(Project $project, ?string $upTo = null): Collection
    {
        $project->loadMissing('members');
        $entries = $project->entries()->approved()->unbilled()
            ->when($upTo, fn ($q) => $q->where('work_date', '<=', $upTo))
            ->with('task')->orderBy('work_date')->get();

        return $entries->groupBy(fn ($e) => ($e->project_task_id ?? 0).'@'.$project->rateFor($e->user_id))
            ->map(function (Collection $group, string $key) use ($project) {
                $first = $group->first();
                $rate = $project->rateFor($first->user_id);
                $minutes = (int) $group->sum('minutes');

                return [
                    'key' => $key,
                    'description' => $project->name.': '.($first->task?->name ?? 'General work'),
                    'minutes' => $minutes,
                    'rate' => $rate,
                    'amount' => Hours::value($minutes, $rate),
                    'entry_ids' => $group->pluck('id')->all(),
                    'from' => $group->min('work_date'),
                    'to' => $group->max('work_date'),
                ];
            })->values();
    }

    /** Put approved, unbilled hours up to a date on a new draft invoice for the project's customer. */
    public function billHours(Project $project, ?string $upTo, ?User $user): SalesDocument
    {
        if ($project->billing_type !== 'time' || ! $project->customer_id) {
            throw ValidationException::withMessages(['bill' => 'Only time and materials projects with a customer are billed by the hour.']);
        }
        $lines = $this->unbilled($project, $upTo);
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['bill' => 'There are no approved, unbilled hours to put on an invoice.']);
        }
        if ($lines->contains(fn ($l) => $l['rate'] <= 0)) {
            throw ValidationException::withMessages(['bill' => 'Set an hourly rate on the project, or for each person on it, before billing hours.']);
        }

        $customer = Customer::findOrFail($project->customer_id);
        $account = $project->income_account_id ?? Account::where('code', '4010')->value('id');

        return DB::transaction(function () use ($project, $lines, $customer, $account, $user) {
            $rows = $lines->map(fn ($l) => [
                'description' => $l['description'].' ('.$this->period($l['from'], $l['to']).', '.Hours::format($l['minutes']).' h)',
                'quantity' => Hours::quantity($l['minutes']),
                'unit_price' => $l['rate'],
                'account_id' => $account,
                'tax_code_id' => $customer->suggestedTaxCodeId(),
            ])->all();
            $to = $lines->max('to');
            $invoice = $this->sales->save(null, 'invoice', [
                'customer_id' => $customer->id,
                'project_id' => $project->id,
                'issue_date' => now(Company::current()->timezone)->toDateString(),
                'supply_date' => $to->toDateString(),
                'reference' => $project->code,
            ], $rows, $user);

            $ids = $lines->pluck('entry_ids')->flatten()->all();
            $updated = TimesheetEntry::whereIn('id', $ids)->whereNull('sales_document_id')->update(['sales_document_id' => $invoice->id]);
            if ($updated !== count($ids)) {
                throw ValidationException::withMessages(['bill' => 'Someone billed some of these hours a moment ago. Open the project again and check.']);
            }

            return $invoice;
        });
    }

    /** Hours, money and budget for one project. Amounts in fils. */
    public function stats(Project $project): array
    {
        $project->loadMissing('members');
        $all = $project->entries()->with('timesheet:id,status')->get(['id', 'timesheet_id', 'user_id', 'minutes', 'is_billable', 'sales_document_id']);
        $approved = $all->filter(fn ($e) => $e->timesheet?->status === 'approved');
        $costs = User::whereIn('id', $approved->pluck('user_id')->unique())->pluck('hourly_cost', 'id');

        $labour = (int) $approved->sum(fn ($e) => Hours::value($e->minutes, (int) ($costs[$e->user_id] ?? 0)));
        $unbilled = $project->billing_type === 'time'
            ? (int) $approved->filter(fn ($e) => $e->is_billable && ! $e->sales_document_id)
                ->sum(fn ($e) => Hours::value($e->minutes, $project->rateFor($e->user_id)))
            : 0;

        $invoiced = (int) SalesDocument::where('project_id', $project->id)->where('type', 'invoice')
            ->whereNotIn('status', ['draft', 'void'])->sum('subtotal');
        $credited = (int) SalesDocument::where('project_id', $project->id)->where('type', 'credit_note')->sum('subtotal');
        $revenue = $invoiced - $credited;
        $bills = (int) PurchaseDocument::where('project_id', $project->id)->where('type', 'bill')->where('status', 'posted')->sum('subtotal');
        $claims = (int) ExpenseClaim::where('project_id', $project->id)->whereIn('status', ['approved', 'paid'])->sum(DB::raw('total - vat_total'));
        $otherCosts = $bills + $claims;
        $budgetMinutes = $project->budget_hours !== null ? (int) round(((float) $project->budget_hours) * 60) : null;
        $logged = (int) $all->sum('minutes');

        return [
            'logged_minutes' => $logged,
            'approved_minutes' => (int) $approved->sum('minutes'),
            'billable_minutes' => (int) $approved->where('is_billable', true)->sum('minutes'),
            'waiting_minutes' => (int) $all->filter(fn ($e) => $e->timesheet?->status === 'submitted')->sum('minutes'),
            'budget_minutes' => $budgetMinutes,
            'budget_used' => $budgetMinutes ? (int) round($logged * 100 / $budgetMinutes) : null,
            'revenue' => $revenue,
            'labour_cost' => $labour,
            'other_costs' => $otherCosts,
            'profit' => $revenue - $labour - $otherCosts,
            'margin' => $revenue > 0 ? (int) round(($revenue - $labour - $otherCosts) * 100 / $revenue) : null,
            'unbilled' => $unbilled,
            'contract_left' => $project->billing_type === 'fixed' ? max(0, $project->contract_value - $revenue) : null,
            'costs_missing' => $approved->pluck('user_id')->unique()->contains(fn ($id) => ! ($costs[$id] ?? null)),
        ];
    }

    private function assertReview(Timesheet $sheet, User $reviewer): void
    {
        if ($sheet->status !== 'submitted') {
            throw ValidationException::withMessages(['sheet' => 'Only a week that waits for approval can be approved or sent back.']);
        }
        if (! $this->canReview($sheet, $reviewer)) {
            throw ValidationException::withMessages(['sheet' => 'Someone else needs to approve your own timesheet.']);
        }
    }

    private function period(Carbon $from, Carbon $to): string
    {
        return $from->isSameDay($to) ? $from->format('j M Y')
            : $from->format('j M').' to '.$to->format('j M Y');
    }
}
