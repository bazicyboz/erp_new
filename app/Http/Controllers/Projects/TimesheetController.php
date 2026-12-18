<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Project;
use App\Models\Timesheet;
use App\Services\Projects;
use App\Support\Hours;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class TimesheetController extends Controller
{
    public function __construct(private Projects $projects) {}

    /** The signed-in person's week. */
    public function mine(Request $request): View
    {
        $user = $request->user();
        $today = now(Company::current()->timezone)->startOfDay();
        $week = Timesheet::weekOf($request->date('week') ?? $today);
        $sheet = Timesheet::firstWhere(['user_id' => $user->id, 'week_start' => $week->toDateString()])
            ?? new Timesheet(['user_id' => $user->id, 'week_start' => $week, 'status' => 'draft']);
        $sheet->setRelation('user', $user);

        $projects = Project::bookableBy($user)
            ->orWhereIn('id', $sheet->exists ? $sheet->entries()->pluck('project_id') : [])
            ->with(['tasks' => fn ($q) => $q->where('is_open', true)])->orderBy('code')->get();

        $rows = old('rows', $this->rows($sheet));
        $blank = ['project_id' => null, 'project_task_id' => null, 'is_billable' => true, 'note' => null, 'days' => array_fill(0, 7, null)];
        $rows = array_values($rows);
        $rows[] = $blank;
        while (count($rows) < 4) {
            $rows[] = $blank;
        }

        return view('projects.timesheets.mine', [
            'sheet' => $sheet,
            'week' => $week,
            'today' => $today,
            'days' => collect(range(0, 6))->map(fn ($d) => $week->copy()->addDays($d)),
            'rows' => $rows,
            'projects' => $projects,
            'history' => Timesheet::where('user_id', $user->id)->latest('week_start')->limit(6)->get(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'week' => ['required', 'date'],
            'rows' => ['nullable', 'array'],
            'rows.*.project_id' => ['nullable', 'integer'],
            'rows.*.project_task_id' => ['nullable', 'integer'],
            'rows.*.is_billable' => ['nullable', 'boolean'],
            'rows.*.note' => ['nullable', 'string', 'max:255'],
            'rows.*.days' => ['nullable', 'array', 'max:7'],
            'rows.*.days.*' => ['nullable', 'string', 'max:6'],
            'action' => ['nullable', 'in:save,submit'],
        ]);
        $sheet = $this->projects->sheetFor($request->user(), $data['week']);
        $sheet->setRelation('user', $request->user());
        $this->projects->saveWeek($sheet, $data['rows'] ?? []);

        $message = 'Week saved.';
        if (($data['action'] ?? 'save') === 'submit') {
            $this->projects->submit($sheet);
            $message = 'Week sent for approval.';
        }

        return redirect()->route('projects.timesheet', ['week' => $sheet->week_start->toDateString()])->with('status', $message);
    }

    public function recall(Request $request, Timesheet $timesheet): RedirectResponse
    {
        abort_unless($timesheet->user_id === $request->user()->id, 403);
        $this->projects->recall($timesheet);

        return redirect()->route('projects.timesheet', ['week' => $timesheet->week_start->toDateString()])->with('status', 'Week taken back. You can change it now.');
    }

    public function approvals(Request $request): View
    {
        $user = $request->user();
        $waiting = Timesheet::with('user')->where('status', 'submitted')->orderBy('week_start')->orderBy('submitted_at')->get()
            ->filter(fn ($s) => $this->projects->canReview($s, $user));

        return view('projects.timesheets.approvals', [
            'waiting' => $waiting,
            'reviewed' => Timesheet::with(['user', 'reviewer'])->whereIn('status', ['approved', 'rejected'])
                ->where('reviewed_at', '>=', now()->subDays(30))->latest('reviewed_at')->limit(15)->get(),
        ]);
    }

    public function show(Request $request, Timesheet $timesheet): View
    {
        $user = $request->user();
        abort_unless($timesheet->user_id === $user->id || $user->can('timesheets.approve'), 403);
        $timesheet->load(['user', 'reviewer', 'entries.project', 'entries.task', 'entries.invoice']);

        return view('projects.timesheets.show', [
            'sheet' => $timesheet,
            'days' => collect(range(0, 6))->map(fn ($d) => $timesheet->week_start->copy()->addDays($d)),
            'rows' => $this->grid($timesheet->entries),
            'canReview' => $this->projects->canReview($timesheet, $user),
        ]);
    }

    public function approve(Request $request, Timesheet $timesheet): RedirectResponse
    {
        $this->projects->approve($timesheet, $request->user());

        return redirect()->route('projects.approvals')->with('status', "Approved {$timesheet->user->name}'s week of {$timesheet->week_start->format('j M')}.");
    }

    public function reject(Request $request, Timesheet $timesheet): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], ['note.required' => 'Say what needs changing.']);
        $this->projects->reject($timesheet, $request->user(), $data['note']);

        return redirect()->route('projects.approvals')->with('status', "Sent {$timesheet->user->name}'s week back with your note.");
    }

    public function unapprove(Request $request, Timesheet $timesheet): RedirectResponse
    {
        $this->projects->unapprove($timesheet, $request->user());

        return redirect()->route('projects.timesheets.show', $timesheet)->with('status', 'Approval taken back. The week waits for approval again.');
    }

    /** Editable rows for the form: one per project, task, billable flag and note. */
    private function rows(Timesheet $sheet): array
    {
        if (! $sheet->exists) {
            return [];
        }

        return $this->grid($sheet->entries()->get())->map(fn ($r) => [
            'project_id' => $r['project_id'],
            'project_task_id' => $r['project_task_id'],
            'is_billable' => $r['is_billable'],
            'note' => $r['note'],
            'days' => array_map(fn ($m) => Hours::format($m, true), $r['minutes']),
        ])->values()->all();
    }

    private function grid(Collection $entries): Collection
    {
        return $entries->groupBy(fn ($e) => implode('|', [$e->project_id, $e->project_task_id, (int) $e->is_billable, $e->note]))
            ->map(function (Collection $group) {
                $first = $group->first();
                $minutes = array_fill(0, 7, 0);
                foreach ($group as $e) {
                    $minutes[(int) Carbon::parse($e->work_date)->dayOfWeekIso - 1] += $e->minutes;
                }

                return [
                    'project_id' => $first->project_id,
                    'project_task_id' => $first->project_task_id,
                    'project' => $first->project,
                    'task' => $first->task,
                    'is_billable' => (bool) $first->is_billable,
                    'note' => $first->note,
                    'minutes' => $minutes,
                    'billed' => $group->whereNotNull('sales_document_id')->pluck('invoice')->filter()->unique('id'),
                ];
            })->values();
    }
}
