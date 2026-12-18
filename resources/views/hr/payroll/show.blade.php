@php
    [$statusText, $tone] = $run->statusLabel();
    $user = auth()->user();
@endphp
<x-app-layout :title="$run->displayNumber()">
    <div class="top">
        <div>
            <h1>Payroll {{ $run->periodLabel() }} <span class="tag {{ $tone }}" style="vertical-align:middle">{{ $statusText }}</span></h1>
            <div class="note">{{ $run->number ? $run->number.' · ' : '' }}pay date {{ $run->pay_date->format('j M Y') }} · prepared by {{ $run->preparer?->name }}@if ($run->approver) · approved by {{ $run->approver->name }}, {{ $run->approved_at->timezone(\App\Models\Company::current()->timezone)->format('j M Y') }}@endif</div>
        </div>
        <div class="row">
            @if ($run->status === 'draft')
                @can('payroll.run')
                    <form method="POST" action="{{ route('hr.payroll.refresh', $run) }}">@csrf<button class="btn ghost" type="submit">Refresh from staff records</button></form>
                    @if (! $run->number)<form method="POST" action="{{ route('hr.payroll.destroy', $run) }}" onsubmit="return confirm('Delete this draft payroll?')">@csrf @method('DELETE')<button class="btn danger" type="submit">Delete</button></form>@endif
                @endcan
                @if ($canApprove)
                    <form method="POST" action="{{ route('hr.payroll.approve', $run) }}" onsubmit="return confirm('Approve and post payroll for {{ $run->periodLabel() }}?')">@csrf<button class="btn" type="submit">Approve and post</button></form>
                @endif
            @endif
            @if ($run->status === 'approved')
                @can('payroll.approve')<form method="POST" action="{{ route('hr.payroll.reopen', $run) }}">@csrf<button class="btn ghost" type="submit">Reopen to change</button></form>@endcan
            @endif
            @if ($run->status !== 'draft' && ! $sifProblems && $wpsCount)
                <a class="btn ghost" href="{{ route('hr.payroll.sif', $run) }}">Download WPS file</a>
            @endif
        </div>
    </div>
    <x-hr-tabs />

    @if ($run->status === 'draft' && ! $canApprove && $user->can('payroll.approve'))
        <div class="warn">You prepared this payroll, so someone else with approval rights needs to approve it.</div>
    @elseif ($run->status === 'draft')
        <div class="warn">This is a draft. Nothing is in the books until it's approved.</div>
    @endif
    @if ($sifProblems)
        <div class="warn"><b>The WPS file can't be made yet</b><ul style="margin:6px 0 0;padding-left:18px">@foreach ($sifProblems as $p)<li>{{ $p }}</li>@endforeach</ul></div>
    @endif

    <div class="grid g4" style="margin-bottom:14px">
        <div class="box kpi"><div class="l">People</div><div class="big">{{ $lines->count() }}</div><div class="d">{{ $wpsCount }} through WPS</div></div>
        <div class="box kpi"><div class="l">Gross pay</div><div class="big"><x-aed :fils="$run->gross_total" /></div><div class="d">AED</div></div>
        <div class="box kpi"><div class="l">Deductions</div><div class="big"><x-aed :fils="$run->deductions_total" /></div><div class="d">AED</div></div>
        <div class="box kpi"><div class="l">Net to pay</div><div class="big"><x-aed :fils="$run->net_total" /></div><div class="d">AED</div></div>
    </div>

    <section class="box scroll" style="margin-bottom:14px">
        <table>
            <thead><tr><th>Who</th><th class="n">Days</th><th class="n">Basic</th><th class="n">Allowances</th><th class="n">Extra pay</th><th class="n">Leaving pay</th><th class="n">Deductions</th><th class="n">Net (AED)</th><th></th></tr></thead>
            <tbody>
            @foreach ($lines as $l)
                <tr>
                    <td><b>{{ $l->employee->displayName() }}</b><div class="note">{{ $l->employee->user->job_title }}{{ $l->payment_method !== 'wps' ? ' · paid '.($l->payment_method === 'cash' ? 'in cash' : 'outside WPS') : '' }}</div></td>
                    <td class="n">{{ $l->days_paid }}{{ $l->unpaid_days ? ' ('.$l->unpaid_days.' unpaid)' : '' }}</td>
                    <td class="n"><x-aed :fils="$l->basic" /></td>
                    <td class="n"><x-aed :fils="$l->allowances()" /></td>
                    <td class="n"><x-aed :fils="$l->other_earnings" :blank-zero="true" />@if ($l->other_earnings_note)<div class="note">{{ $l->other_earnings_note }}</div>@endif</td>
                    <td class="n"><x-aed :fils="$l->gratuity + $l->leave_encashment" :blank-zero="true" />@if ($l->gratuity || $l->leave_encashment)<div class="note">gratuity and {{ rtrim(rtrim(number_format($l->leave_encashment_days, 1), '0'), '.') }} days' leave</div>@endif</td>
                    <td class="n"><x-aed :fils="$l->deductions" :blank-zero="true" />@if ($l->deductions_note)<div class="note">{{ $l->deductions_note }}</div>@endif</td>
                    <td class="n"><b><x-aed :fils="$l->net" /></b></td>
                    <td class="nw">
                        @if ($run->status === 'draft' && $user->can('payroll.run'))<a class="btn small ghost" href="{{ route('hr.payroll.lines.edit', [$run, $l]) }}">Adjust</a>@endif
                        <a class="btn small ghost" href="{{ route('hr.payslips.show', [$run, $l]) }}">Payslip</a>
                    </td>
                </tr>
            @endforeach
                <tr class="sum"><td colspan="7">Net to pay AED</td><td class="n"><x-aed :fils="$run->net_total" /></td><td></td></tr>
            </tbody>
        </table>
    </section>

    <div class="grid g2" style="align-items:start">
        <section class="panel">
            <h2>In the books</h2>
            <ul class="list">
                @if ($run->journalEntry)
                    <li><span>Payroll entry</span>@can('accounting.view')<a href="{{ route('accounting.journals.show', $run->journalEntry) }}">{{ $run->journalEntry->number }}</a>@else<span>{{ $run->journalEntry->number }}</span>@endcan</li>
                    <li><span>Gratuity provision this month</span><span><x-aed :fils="$run->gratuity_accrual" /></span></li>
                @else
                    <li><span class="note">Posted when the payroll is approved: salaries and allowances, recovered advances, and this month's change in the gratuity provision.</span></li>
                @endif
                @if ($run->paid_on)
                    <li><span>Paid</span><span>{{ $run->paid_on->format('j M Y') }} from {{ $run->paymentAccount?->name }}</span></li>
                    @if ($run->paymentEntry)<li><span>Payment entry</span>@can('accounting.view')<a href="{{ route('accounting.journals.show', $run->paymentEntry) }}">{{ $run->paymentEntry->number }}</a>@else<span>{{ $run->paymentEntry->number }}</span>@endcan</li>@endif
                @endif
            </ul>
        </section>
        @if ($run->status === 'approved')
            @can('payments.make')
                <form method="POST" action="{{ route('hr.payroll.pay', $run) }}" class="box grid" style="gap:12px">
                    @csrf
                    <h2 style="margin:0">Record the salary payment</h2>
                    <p class="note" style="margin:0">Do this once the bank has paid the WPS file. It moves <x-aed :fils="$run->net_total" /> AED out of the bank account in the books.</p>
                    <div class="grid g2" style="gap:12px">
                        <x-field name="payment_date" label="Paid on" type="date" :value="$today" required />
                        <label class="field"><span>From</span>
                            <select name="account_id">@foreach ($banks as $b)<option value="{{ $b->id }}" @selected($loop->first)>{{ $b->label() }}</option>@endforeach</select>
                            @error('account_id')<span class="error">{{ $message }}</span>@enderror
                        </label>
                    </div>
                    <x-field name="reference" label="Bank reference (optional)" />
                    <div><button class="btn" type="submit">Record payment</button></div>
                </form>
            @endcan
        @endif
    </div>
</x-app-layout>
