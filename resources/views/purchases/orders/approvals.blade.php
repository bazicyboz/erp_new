<x-app-layout title="Orders to approve">
    <div class="top">
        <div><h1>Orders to approve</h1><div class="note">Orders above <x-aed :fils="$limit" /> before VAT wait here. You can't approve an order you raised yourself.</div></div>
    </div>
    <x-purchases-tabs />

    <section class="box scroll">
        <table>
            <thead><tr><th>Sent</th><th>Order</th><th>Supplier</th><th>Raised by</th><th class="n">Before VAT</th><th class="n">Total</th><th></th></tr></thead>
            <tbody>
            @forelse ($orders as $o)
                @php($own = $o->created_by === auth()->id() && ! auth()->user()->hasRole(config('erp.protected_role')))
                <tr>
                    <td class="note nw">{{ $o->submitted_at?->format('j M Y') }}</td>
                    <td class="nw"><a href="{{ route('purchases.orders.show', $o) }}"><b>{{ $o->number }}</b></a></td>
                    <td>{{ $o->supplier->name }}</td>
                    <td>{{ $o->creator?->name }}</td>
                    <td class="n"><x-aed :fils="$o->subtotal" /></td>
                    <td class="n"><x-aed :fils="$o->total" /></td>
                    <td class="nw">@if ($own)<span class="note">Yours, needs someone else</span>@else
                        <form method="POST" action="{{ route('purchases.orders.approve', $o) }}" style="display:inline">@csrf<button class="btn small" type="submit">Approve</button></form>
                        <a class="btn small ghost" href="{{ route('purchases.orders.show', $o) }}">Look or send back</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7" class="note">Nothing waits for approval.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
</x-app-layout>
