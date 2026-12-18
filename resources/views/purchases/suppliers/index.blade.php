<x-app-layout title="Suppliers">
    <div class="top">
        <div><h1>Suppliers</h1><div class="note">{{ $suppliers->total() }} {{ request()->boolean('all') ? 'suppliers' : 'active suppliers' }}</div></div>
        @can('purchases.create')<a class="btn" href="{{ route('purchases.suppliers.create') }}">New supplier</a>@endcan
    </div>
    <x-purchases-tabs />

    <form method="GET" class="panel row" style="margin-bottom:14px">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name, email or TRN" aria-label="Search" style="flex:2 1 240px">
        <label class="check"><input type="checkbox" name="all" value="1" @checked(request()->boolean('all'))> Show switched-off suppliers</label>
        <button class="btn ghost" type="submit">Filter</button>
    </form>

    <section class="box scroll">
        <table>
            <thead><tr><th>Name</th><th>Country</th><th>TRN</th><th>Usual account</th><th>Terms</th><th class="n">We owe (AED)</th></tr></thead>
            <tbody>
            @forelse ($suppliers as $s)
                <tr class="{{ $s->is_active ? '' : 'muted-row' }}">
                    <td><a href="{{ route('purchases.suppliers.show', $s) }}"><b>{{ $s->name }}</b></a>@unless ($s->is_active) <span class="tag">Off</span>@endunless
                        @if ($s->email)<div class="note">{{ $s->email }}</div>@endif</td>
                    <td>{{ $s->isInUae() ? 'UAE' : $s->country }}</td>
                    <td class="note">{{ $s->trn ?: ($s->isInUae() ? 'Not registered' : '-') }}</td>
                    <td class="note">{{ $s->defaultAccount?->label() }}</td>
                    <td class="nw">{{ $s->payment_terms_days ? $s->payment_terms_days.' days' : 'On receipt' }}</td>
                    <td class="n"><x-aed :fils="(int) $s->balance" :blank-zero="true" /></td>
                </tr>
            @empty
                <tr><td colspan="6" class="note">No suppliers yet.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:12px">{{ $suppliers->links() }}</div>
    </section>
</x-app-layout>
