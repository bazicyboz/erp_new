<x-app-layout title="VAT return">
    @php
        $r = $report;
        $d = fn ($date) => \Illuminate\Support\Carbon::parse($date)->format('j M Y');
    @endphp
    <div class="top">
        <div><h1>VAT return (VAT 201)</h1><div class="note">{{ $d($r['from']) }} to {{ $d($r['to']) }} · TRN {{ $company->trn ?: 'not set yet' }} · AED</div></div>
    </div>
    <x-accounting-tabs />
    <form method="GET" class="panel row" style="margin-bottom:14px">
        <select aria-label="Quarter" onchange="if (this.value) { const [f, t] = this.value.split('|'); this.form.from.value = f; this.form.to.value = t; this.form.submit(); }" style="flex:1 1 150px">
            <option value="">Pick a quarter</option>
            @foreach ($quarters as $q)<option value="{{ $q['from'] }}|{{ $q['to'] }}" @selected($q['from'] === $r['from'] && $q['to'] === $r['to'])>{{ $q['label'] }}</option>@endforeach
        </select>
        <input type="date" name="from" value="{{ $r['from'] }}" aria-label="From" style="flex:1 1 150px">
        <input type="date" name="to" value="{{ $r['to'] }}" aria-label="To" style="flex:1 1 150px">
        <button class="btn ghost" type="submit">Show</button>
    </form>

    @if ($alreadyFiled)
        <div class="flash">Filed on {{ $alreadyFiled->filed_at->timezone($company->timezone)->format('j M Y') }} by {{ $alreadyFiled->filer?->name ?? 'someone' }}. Net VAT then: AED {{ \App\Support\Money::format($alreadyFiled->net_vat_due) }}.</div>
    @endif
    @unless ($r['matches_ledger'])
        <div class="warn">The VAT accounts show output VAT of {{ \App\Support\Money::format($r['ledger_output']) }} and input VAT of {{ \App\Support\Money::format($r['ledger_input']) }} for these dates, which differs from the figures below. Usually that means VAT was typed straight onto a VAT account without a VAT code. Check those entries before filing.</div>
    @endunless
    @if ($r['unknown_emirate'])
        <div class="warn">AED {{ \App\Support\Money::format($r['unknown_emirate']) }} of 5% sales have no emirate, so they're missing from box 1. Add the emirate on those entries.</div>
    @endif

    <div class="grid g2" style="align-items:start">
        <section class="box scroll">
            <h2>VAT on sales and all other outputs</h2>
            <table class="box201">
                <thead><tr><th>Box</th><th>Description</th><th class="n">Amount</th><th class="n">VAT</th></tr></thead>
                <tbody>
                @foreach ($r['box1'] as $emirate => $v)
                    <tr><td>1{{ chr(97 + $loop->index) }}</td><td>Standard rated supplies in {{ $emirate }}</td><td class="n"><x-aed :fils="$v['amount']" /></td><td class="n"><x-aed :fils="$v['vat']" /></td></tr>
                @endforeach
                <tr><td>3</td><td>Supplies subject to the reverse charge</td><td class="n"><x-aed :fils="$r['b3']['amount']" /></td><td class="n"><x-aed :fils="$r['b3']['vat']" /></td></tr>
                <tr><td>4</td><td>Zero rated supplies</td><td class="n"><x-aed :fils="$r['b4']['amount']" /></td><td></td></tr>
                <tr><td>5</td><td>Exempt supplies</td><td class="n"><x-aed :fils="$r['b5']['amount']" /></td><td></td></tr>
                <tr class="sum"><td>8</td><td>Totals</td><td class="n"><x-aed :fils="$r['b8']['amount']" /></td><td class="n"><x-aed :fils="$r['b8']['vat']" /></td></tr>
                </tbody>
            </table>
        </section>
        <div class="grid">
            <section class="box scroll">
                <h2>VAT on expenses and all other inputs</h2>
                <table class="box201">
                    <thead><tr><th>Box</th><th>Description</th><th class="n">Amount</th><th class="n">VAT</th></tr></thead>
                    <tbody>
                    <tr><td>9</td><td>Standard rated expenses</td><td class="n"><x-aed :fils="$r['b9']['amount']" /></td><td class="n"><x-aed :fils="$r['b9']['vat']" /></td></tr>
                    <tr><td>10</td><td>Supplies subject to the reverse charge</td><td class="n"><x-aed :fils="$r['b10']['amount']" /></td><td class="n"><x-aed :fils="$r['b10']['vat']" /></td></tr>
                    <tr class="sum"><td>11</td><td>Totals</td><td class="n"><x-aed :fils="$r['b11']['amount']" /></td><td class="n"><x-aed :fils="$r['b11']['vat']" /></td></tr>
                    </tbody>
                </table>
            </section>
            <section class="panel">
                <h2>Net VAT due</h2>
                <ul class="list">
                    <li><span>12 · Total value of due tax</span><x-aed :fils="$r['b12']" /></li>
                    <li><span>13 · Total value of recoverable tax</span><x-aed :fils="$r['b13']" /></li>
                    <li><span><b>14 · {{ $r['b14'] >= 0 ? 'Payable tax for the period' : 'Refund due for the period' }}</b></span><b><x-aed :fils="abs($r['b14'])" /></b></li>
                </ul>
                <div class="row" style="margin-top:12px">
                    <a class="btn ghost" href="{{ route('accounting.vat.export', ['from' => $r['from'], 'to' => $r['to']]) }}">Download CSV</a>
                </div>
            </section>
            @can('vat.file')
                @unless ($alreadyFiled)
                    <form method="POST" action="{{ route('accounting.vat.store') }}" class="box">
                        @csrf
                        <input type="hidden" name="from" value="{{ $r['from'] }}"><input type="hidden" name="to" value="{{ $r['to'] }}">
                        <h2>After you submit on the FTA portal</h2>
                        <p class="note" style="margin-top:0">The app doesn't file with the FTA. Once you've submitted this return on EmaraTax, record it here: the figures are kept, the VAT balances move to VAT payable to FTA, and the books lock up to {{ $d($r['to']) }}.</p>
                        <label class="check"><input type="checkbox" name="confirm" value="1"> I submitted this return on the FTA portal</label>
                        @error('confirm')<p class="error">{{ $message }}</p>@enderror
                        <button class="btn" type="submit" style="margin-top:12px">Record as filed</button>
                    </form>
                @endunless
            @endcan
        </div>
    </div>

    @if ($filed->isNotEmpty())
        <section class="box scroll" style="margin-top:14px">
            <h2>Filed returns</h2>
            <table>
                <thead><tr><th>Period</th><th>Recorded</th><th>By</th><th class="n">Net VAT</th></tr></thead>
                <tbody>
                @foreach ($filed as $f)
                    <tr>
                        <td><a href="{{ route('accounting.vat.index', ['from' => $f->period_start->toDateString(), 'to' => $f->period_end->toDateString()]) }}">{{ $f->period_start->format('j M Y') }} to {{ $f->period_end->format('j M Y') }}</a></td>
                        <td class="note">{{ $f->filed_at->timezone($company->timezone)->format('j M Y') }}</td>
                        <td>{{ $f->filer?->name }}</td>
                        <td class="n"><x-aed :fils="$f->net_vat_due" /></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </section>
    @endif
</x-app-layout>
