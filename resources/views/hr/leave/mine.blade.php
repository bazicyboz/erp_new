@php($fmt = fn ($d) => rtrim(rtrim(number_format($d, 1), '0'), '.'))
<x-app-layout title="My leave">
    <div class="top">
        <div><h1>My leave</h1><div class="note">Ask for time off here. Your manager or HR approves it.</div></div>
    </div>
    <x-hr-tabs />

    @if (! $employee)
        <div class="warn">You don't have a staff record yet, so leave can't be requested here. Ask HR to add one.</div>
    @else
        <div class="grid g3" style="margin-bottom:14px">
            <div class="box kpi"><div class="l">Annual leave free</div><div class="big">{{ $fmt($balance) }}</div><div class="d">days, after leave already approved</div></div>
            <div class="box kpi"><div class="l">Waiting for approval</div><div class="big">{{ $fmt($pending) }}</div><div class="d">days of annual leave</div></div>
            <div class="box kpi"><div class="l">Annual leave this year</div><div class="big">{{ $fmt($takenThisYear) }}</div><div class="d">days taken or booked in {{ $today->year }}. You earn {{ $employee->annual_leave_days }} a year.</div></div>
        </div>

        <div class="grid g2" style="align-items:start">
            <form method="POST" action="{{ route('hr.leave.store') }}" class="box grid" style="gap:12px">
                @csrf
                <h2 style="margin:0">Ask for leave</h2>
                <label class="field"><span>Type</span>
                    <select name="type">@foreach ($types as $key => [$label, $paid])<option value="{{ $key }}" @selected(old('type', 'annual') === $key)>{{ $label }}{{ $paid ? '' : ' (comes off your salary)' }}</option>@endforeach</select>
                    @error('type')<span class="error">{{ $message }}</span>@enderror
                </label>
                <div class="grid g2" style="gap:12px">
                    <x-field name="start_date" label="First day" type="date" :min="$employee->joining_date->toDateString()" required />
                    <x-field name="end_date" label="Last day" type="date" required />
                </div>
                <x-field name="reason" label="Note for your manager (optional)" />
                <div><button class="btn" type="submit">Send for approval</button></div>
                <p class="note" style="margin:0">{{ \App\Models\Company::current()->leave_day_basis === 'working' ? 'Days are counted Monday to Friday, skipping public holidays.' : 'Days are counted as calendar days, as the UAE Labour Law does.' }} Sick leave over 3 days needs a doctor's note for HR.</p>
            </form>
            <section class="panel">
                <h2>Coming holidays</h2>
                <ul class="list">
                    @forelse ($holidays as $h)
                        <li><span>{{ $h->name }}</span><span>{{ $h->date->format('D j M Y') }}</span></li>
                    @empty
                        <li><span class="note">HR hasn't added the coming holidays yet.</span></li>
                    @endforelse
                </ul>
            </section>
        </div>

        <section class="box scroll" style="margin-top:14px">
            <h2>Your requests</h2>
            <table>
                <thead><tr><th>Type</th><th>Dates</th><th class="n">Days</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse ($requests as $r)
                    @php([$label, $tone] = $r->statusLabel())
                    <tr>
                        <td>{{ $r->typeLabel() }}@if ($r->reason)<div class="note">{{ $r->reason }}</div>@endif</td>
                        <td class="nw">{{ $r->dates() }}</td>
                        <td class="n">{{ $fmt($r->days) }}</td>
                        <td><span class="tag {{ $tone }}">{{ $label }}</span>@if ($r->decider && $r->status !== 'pending')<div class="note">{{ $r->decider->name }}{{ $r->decision_note ? ': '.$r->decision_note : '' }}</div>@endif</td>
                        <td class="nw">
                            @if ($r->status === 'pending' || ($r->status === 'approved' && $r->start_date->gt($today)))
                                <form method="POST" action="{{ route('hr.leave.cancel', $r) }}" onsubmit="return confirm('Cancel this leave?')">@csrf<button class="btn small ghost" type="submit">Cancel</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="note">No leave requests yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
    @endif
</x-app-layout>
