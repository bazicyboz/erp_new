<x-app-layout title="Staff">
    <div class="top">
        <div><h1>Staff</h1><div class="note">Everyone on the payroll. A staff record adds the HR details to a person's user account.</div></div>
        @can('hr.manage')<a class="btn" href="{{ route('hr.staff.create') }}">Add staff record</a>@endcan
    </div>
    <x-hr-tabs />

    @if ($expiring->isNotEmpty())
        <div class="warn">
            <b>Documents to renew in the next 60 days</b>
            <ul style="margin:6px 0 0;padding-left:18px">
                @foreach ($expiring->take(6) as $d)
                    <li><a href="{{ route('hr.staff.show', $d['employee']) }}">{{ $d['employee']->displayName() }}</a>: {{ $d['label'] }} {{ $d['past'] ? 'ran out on' : 'runs out on' }} {{ $d['date']->format('j M Y') }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid {{ $seesPay ? 'g3' : 'g2' }}" style="margin-bottom:14px">
        <div class="box kpi"><div class="l">On the staff list</div><div class="big">{{ $activeCount }}</div><div class="d">people</div></div>
        @if ($seesPay)<div class="box kpi"><div class="l">Monthly salaries</div><div class="big"><x-aed :fils="$monthlyCost" /></div><div class="d">AED, basic and allowances</div></div>@endif
        <div class="box kpi"><div class="l">Users without a staff record</div><div class="big">{{ $withoutRecord->count() }}</div><div class="d">{{ $withoutRecord->take(3)->pluck('name')->implode(', ') ?: 'Everyone has one' }}</div></div>
    </div>

    <section class="box scroll">
        <div class="row" style="margin-bottom:10px">
            @foreach (['active' => 'On staff', 'left' => 'Left', 'all' => 'Everyone'] as $key => $label)
                <a class="btn small {{ $status === $key ? '' : 'ghost' }}" href="{{ route('hr.staff.index', ['status' => $key]) }}">{{ $label }}</a>
            @endforeach
        </div>
        <table>
            <thead><tr><th>Name</th><th>Code</th><th>Job</th><th>Department</th><th>Joined</th><th>Paid by</th>@if ($seesPay)<th class="n">Monthly (AED)</th>@endif<th>Status</th></tr></thead>
            <tbody>
            @forelse ($employees as $e)
                @php([$label, $tone] = $e->statusLabel())
                <tr>
                    <td><a href="{{ route('hr.staff.show', $e) }}"><b>{{ $e->displayName() }}</b></a></td>
                    <td class="note nw">{{ $e->user->employee_code }}</td>
                    <td>{{ $e->user->job_title }}</td>
                    <td class="note">{{ $e->user->department?->name }}</td>
                    <td class="note nw">{{ $e->joining_date->format('j M Y') }}</td>
                    <td class="note">{{ strtoupper($e->payment_method) === 'WPS' ? 'WPS' : ucfirst($e->payment_method) }}@if ($e->wpsProblems()) <span class="tag warn">details missing</span>@endif</td>
                    @if ($seesPay)<td class="n"><x-aed :fils="$e->monthlyPay()" /></td>@endif
                    <td><span class="tag {{ $tone }}">{{ $label }}</span>@if ($e->leaving_date) <span class="note">{{ $e->leaving_date->format('j M Y') }}</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="8" class="note">Nobody here yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
</x-app-layout>
