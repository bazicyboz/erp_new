<x-app-layout title="Payroll">
    <div class="top">
        <div><h1>Payroll</h1><div class="note">HR prepares each month from the staff records and approved leave. Finance approves it, sends the WPS file to the bank, and records the payment.</div></div>
    </div>
    <x-hr-tabs />

    <div class="grid g2" style="align-items:start">
        <section class="box scroll">
            <table>
                <thead><tr><th>Month</th><th>Number</th><th class="n">People</th><th class="n">Net pay (AED)</th><th>Status</th></tr></thead>
                <tbody>
                @forelse ($runs as $r)
                    @php([$label, $tone] = $r->statusLabel())
                    <tr>
                        <td><a href="{{ route('hr.payroll.show', $r) }}"><b>{{ $r->periodLabel() }}</b></a></td>
                        <td class="note nw">{{ $r->number ?? 'Not approved yet' }}</td>
                        <td class="n">{{ $r->lines_count }}</td>
                        <td class="n"><x-aed :fils="$r->net_total" /></td>
                        <td><span class="tag {{ $tone }}">{{ $label }}</span>@if ($r->paid_on) <span class="note">{{ $r->paid_on->format('j M') }}</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="note">No payroll yet.</td></tr>
                @endforelse
                </tbody>
            </table>
            <div style="margin-top:12px">{{ $runs->links() }}</div>
        </section>
        @can('payroll.run')
            <form method="POST" action="{{ route('hr.payroll.store') }}" class="box grid" style="gap:12px">
                @csrf
                <h2 style="margin:0">Prepare a month</h2>
                <x-field name="month" label="Month" type="month" :value="$suggest->format('Y-m')" required />
                <x-field name="pay_date" label="Planned pay date" type="date" :value="$payDate" required hint="WPS expects salaries within 15 days of the due date." />
                <div><button class="btn" type="submit">Prepare payroll</button></div>
                <p class="note" style="margin:0">Everyone employed during the month is added, with pay for the days they worked, unpaid leave taken off, and gratuity and leave paid out for anyone leaving.</p>
            </form>
        @endcan
    </div>
</x-app-layout>
