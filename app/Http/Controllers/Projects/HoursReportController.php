<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Project;
use App\Models\TimesheetEntry;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Hours by person and project for a month. */
class HoursReportController extends Controller
{
    public function __invoke(Request $request): View
    {
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month'))
            ? Carbon::createFromFormat('Y-m-d', $request->input('month').'-01')->startOfDay()
            : now(Company::current()->timezone)->startOfMonth()->startOfDay();
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();
        $approvedOnly = $request->boolean('approved');

        $entries = TimesheetEntry::query()
            ->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])
            ->whereHas('timesheet', fn ($q) => $q->whereIn('status', $approvedOnly ? ['approved'] : ['submitted', 'approved']))
            ->selectRaw('user_id, project_id, sum(minutes) as minutes, sum(case when is_billable then minutes else 0 end) as billable')
            ->groupBy('user_id', 'project_id')->get();

        $people = User::whereIn('id', $entries->pluck('user_id')->unique())->orderBy('name')->get();
        $projects = Project::whereIn('id', $entries->pluck('project_id')->unique())->orderBy('code')->get();
        $cells = [];
        foreach ($entries as $e) {
            $cells[$e->user_id][$e->project_id] = (int) $e->minutes;
        }

        return view('projects.hours', [
            'month' => $month,
            'approvedOnly' => $approvedOnly,
            'people' => $people,
            'projects' => $projects,
            'cells' => $cells,
            'billable' => $entries->groupBy('user_id')->map(fn ($g) => (int) $g->sum('billable')),
            'months' => collect(range(0, 11))->map(fn ($i) => now(Company::current()->timezone)->startOfMonth()->subMonths($i)),
        ]);
    }
}
