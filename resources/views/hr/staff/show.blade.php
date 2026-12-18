@php([$statusText, $tone] = $e->statusLabel())
<x-app-layout :title="$e->displayName()">
    <div class="top">
        <div>
            <h1>{{ $e->displayName() }} <span class="tag {{ $tone }}" style="vertical-align:middle">{{ $statusText }}</span></h1>
            <div class="note">{{ collect([$e->user->employee_code, $e->user->job_title, $e->user->department?->name])->filter()->implode(' · ') }}</div>
        </div>
        @can('hr.manage')<a class="btn ghost" href="{{ route('hr.staff.edit', $e) }}">Edit</a>@endcan
    </div>
    <x-hr-tabs />

    @if ($docs = $e->expiringDocuments($today))
        <div class="warn">@foreach ($docs as $d){{ $d['label'] }} {{ $d['past'] ? 'ran out on' : 'runs out on' }} {{ $d['date']->format('j M Y') }}.@if (! $loop->last) @endif @endforeach</div>
    @endif
    @if ($seesPay && $e->wpsProblems())
        <div class="warn">To pay through WPS this record needs {{ implode(', ', $e->wpsProblems()) }}.</div>
    @endif

    <div class="grid g3" style="margin-bottom:14px">
        <div class="box kpi"><div class="l">Annual leave free</div><div class="big">{{ rtrim(rtrim(number_format($balance, 1), '0'), '.') }}</div><div class="d">days{{ $pending ? ', plus '.\App\Models\LeaveRequest::formatDays($pending).' waiting for approval' : '' }}</div></div>
        <div class="box kpi"><div class="l">Service</div><div class="big">{{ intdiv($months, 12) }}y {{ $months % 12 }}m</div><div class="d">since {{ $e->joining_date->format('j M Y') }}</div></div>
        @if ($seesPay)
            <div class="box kpi"><div class="l">Gratuity {{ $e->leaving_date ? 'on leaving' : 'if they left today' }}</div><div class="big"><x-aed :fils="$gratuity" /></div><div class="d">AED{{ $months < 12 ? ', nothing is due before a full year' : '' }}</div></div>
        @endif
    </div>

    <div class="grid g2" style="margin-bottom:14px;align-items:start">
        <section class="panel">
            <h2>Employment</h2>
            <ul class="list">
                <li><span>Email</span><span>{{ $e->user->email }}</span></li>
                <li><span>Manager</span><span>{{ $e->user->manager?->name ?? $e->user->department?->manager?->name ?? 'None set' }}</span></li>
                <li><span>Nationality</span><span>{{ $e->nationality ?? 'Not recorded' }}</span></li>
                <li><span>Joined</span><span>{{ $e->joining_date->format('j M Y') }}</span></li>
                @if ($e->probation_end_date)<li><span>Probation ends</span><span>{{ $e->probation_end_date->format('j M Y') }}</span></li>@endif
                @if ($e->contract_end_date)<li><span>Contract ends</span><span>{{ $e->contract_end_date->format('j M Y') }}</span></li>@endif
                <li><span>Visa</span><span>{{ $e->visa_expiry?->format('j M Y') ?? 'Not recorded' }}</span></li>
                <li><span>Emirates ID</span><span>{{ $e->emirates_id_expiry?->format('j M Y') ?? 'Not recorded' }}</span></li>
                <li><span>Passport</span><span>{{ $e->passport_expiry?->format('j M Y') ?? 'Not recorded' }}</span></li>
                @if ($e->leaving_date)<li><span>Last day</span><span>{{ $e->leaving_date->format('j M Y') }}, {{ \App\Models\Employee::LEAVING_REASONS[$e->leaving_reason] ?? '' }}</span></li>@endif
            </ul>
        </section>
        @if ($seesPay)
            <section class="panel">
                <h2>Monthly pay</h2>
                <ul class="list">
                    <li><span>Basic salary</span><span><x-aed :fils="$e->basic_salary" /></span></li>
                    <li><span>Housing</span><span><x-aed :fils="$e->housing_allowance" /></span></li>
                    <li><span>Transport</span><span><x-aed :fils="$e->transport_allowance" /></span></li>
                    <li><span>Other allowance</span><span><x-aed :fils="$e->other_allowance" /></span></li>
                    <li><span><b>Total a month</b></span><span><b><x-aed :fils="$e->monthlyPay()" /> AED</b></span></li>
                    <li><span>Paid by</span><span>{{ \App\Models\Employee::PAYMENT_METHODS[$e->payment_method] }}</span></li>
                    @if ($e->iban)<li><span>IBAN</span><span>{{ substr($e->iban, 0, 4) }} ···· {{ substr($e->iban, -4) }}</span></li>@endif
                    <li><span>Annual leave a year</span><span>{{ $e->annual_leave_days }} days</span></li>
                </ul>
            </section>
        @endif
    </div>

    <div class="grid g2" style="align-items:start">
        <section class="box scroll">
            <h2>Leave</h2>
            <table>
                <thead><tr><th>Type</th><th>Dates</th><th class="n">Days</th><th>Status</th></tr></thead>
                <tbody>
                @forelse ($leave as $l)
                    @php([$lt, $ltone] = $l->statusLabel())
                    <tr><td>{{ $l->typeLabel() }}</td><td class="nw">{{ $l->dates() }}</td><td class="n">{{ rtrim(rtrim(number_format($l->days, 1), '0'), '.') }}</td><td><span class="tag {{ $ltone }}">{{ $lt }}</span></td></tr>
                @empty
                    <tr><td colspan="4" class="note">No leave recorded.</td></tr>
                @endforelse
                </tbody>
            </table>
            @can('hr.manage')
                @if ($e->status === 'active')
                    <h3 style="margin:18px 0 8px">Record leave as approved</h3>
                    <form method="POST" action="{{ route('hr.staff.leave', $e) }}" class="grid g2" style="gap:10px">
                        @csrf
                        <label class="field"><span>Type</span><select name="type">@foreach ($types as $key => [$label]) <option value="{{ $key }}" @selected(old('type', 'sick') === $key)>{{ $label }}</option>@endforeach</select></label>
                        <x-field name="reason" label="Note (optional)" placeholder="Doctor's note seen" />
                        <x-field name="start_date" label="First day" type="date" />
                        <x-field name="end_date" label="Last day" type="date" />
                        <div><button class="btn small" type="submit">Record leave</button></div>
                    </form>
                @endif
            @endcan
        </section>
        @if ($seesPay)
            <section class="box scroll">
                <h2>Payslips</h2>
                <table>
                    <thead><tr><th>Month</th><th class="n">Gross</th><th class="n">Net (AED)</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($payslips as $p)
                        <tr><td>{{ $p->run->periodLabel() }}</td><td class="n"><x-aed :fils="$p->gross" /></td><td class="n"><x-aed :fils="$p->net" /></td><td><a href="{{ route('hr.payslips.show', [$p->run, $p]) }}">Payslip</a></td></tr>
                    @empty
                        <tr><td colspan="4" class="note">No approved payroll yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </section>
        @endif
    </div>
    @if ($e->notes && $seesPay)
        <section class="box" style="margin-top:14px"><h2>Notes</h2><p style="margin:0;white-space:pre-line">{{ $e->notes }}</p></section>
    @endif
</x-app-layout>
