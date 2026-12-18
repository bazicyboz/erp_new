@php($H = fn (int $m) => \App\Support\Hours::format($m) ?: '0')
<x-app-layout :title="$project->name">
    @php([$label, $tone] = $project->statusLabel())
    <div class="top">
        <div>
            <h1>{{ $project->name }} <span class="tag {{ $tone }}">{{ $label }}</span></h1>
            <div class="note">{{ $project->code }} · {{ $project->customer?->name ?? 'Internal project' }} · {{ \App\Models\Project::BILLING[$project->billing_type] }}
                @if ($project->billing_type === 'time') at <x-aed :fils="$project->hourly_rate" /> an hour @elseif ($project->billing_type === 'fixed') for <x-aed :fils="$project->contract_value" /> @endif
                @if ($project->manager) · led by {{ $project->manager->name }}@endif</div>
        </div>
        <div class="row">
            @can('projects.manage')<a class="btn ghost" href="{{ route('projects.edit', $project) }}">Edit project</a>@endcan
            @if ($project->billing_type === 'time' && $stats['unbilled'] > 0)
                @canany(['projects.manage'])@can('invoices.create')<a class="btn" href="{{ route('projects.bill', $project) }}">Bill approved hours</a>@endcan @endcanany
            @endif
        </div>
    </div>
    <x-projects-tabs />

    @if ($stats['costs_missing'])
        <div class="warn">Some people who logged time here have no hourly cost set, so labour cost and profit read too good. Their cost is set on their user page under Admin, Users.</div>
    @endif

    <div class="grid g4" style="margin-bottom:14px">
        <div class="box kpi"><div class="l">Hours logged</div><div class="big">{{ $H($stats['logged_minutes']) }}</div>
            @if ($stats['budget_minutes'])
                <div class="prog" style="margin:6px 0"><i style="width:{{ min(100, $stats['budget_used']) }}%;{{ $stats['budget_used'] > 100 ? 'background:var(--red)' : '' }}"></i></div>
                <div class="d {{ $stats['budget_used'] > 100 ? 'dn' : '' }}">{{ $stats['budget_used'] }}% of {{ $H($stats['budget_minutes']) }} budgeted</div>
            @else<div class="d">{{ $H($stats['approved_minutes']) }} approved, {{ $H($stats['waiting_minutes']) }} waiting</div>@endif
        </div>
        <div class="box kpi"><div class="l">Invoiced</div><div class="big"><x-aed :fils="$stats['revenue']" /></div>
            <div class="d">@if ($stats['contract_left'] !== null)<x-aed :fils="$stats['contract_left']" /> of the fixed price left to invoice @else Before VAT, less credit notes @endif</div></div>
        <div class="box kpi"><div class="l">Costs</div><div class="big"><x-aed :fils="$stats['labour_cost'] + $stats['other_costs']" /></div>
            <div class="d">Labour <x-aed :fils="$stats['labour_cost']" /> for {{ $H($stats['approved_minutes']) }} h @if ($stats['other_costs'])· bills and expenses <x-aed :fils="$stats['other_costs']" />@endif</div></div>
        @if ($project->isBillable())
            <div class="box kpi"><div class="l">Profit so far</div><div class="big {{ $stats['profit'] < 0 ? 'dn' : '' }}"><x-aed :fils="$stats['profit']" /></div>
                <div class="d">@if ($stats['margin'] !== null){{ $stats['margin'] }}% margin · @endif<x-aed :fils="$stats['unbilled']" /> ready to bill</div></div>
        @else
            <div class="box kpi"><div class="l">Billable</div><div class="big">No</div><div class="d">Internal work, counted as cost only</div></div>
        @endif
    </div>

    <div class="grid g2" style="margin-bottom:14px">
        <section class="box scroll">
            <h2>Tasks</h2>
            <table>
                <thead><tr><th>Task</th><th class="n">Estimate</th><th class="n">Logged</th><th></th></tr></thead>
                <tbody>
                @forelse ($project->tasks as $task)
                    <tr class="{{ $task->is_open ? '' : 'muted-row' }}">
                        <td>{{ $task->name }} @unless ($task->is_billable)<span class="tag">Not billed</span>@endunless @unless ($task->is_open)<span class="tag">Closed</span>@endunless</td>
                        <td class="n">{{ $task->estimate_hours !== null ? \App\Support\Hours::format((int) round($task->estimate_hours * 60)) : '' }}</td>
                        <td class="n">{{ \App\Support\Hours::format((int) ($taskMinutes[$task->id] ?? 0), true) }}</td>
                        <td class="n">@can('projects.manage')
                            <form method="POST" action="{{ route('projects.tasks.toggle', [$project, $task]) }}">@csrf<button class="btn ghost sm">{{ $task->is_open ? 'Close' : 'Reopen' }}</button></form>
                        @endcan</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="note">No tasks yet.</td></tr>
                @endforelse
                @if (isset($taskMinutes['']) && $taskMinutes[''])
                    <tr><td class="note">No task picked</td><td></td><td class="n">{{ \App\Support\Hours::format((int) $taskMinutes['']) }}</td><td></td></tr>
                @endif
                </tbody>
            </table>
            @can('projects.manage')
                <form method="POST" action="{{ route('projects.tasks.store', $project) }}" class="inline-add">
                    @csrf
                    <label class="field"><span>New task</span><input name="name" required maxlength="120" value="{{ old('name') }}">@error('name')<span class="error">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Estimate (h)</span><input name="estimate_hours" inputmode="decimal" value="{{ old('estimate_hours') }}"></label>
                    @if ($project->isBillable())<label class="check"><input type="checkbox" name="is_billable" value="1" checked> Billable</label>@endif
                    <button class="btn ghost" type="submit">Add task</button>
                </form>
            @endcan
        </section>

        <section class="box scroll">
            <h2>People</h2>
            <table>
                <thead><tr><th>Name</th><th class="n">Hours</th>@if ($project->billing_type === 'time')<th class="n">Bill rate</th>@endif</tr></thead>
                <tbody>
                @forelse ($people as $row)
                    <tr><td>{{ $row['user']->name }}<div class="note">{{ $row['user']->job_title }}</div></td><td class="n">{{ $H($row['minutes']) }}</td>
                        @if ($project->billing_type === 'time')<td class="n"><x-aed :fils="$row['rate']" /></td>@endif</tr>
                @empty
                    <tr><td colspan="3" class="note">Nobody has logged time yet.</td></tr>
                @endforelse
                </tbody>
            </table>
            <p class="note" style="margin-top:10px">
                @if ($project->members->isEmpty()) Anyone can book time to this project. @else Booking open to {{ $project->members->pluck('name')->join(', ', ' and ') }}. @endif
            </p>
        </section>
    </div>

    <div class="grid g2" style="margin-bottom:14px">
        @if ($project->billing_type === 'time')
            <section class="box scroll">
                <h2>Ready to bill</h2>
                <table>
                    <thead><tr><th>Line</th><th class="n">Hours</th><th class="n">Rate</th><th class="n">Amount</th></tr></thead>
                    <tbody>
                    @forelse ($unbilled as $line)
                        <tr><td>{{ Str::after($line['description'], ': ') }}<div class="note">{{ $line['from']->format('j M') }} to {{ $line['to']->format('j M') }}</div></td>
                            <td class="n">{{ $H($line['minutes']) }}</td><td class="n"><x-aed :fils="$line['rate']" /></td><td class="n"><x-aed :fils="$line['amount']" /></td></tr>
                    @empty
                        <tr><td colspan="4" class="note">Nothing to bill. Hours show here once their week is approved.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </section>
        @endif
        <section class="box scroll">
            <h2>Invoices and credit notes</h2>
            <table>
                <thead><tr><th>Number</th><th>Date</th><th>Status</th><th class="n">Before VAT</th></tr></thead>
                <tbody>
                @forelse ($invoices as $d)
                    @php([$sl, $st] = $d->statusLabel())
                    <tr class="{{ $d->status === 'void' ? 'muted-row' : '' }}">
                        <td class="nw">@can('invoices.view')<a href="{{ route($d->type === 'credit_note' ? 'sales.credit-notes.show' : 'sales.invoices.show', $d) }}">{{ $d->displayNumber() }}</a>@else{{ $d->displayNumber() }}@endcan</td>
                        <td class="note nw">{{ $d->issue_date->format('j M Y') }}</td>
                        <td><span class="tag {{ $st }}">{{ $sl }}</span></td>
                        <td class="n"><x-aed :fils="$d->type === 'credit_note' ? -$d->subtotal : $d->subtotal" /></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="note">No invoices for this project yet.@if ($project->billing_type === 'fixed') Pick this project on an invoice to count it here.@endif</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
    </div>

    <section class="box scroll">
        <h2>Latest time</h2>
        <table>
            <thead><tr><th>Date</th><th>Person</th><th>Task</th><th>Note</th><th>Week</th><th class="n">Hours</th></tr></thead>
            <tbody>
            @forelse ($recent as $e)
                @php([$wl, $wt] = $e->timesheet->statusLabel())
                <tr><td class="nw note">{{ $e->work_date->format('D j M') }}</td><td>{{ $e->user->name }}</td><td>{{ $e->task?->name ?? 'General work' }}@unless ($e->is_billable) <span class="tag">Not billed</span>@endunless</td>
                    <td class="note">{{ $e->note }}</td><td><span class="tag {{ $wt }}">{{ $wl }}</span></td><td class="n">{{ $H($e->minutes) }}</td></tr>
            @empty
                <tr><td colspan="6" class="note">No time logged yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
</x-app-layout>
