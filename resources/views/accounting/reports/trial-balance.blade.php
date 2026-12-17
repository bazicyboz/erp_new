<x-app-layout title="Trial balance">
    <div class="top">
        <div><h1>Trial balance</h1><div class="note">As of {{ \Illuminate\Support\Carbon::parse($asOf)->format('j M Y') }} · AED</div></div>
    </div>
    <x-accounting-tabs />
    <form method="GET" class="panel row" style="margin-bottom:14px">
        <input type="date" name="as_of" value="{{ $asOf }}" aria-label="As of" style="flex:0 1 190px">
        <button class="btn ghost" type="submit">Show</button>
    </form>
    <section class="box scroll" style="max-width:900px">
        <table>
            <thead><tr><th>Account</th><th class="n">Debit</th><th class="n">Credit</th></tr></thead>
            <tbody>
            @forelse ($report['rows'] as $r)
                <tr>
                    <td><a href="{{ route('accounting.accounts.show', ['account' => $r['account'], 'to' => $asOf]) }}">{{ $r['account']->label() }}</a></td>
                    <td class="n"><x-aed :fils="$r['debit']" :blank-zero="true" /></td>
                    <td class="n"><x-aed :fils="$r['credit']" :blank-zero="true" /></td>
                </tr>
            @empty
                <tr><td colspan="3" class="note">Nothing posted yet.</td></tr>
            @endforelse
            <tr class="sum"><td>Total {!! $report['debit'] === $report['credit'] ? '<span class="tag ok">Balanced</span>' : '<span class="tag red">Not balanced</span>' !!}</td><td class="n"><x-aed :fils="$report['debit']" /></td><td class="n"><x-aed :fils="$report['credit']" /></td></tr>
            </tbody>
        </table>
    </section>
</x-app-layout>
