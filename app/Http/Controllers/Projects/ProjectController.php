<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Customer;
use App\Models\NumberSeries;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\Projects;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function __construct(private Projects $projects) {}

    public function index(Request $request): View
    {
        $status = $request->input('status', 'open');
        $list = Project::with(['customer', 'manager'])
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status !== 'open' && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($request->input('q'), fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$term}%"))))
            ->orderBy('code')->get();

        $rows = $list->map(fn (Project $p) => ['project' => $p, 'stats' => $this->projects->stats($p)]);

        return view('projects.index', [
            'rows' => $rows,
            'status' => $status,
            'totals' => [
                'unbilled' => $rows->sum('stats.unbilled'),
                'revenue' => $rows->sum('stats.revenue'),
                'labour' => $rows->sum('stats.labour_cost'),
                'waiting' => $rows->sum('stats.waiting_minutes'),
            ],
        ]);
    }

    public function show(Project $project): View
    {
        $project->load(['customer', 'manager', 'members', 'tasks', 'incomeAccount']);
        $stats = $this->projects->stats($project);

        $taskMinutes = $project->entries()->selectRaw('project_task_id, sum(minutes) as m')->groupBy('project_task_id')->pluck('m', 'project_task_id');
        $people = $project->entries()->selectRaw('user_id, sum(minutes) as m')->groupBy('user_id')->pluck('m', 'user_id');

        return view('projects.show', [
            'project' => $project,
            'stats' => $stats,
            'taskMinutes' => $taskMinutes,
            'people' => User::whereIn('id', $people->keys())->orderBy('name')->get()->map(fn ($u) => [
                'user' => $u, 'minutes' => (int) $people[$u->id], 'rate' => $project->rateFor($u->id),
            ]),
            'recent' => $project->entries()->with(['user', 'task', 'timesheet'])->latest('work_date')->latest('id')->limit(12)->get(),
            'invoices' => SalesDocument::where('project_id', $project->id)->whereIn('type', ['invoice', 'credit_note'])
                ->orderByDesc('issue_date')->orderByDesc('id')->get(),
            'unbilled' => $project->billing_type === 'time' ? $this->projects->unbilled($project) : collect(),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form(new Project([
            'status' => 'active', 'billing_type' => 'time', 'customer_id' => $request->integer('customer') ?: null,
            'manager_id' => $request->user()->id,
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $members] = $this->validated($request);
        $project = DB::transaction(function () use ($data, $members, $request) {
            $project = Project::create($data + ['code' => NumberSeries::take('project'), 'created_by' => $request->user()->id]);
            $project->members()->sync($members);
            foreach (['Design', 'Development', 'Testing', 'Project management'] as $i => $name) {
                $project->tasks()->create(['name' => $name, 'sort' => $i, 'is_billable' => $project->isBillable()]);
            }

            return $project;
        });

        return redirect()->route('projects.show', $project)->with('status', "{$project->code} created with four starter tasks.");
    }

    public function edit(Project $project): View
    {
        return $this->form($project->load('members'));
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        [$data, $members] = $this->validated($request, $project);
        DB::transaction(function () use ($project, $data, $members) {
            $project->update($data);
            $project->members()->sync($members);
        });

        return redirect()->route('projects.show', $project)->with('status', 'Project saved.');
    }

    public function storeTask(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'estimate_hours' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'is_billable' => ['nullable', 'boolean'],
        ]);
        $project->tasks()->create([
            'name' => $data['name'],
            'estimate_hours' => $data['estimate_hours'] ?? null,
            'is_billable' => $project->isBillable() && $request->boolean('is_billable'),
            'sort' => (int) $project->tasks()->max('sort') + 1,
        ]);

        return back()->with('status', 'Task added.');
    }

    public function toggleTask(Project $project, ProjectTask $task): RedirectResponse
    {
        abort_unless($task->project_id === $project->id, 404);
        $task->update(['is_open' => ! $task->is_open]);

        return back()->with('status', $task->is_open ? "{$task->name} is open again." : "{$task->name} is closed. Nobody can book new time to it.");
    }

    private function form(Project $project): View
    {
        $memberRates = $project->exists ? $project->members->mapWithKeys(fn ($u) => [$u->id => $u->pivot->hourly_rate])->all() : [];

        return view('projects.form', [
            'project' => $project,
            'customers' => Customer::where(fn ($q) => $q->active()->orWhere('id', $project->customer_id))->orderBy('name')->get(),
            'users' => User::where(fn ($q) => $q->active()->orWhereIn('id', array_keys($memberRates)))->orderBy('name')->get(),
            'memberRates' => $memberRates,
            'incomeAccounts' => Account::active()->where('type', 'income')->orderBy('code')->get(),
        ]);
    }

    /** @return array{0: array, 1: array<int, array{hourly_rate:?int}>} */
    private function validated(Request $request, ?Project $project = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'customer_id' => [Rule::requiredIf($request->input('billing_type') !== 'internal'), 'nullable', Rule::exists('customers', 'id')],
            'manager_id' => ['nullable', Rule::exists('users', 'id')],
            'status' => ['required', Rule::in(array_keys(Project::STATUSES))],
            'billing_type' => ['required', Rule::in(array_keys(Project::BILLING))],
            'hourly_rate' => ['nullable', 'string', 'max:20'],
            'contract_value' => ['nullable', 'string', 'max:20'],
            'budget_hours' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'income_account_id' => ['nullable', Rule::exists('accounts', 'id')->where('type', 'income')],
            'description' => ['nullable', 'string', 'max:2000'],
            'members' => ['nullable', 'array'],
            'members.*.on' => ['nullable', 'boolean'],
            'members.*.rate' => ['nullable', 'string', 'max:20'],
        ], [
            'customer_id.required' => 'Pick the customer this project is for, or make it internal.',
        ], ['customer_id' => 'customer', 'manager_id' => 'project lead']);

        $errors = [];
        foreach (['hourly_rate', 'contract_value'] as $field) {
            if (filled($data[$field] ?? null) && ! Money::isValid($data[$field])) {
                $errors[$field] = 'Type an amount like 350 or 350.00.';
            }
        }
        $members = [];
        foreach ($request->input('members', []) as $userId => $row) {
            if (! filter_var($row['on'] ?? false, FILTER_VALIDATE_BOOL)) {
                continue;
            }
            $rate = $row['rate'] ?? null;
            if (filled($rate) && ! Money::isValid($rate)) {
                $errors["members.$userId.rate"] = 'Type a rate like 300 or 300.00.';

                continue;
            }
            $members[(int) $userId] = ['hourly_rate' => filled($rate) ? Money::parse($rate) : null];
        }
        if ($members && User::whereIn('id', array_keys($members))->count() !== count($members)) {
            $errors['members'] = 'Pick people from the list.';
        }
        if ($data['billing_type'] === 'fixed' && ! filled($data['contract_value'] ?? null)) {
            $errors['contract_value'] = 'Type the fixed price agreed with the customer.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $internal = $data['billing_type'] === 'internal';
        $fields = [
            'name' => $data['name'],
            'customer_id' => $data['customer_id'] ?? null,
            'manager_id' => $data['manager_id'] ?? null,
            'status' => $data['status'],
            'billing_type' => $data['billing_type'],
            'hourly_rate' => ! $internal && filled($data['hourly_rate'] ?? null) ? Money::parse($data['hourly_rate']) : 0,
            'contract_value' => $data['billing_type'] === 'fixed' ? Money::parse($data['contract_value']) : 0,
            'budget_hours' => $data['budget_hours'] ?? null,
            'start_date' => $data['start_date'] ?? null,
            'end_date' => $data['end_date'] ?? null,
            'income_account_id' => $internal ? null : ($data['income_account_id'] ?? null),
            'description' => $data['description'] ?? null,
        ];

        return [$fields, $members];
    }
}
