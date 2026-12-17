<x-app-layout title="Balance sheet">
    <div class="top">
        <div><h1>Balance sheet</h1><div class="note">As of {{ \Illuminate\Support\Carbon::parse($asOf)->format('j M Y') }} · AED</div></div>
    </div>
    <x-accounting-tabs />
    <form method="GET" class="panel row" style="margin-bottom:14px">
        <input type="date" name="as_of" value="{{ $asOf }}" aria-label="As of" style="flex:0 1 190px">
        <button class="btn ghost" type="submit">Show</button>
    </form>
    @unless ($report['balanced'])
        <div class="warn">Assets don't equal liabilities plus equity. This shouldn't happen, so tell whoever maintains the app.</div>
    @endunless
    @php
        $sections = [
            ['Assets', $report['assets'], 'Total assets', $report['total_assets']],
            ['Liabilities', $report['liabilities'], 'Total liabilities', $report['total_liabilities']],
            ['Equity', $report['equity'], 'Total equity', $report['total_equity']],
        ];
    @endphp
    <section class="box scroll" style="max-width:820px">
        <table>
            <tbody>
            @foreach ($sections as [$title, $rows, $totalLabel, $total])
                <tr class="head"><td colspan="2">{{ $title }}</td></tr>
                @foreach ($rows as $r)
                    <tr>
                        <td class="ind">@if ($r['account'])<a href="{{ route('accounting.accounts.show', ['account' => $r['account'], 'to' => $asOf]) }}">{{ $r['account']->label() }}</a>@else{{ $r['label'] }}@endif</td>
                        <td class="n"><x-aed :fils="$r['amount']" /></td>
                    </tr>
                @endforeach
                <tr class="sub"><td>{{ $totalLabel }}</td><td class="n"><x-aed :fils="$total" /></td></tr>
            @endforeach
            <tr class="sum"><td>Liabilities and equity</td><td class="n"><x-aed :fils="$report['total_liabilities'] + $report['total_equity']" /></td></tr>
            </tbody>
        </table>
    </section>
</x-app-layout>
