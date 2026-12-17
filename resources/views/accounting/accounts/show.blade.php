<x-app-layout :title="$account->label()">
    <div class="top">
        <div><h1>{{ $account->label() }}</h1><div class="note">{{ \App\Models\Account::TYPES[$account->type] }}{{ $account->subtype ? ' · '.\App\Models\Account::SUBTYPES[$account->subtype] : '' }}</div></div>
    </div>
    <x-accounting-tabs />
    <form method="GET" class="panel row" style="margin-bottom:14px">
        <input type="date" name="from" value="{{ $from }}" aria-label="From" style="flex:0 1 190px">
        <input type="date" name="to" value="{{ $to }}" aria-label="To" style="flex:0 1 190px">
        <button class="btn ghost" type="submit">Show</button>
    </form>

    <section class="box scroll">
        <table>
            <thead><tr><th>Date</th><th>Entry</th><th>Details</th><th class="n">Debit</th><th class="n">Credit</th><th class="n">Balance</th></tr></thead>
            <tbody>
                <tr class="sub"><td>{{ \Illuminate\Support\Carbon::parse($from)->format('j M Y') }}</td><td colspan="4">Opening balance</td><td class="n"><x-aed :fils="$ledger['opening']" /></td></tr>
                @forelse ($ledger['rows'] as $row)
                    @php($l = $row['line'])
                    <tr>
                        <td class="note nw">{{ $l->entry->entry_date->format('j M Y') }}</td>
                        <td><a href="{{ route('accounting.journals.show', $l->entry) }}">{{ $l->entry->number }}</a></td>
                        <td>{{ $l->description ?? $l->entry->memo }}</td>
                        <td class="n"><x-aed :fils="$l->debit" :blank-zero="true" /></td>
                        <td class="n"><x-aed :fils="$l->credit" :blank-zero="true" /></td>
                        <td class="n"><x-aed :fils="$row['balance']" /></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="note">Nothing posted to this account in these dates.</td></tr>
                @endforelse
                <tr class="sum"><td colspan="3">Closing balance {{ \Illuminate\Support\Carbon::parse($to)->format('j M Y') }}</td><td class="n"><x-aed :fils="$ledger['debit']" /></td><td class="n"><x-aed :fils="$ledger['credit']" /></td><td class="n"><x-aed :fils="$ledger['closing']" /></td></tr>
            </tbody>
        </table>
    </section>
</x-app-layout>
