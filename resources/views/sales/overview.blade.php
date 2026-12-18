<x-app-layout title="Sales & invoices">
    <div class="top">
        <div><h1>Sales &amp; invoices</h1><div class="note">All amounts in AED, including VAT · {{ $company->name }}</div></div>
        <div class="row">
            @can('payments.receive')<a class="btn ghost" href="{{ route('sales.payments.create') }}">Record a payment</a>@endcan
            @can('invoices.create')<a class="btn" href="{{ route('sales.invoices.create') }}">New invoice</a>@endcan
        </div>
    </div>
    <x-sales-tabs />

    <div class="grid g4" style="margin-bottom:14px">
        @foreach ($kpis as $kpi)
            <div class="box kpi">
                <div class="l">{{ $kpi['label'] }}</div>
                <div class="big {{ ($kpi['bad'] ?? false) ? 'dn' : '' }}"><x-aed :fils="$kpi['value']" /></div>
                <div class="d">{{ $kpi['note'] }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid g2" style="margin-bottom:14px">
        <section class="panel">
            <div class="row" style="justify-content:space-between">
                <h2>What customers owe, by age</h2>
                <a class="note" href="{{ route('sales.receivables') }}">By customer</a>
            </div>
            <ul class="list">
                @foreach ($aging['buckets'] as $key => $label)
                    <li><span>{{ $label }}</span><span class="{{ $key !== 'current' && $aging['totals'][$key] > 0 ? 'dn' : '' }}"><x-aed :fils="$aging['totals'][$key]" /></span></li>
                @endforeach
                <li><span><b>Total</b></span><b><x-aed :fils="$aging['totals']['total']" /></b></li>
            </ul>
            @if ($quotes->isNotEmpty())
                <h2 style="margin-top:18px">Open quotations</h2>
                <ul class="list">
                    @foreach ($quotes as $q)
                        <li><span><a href="{{ route('sales.quotations.show', $q) }}">{{ $q->number }}</a> · {{ $q->customer->name }} <span class="tag {{ $q->statusLabel()[1] }}">{{ $q->statusLabel()[0] }}</span></span><x-aed :fils="$q->total" /></li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="box">
            <div class="row" style="justify-content:space-between">
                <h2>Recent invoices</h2>
                <a class="note" href="{{ route('sales.invoices.index') }}">See all{{ $drafts ? " · {$drafts} draft".($drafts > 1 ? 's' : '') : '' }}</a>
            </div>
            <div class="scroll">
                <table>
                    <thead><tr><th>Date</th><th>Number</th><th>Customer</th><th>Status</th><th class="n">Total</th></tr></thead>
                    <tbody>
                    @forelse ($recent as $d)
                        @php([$label, $tone] = $d->statusLabel())
                        <tr class="{{ $d->status === 'void' ? 'muted-row' : '' }}">
                            <td class="note nw">{{ $d->issue_date->format('j M') }}</td>
                            <td class="nw"><a href="{{ route('sales.invoices.show', $d) }}">{{ $d->displayNumber() }}</a></td>
                            <td>{{ Str::limit($d->customer->name, 24) }}</td>
                            <td><span class="tag {{ $tone }}">{{ $label }}</span></td>
                            <td class="n"><x-aed :fils="$d->total" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="note">No invoices yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-app-layout>
