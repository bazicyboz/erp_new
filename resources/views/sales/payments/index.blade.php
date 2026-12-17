<x-app-layout title="Customer payments">
    <div class="top">
        <div><h1>Customer payments</h1><div class="note">Money received, set against invoices. Each one is posted to the bank account it went into.</div></div>
        @can('payments.receive')<a class="btn" href="{{ route('sales.payments.create') }}">Record a payment</a>@endcan
    </div>
    <x-sales-tabs />

    <form method="GET" class="panel row" style="margin-bottom:14px">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search number, customer or bank reference" aria-label="Search" style="flex:2 1 240px">
        <button class="btn ghost" type="submit">Filter</button>
    </form>

    <section class="box scroll">
        <table>
            <thead><tr><th>Date</th><th>Number</th><th>Customer</th><th>Into</th><th>How</th><th class="n">Amount (AED)</th></tr></thead>
            <tbody>
            @forelse ($payments as $p)
                <tr class="{{ $p->status === 'reversed' ? 'muted-row' : '' }}">
                    <td class="note nw">{{ $p->payment_date->format('j M Y') }}</td>
                    <td class="nw"><a href="{{ route('sales.payments.show', $p) }}"><b>{{ $p->number }}</b></a>@if ($p->status === 'reversed') <span class="tag dark">Reversed</span>@endif</td>
                    <td>{{ $p->customer->name }}</td>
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
