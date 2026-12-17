<x-app-layout title="Accounting & VAT">
    <div class="top">
        <div><h1>Accounting &amp; VAT</h1><div class="note">All amounts in AED · {{ $company->name }}</div></div>
        @can('accounting.post')<a class="btn" href="{{ route('accounting.journals.create') }}">New journal entry</a>@endcan
    </div>
    <x-accounting-tabs />

    <div class="grid g4" style="margin-bottom:14px">
        @foreach ($kpis as $kpi)
            <div class="box kpi">
                <div class="l">{{ $kpi['label'] }}</div>
                <div class="big"><x-aed :fils="$kpi['value']" /></div>
                <div class="d">{{ $kpi['note'] }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid g2" style="margin-bottom:14px">
        <section class="panel">
            <div class="row" style="justify-content:space-between">
                <h2>This financial year</h2>
                <a class="note" href="{{ route('accounting.reports.profit-and-loss') }}">Full profit &amp; loss</a>
            </div>
            <div class="note" style="margin-bottom:8px">From {{ \Illuminate\Support\Carbon::parse($yearStart)->format('j M Y') }} to today</div>
            <ul class="list">
                <li><span>Income</span><b><x-aed :fils="$profit['total_income']" /></b></li>
                <li><span>Cost of sales</span><x-aed :fils="$profit['total_cost']" /></li>
                <li><span>Gross profit</span><b><x-aed :fils="$profit['gross_profit']" /></b></li>
                <li><span>Running costs</span><x-aed :fils="$profit['total_expenses']" /></li>
                <li><span><b>Net profit</b></span><b class="{{ $profit['net_profit'] < 0 ? 'dn' : 'up' }}"><x-aed :fils="$profit['net_profit']" /></b></li>
            </ul>
        </section>

        <section class="box">
            <div class="row" style="justify-content:space-between">
                <h2>Recent journal entries</h2>
                <a class="note" href="{{ route('accounting.journals.index') }}">See all{{ $drafts ? " · {$drafts} draft".($drafts > 1 ? 's' : '') : '' }}</a>
            </div>
            <div class="scroll">
                <table>
                    <thead><tr><th>Date</th><th>Number</th><th>Memo</th><th class="n">Amount</th></tr></thead>
                    <tbody>
                    @forelse ($recent as $e)
                        <tr class="{{ $e->status === 'reversed' ? 'muted-row' : '' }}">
                            <td class="note nw">{{ $e->entry_date->format('j M') }}</td>
                            <td><a href="{{ route('accounting.journals.show', $e) }}">{{ $e->displayNumber() }}</a>@if ($e->isDraft()) <span class="tag">Draft</span>@endif</td>
                            <td>{{ Str::limit($e->memo ?? $e->reference, 40) }}</td>
                            <td class="n"><x-aed :fils="$e->totalDebit()" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="note">No entries yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    @if ($company->books_locked_until)
        <p class="note">Books are locked up to {{ $company->books_locked_until->format('j M Y') }}. Nothing can be posted on or before that date.</p>
    @endif
</x-app-layout>
