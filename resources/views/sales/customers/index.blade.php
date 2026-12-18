<x-app-layout title="Customers">
    <div class="top">
        <div><h1>Customers</h1><div class="note">{{ $customers->total() }} {{ request()->boolean('all') ? 'customers' : 'active customers' }}</div></div>
        @can('customers.manage')<a class="btn" href="{{ route('sales.customers.create') }}">New customer</a>@endcan
    </div>
    <x-sales-tabs />

    <form method="GET" class="panel row" style="margin-bottom:14px">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name, email or TRN" aria-label="Search" style="flex:2 1 240px">
        <label class="check"><input type="checkbox" name="all" value="1" @checked(request()->boolean('all'))> Show switched-off customers</label>
        <button class="btn ghost" type="submit">Filter</button>
    </form>

    <section class="box scroll">
        <table>
            <thead><tr><th>Name</th><th>Place</th><th>TRN</th><th>Terms</th><th class="n">Owes (AED)</th></tr></thead>
            <tbody>
            @forelse ($customers as $c)
                <tr class="{{ $c->is_active ? '' : 'muted-row' }}">
                    <td><a href="{{ route('sales.customers.show', $c) }}"><b>{{ $c->name }}</b></a>@unless ($c->is_active) <span class="tag">Off</span>@endunless
                        @if ($c->email)<div class="note">{{ $c->email }}</div>@endif</td>
                    <td>{{ $c->isInUae() ? $c->emirate : $c->country }}</td>
                    <td class="note">{{ $c->trn ?: 'Not registered' }}</td>
                    <td class="nw">{{ $c->payment_terms_days ? $c->payment_terms_days.' days' : 'On receipt' }}</td>
                    <td class="n"><x-aed :fils="(int) $c->balance" :blank-zero="true" /></td>
                </tr>
            @empty
                <tr><td colspan="5" class="note">No customers yet.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:12px">{{ $customers->links() }}</div>
    </section>
</x-app-layout>
