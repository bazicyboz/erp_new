<x-app-layout title="Projects">
    <div class="top">
        <div><h1>Projects</h1><div class="note">Hours, income and labour cost from approved time. Profit also takes off bills and expense claims charged to a project. AED before VAT</div></div>
        @can('projects.manage')<a class="btn" href="{{ route('projects.create') }}">New project</a>@endcan
    </div>
    <x-projects-tabs />

    <div class="grid g4" style="margin-bottom:14px">
        <div class="box kpi"><div class="l">Ready to bill</div><div class="big"><x-aed :fils="$totals['unbilled']" /></div><div class="d">Approved hours not on an invoice</div></div>
        <div class="box kpi"><div class="l">Invoiced so far</div><div class="big"><x-aed :fils="$totals['revenue']" /></div><div class="d">Less credit notes</div></div>
        <div class="box kpi"><div class="l">Labour cost</div><div class="big"><x-aed :fils="$totals['labour']" /></div><div class="d">Approved hours at each person's cost</div></div>
        <div class="box kpi"><div class="l">Hours waiting</div><div class="big">{{ \App\Support\Hours::format($totals['waiting']) ?: '0' }}</div><div class="d">Sent and not approved yet</div></div>
    </div>

    <form method="GET" class="panel row" style="margin-bottom:14px">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name, code or customer" aria-label="Search" style="flex:2 1 240px">
        <select name="status" aria-label="Status">
            <option value="open" @selected($status === 'open')>Planned, active and on hold</option>
            @foreach (\App\Models\Project::STATUSES as $key => $label)<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>@endforeach
            <option value="all" @selected($status === 'all')>All projects</option>
        </select>
        <button class="btn ghost" type="submit">Filter</button>
    </form>

    <section class="box scroll">
        <table>
            <thead><tr><th>Project</th><th>Customer</th><th>Status</th><th style="min-width:150px">Hours used</th><th class="n">Invoiced</th><th class="n">Labour cost</th><th class="n">Profit</th><th class="n">Ready to bill</th></tr></thead>
            <tbody>
            @forelse ($rows as ['project' => $p, 'stats' => $s])
                @php([$label, $tone] = $p->statusLabel())
                <tr>
                    <td><a href="{{ route('projects.show', $p) }}"><b>{{ $p->name }}</b></a><div class="note">{{ $p->code }} · {{ \App\Models\Project::BILLING[$p->billing_type] }}</div></td>
                    <td>{{ $p->customer?->name ?? 'Internal' }}</td>
                    <td><span class="tag {{ $tone }}">{{ $label }}</span></td>
                    <td>
                        <div class="nw">{{ \App\Support\Hours::format($s['logged_minutes']) ?: '0' }} h @if ($s['budget_minutes'])<span class="note">of {{ \App\Support\Hours::format($s['budget_minutes']) }}</span>@endif</div>
                        @if ($s['budget_used'] !== null)<div class="prog" title="{{ $s['budget_used'] }}% of the budget"><i style="width:{{ min(100, $s['budget_used']) }}%;{{ $s['budget_used'] > 100 ? 'background:var(--red)' : '' }}"></i></div>@endif
                    </td>
                    <td class="n"><x-aed :fils="$s['revenue']" :blank-zero="true" /></td>
                    <td class="n"><x-aed :fils="$s['labour_cost']" :blank-zero="true" /></td>
                    <td class="n">@if ($p->isBillable())<x-aed :fils="$s['profit']" />@if ($s['margin'] !== null)<div class="note">{{ $s['margin'] }}%</div>@endif @endif</td>
                    <td class="n"><x-aed :fils="$s['unbilled']" :blank-zero="true" /></td>
                </tr>
            @empty
                <tr><td colspan="8" class="note">No projects here yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
</x-app-layout>
