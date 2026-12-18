<x-app-layout title="Supplier payments">
    <div class="top">
        <div><h1>Supplier payments</h1><div class="note">Money paid to suppliers, set against their bills. Each one is posted to the bank account it came from.</div></div>
        @can('payments.make')<a class="btn" href="{{ route('purchases.payments.create') }}">Pay a supplier</a>@endcan
    </div>
    <x-purchases-tabs />

    <form method="GET" class="panel row" style="margin-bottom:14px">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search number, supplier or bank reference" aria-label="Search" style="flex:2 1 240px">
        <button class="btn ghost" type="submit">Filter</button>
    </form>

    <section class="box scroll">
        <table>
            <thead><tr><th>Date</th><th>Number</th><th>Supplier</th><th>From</th><th>How</th><th class="n">Amount (AED)</th></tr></thead>
            <tbody>
            @forelse ($payments as $p)
                <tr class="{{ $p->status === 'reversed' ? 'muted-row' : '' }}">
                    <td class="note nw">{{ $p->payment_date->format('j M Y') }}</td>
                    <td class="nw"><a href="{{ route('purchases.payments.show', $p) }}"><b>{{ $p->number }}</b></a>@if ($p->status === 'reversed') <span class="tag dark">Reversed</span>@endif</td>
                    <td>{{ $p->supplier->name }}</td>
                    <td class="note">{{ $p->account->name }}</td>
                    <td class="note">{{ \App\Models\CustomerPayment::METHODS[$p->method] ?? $p->method }}{{ $p->reference ? ' · '.$p->reference : '' }}</td>
                    <td class="n"><x-aed :fils="$p->amount" /></td>
                </tr>
            @empty
                <tr><td colspan="6" class="note">No payments yet.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:12px">{{ $payments->links() }}</div>
    </section>
</x-app-layout>
