<x-app-layout title="Profit & loss">
    <div class="top">
        <div><h1>Profit &amp; loss</h1><div class="note">{{ \Illuminate\Support\Carbon::parse($from)->format('j M Y') }} to {{ \Illuminate\Support\Carbon::parse($to)->format('j M Y') }} · AED</div></div>
    </div>
    <x-accounting-tabs />
    <form method="GET" class="panel row" style="margin-bottom:14px">
        <input type="date" name="from" value="{{ $from }}" aria-label="From" style="flex:0 1 190px">
        <input type="date" name="to" value="{{ $to }}" aria-label="To" style="flex:0 1 190px">
        <button class="btn ghost" type="submit">Show</button>
    </form>
    @php
        $sections = [
            ['Income', $report['income'], 'Total income', $report['total_income']],
            ['Cost of sales', $report['cost'], 'Total cost of sales', $report['total_cost']],
        ];
    @endphp
    <section class="box scroll" style="max-width:820px">
        <table>
            <tbody>
            @foreach ($sections as [$title, $rows, $totalLabel, $total])
                <tr class="head"><td colspan="2">{{ $title }}</td></tr>
                @forelse ($rows as $r)
                    <tr><td class="ind"><a href="{{ route('accounting.accounts.show', ['account' => $r['account'], 'from' => $from, 'to' => $to]) }}">{{ $r['account']->label() }}</a></td><td class="n"><x-aed :fils="$r['amount']" /></td></tr>
                @empty
                    <tr><td class="ind note" colspan="2">Nothing in these dates</td></tr>
                @endforelse
                <tr class="sub"><td>{{ $totalLabel }}</td><td class="n"><x-aed :fils="$total" /></td></tr>
            @endforeach
            <tr class="sum"><td>Gross profit</td><td class="n"><x-aed :fils="$report['gross_profit']" /></td></tr>
            <tr class="head"><td colspan="2">Running costs</td></tr>
            @foreach ($report['expenses'] as $r)
                <tr><td class="ind"><a href="{{ route('accounting.accounts.show', ['account' => $r['account'], 'from' => $from, 'to' => $to]) }}">{{ $r['account']->label() }}</a></td><td class="n"><x-aed :fils="$r['amount']" /></td></tr>
            @endforeach
            <tr class="sub"><td>Total running costs</td><td class="n"><x-aed :fils="$report['total_expenses']" /></td></tr>
            <tr class="sum"><td>Net profit</td><td class="n"><x-aed :fils="$report['net_profit']" /></td></tr>
            </tbody>
        </table>
    </section>
</x-app-layout>
