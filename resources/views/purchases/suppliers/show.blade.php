<x-app-layout :title="$supplier->name">
    <div class="top">
        <div>
            <h1>{{ $supplier->name }} @unless ($supplier->is_active)<span class="tag" style="vertical-align:middle">Off</span>@endunless</h1>
            <div class="note">{{ $supplier->isInUae() ? 'UAE' : $supplier->country }} · {{ $supplier->trn ? 'TRN '.$supplier->trn : 'No TRN' }} · {{ $supplier->payment_terms_days ? $supplier->payment_terms_days.' days to pay' : 'Due on receipt' }}</div>
        </div>
        <div class="row">
            @can('purchases.create')
                <a class="btn ghost" href="{{ route('purchases.suppliers.edit', $supplier) }}">Edit</a>
                <a class="btn ghost" href="{{ route('purchases.orders.create', ['supplier' => $supplier->id]) }}">New purchase order</a>
            @endcan
            @can('payments.make')@if ($open->isNotEmpty())<a class="btn ghost" href="{{ route('purchases.payments.create', ['supplier' => $supplier->id]) }}">Pay</a>@endif @endcan
            @can('purchases.create')<a class="btn" href="{{ route('purchases.bills.create', ['supplier' => $supplier->id]) }}">New bill</a>@endcan
        </div>
    </div>
    <x-purchases-tabs />

    <div class="grid g2" style="margin-bottom:14px">
        <section class="panel">
            <h2>We owe now <span style="float:right"><x-aed :fils="(int) $open->sum(fn ($d) => $d->balance())" /></span></h2>
            <ul class="list">
                @forelse ($open as $d)
                    <li><span><a href="{{ route('purchases.bills.show', $d) }}">{{ $d->number }}</a> · {{ $d->supplier_reference }} · due {{ $d->due_date?->format('j M Y') }}
                        @if ($d->isOverdue())<span class="tag red">Overdue</span>@endif</span>
                        <x-aed :fils="$d->balance()" /></li>
                @empty
                    <li><span class="note">Nothing to pay.</span></li>
                @endforelse
            </ul>
            @if ($orders->isNotEmpty())
                <h2 style="margin-top:16px">Open orders</h2>
                <ul class="list">
                    @foreach ($orders as $o)<li><span><a href="{{ route('purchases.orders.show', $o) }}">{{ $o->displayNumber() }}</a> <span class="tag {{ $o->statusLabel()[1] }}">{{ $o->statusLabel()[0] }}</span></span><x-aed :fils="$o->total" /></li>@endforeach
                </ul>
            @endif
        </section>
        <section class="box">
            <h2>Details</h2>
            <ul class="list">
                @if ($supplier->legal_name)<li><span>Legal name</span><span>{{ $supplier->legal_name }}</span></li>@endif
                <li><span>Contact</span><span>{{ $supplier->contact_name ?: '-' }}</span></li>
                <li><span>Email</span><span>{{ $supplier->email ?: '-' }}</span></li>
                <li><span>Phone</span><span>{{ $supplier->phone ?: '-' }}</span></li>
                <li><span>Address</span><span>{{ $supplier->address ?: '-' }}</span></li>
                <li><span>Usual account</span><span>{{ $supplier->defaultAccount?->label() ?? '-' }}</span></li>
                <li><span>Usual VAT</span><span>{{ $supplier->defaultTaxCode?->code ?? 'Automatic' }}</span></li>
            </ul>
            @if ($supplier->bank_details)<p class="note"><b>Bank details:</b> {{ $supplier->bank_details }}</p>@endif
            @if ($supplier->notes)<p class="note">{{ $supplier->notes }}</p>@endif
        </section>
    </div>

    <div class="grid g2">
        <section class="box scroll">
            <h2>Recent bills</h2>
            <table>
                <thead><tr><th>Date</th><th>Bill</th><th>Status</th><th class="n">Total</th></tr></thead>
                <tbody>
                @forelse ($bills as $b)
                    <tr><td class="note nw">{{ $b->issue_date->format('j M Y') }}</td><td><a href="{{ route('purchases.bills.show', $b) }}">{{ $b->displayNumber() }}</a></td><td><span class="tag {{ $b->statusLabel()[1] }}">{{ $b->statusLabel()[0] }}</span></td><td class="n"><x-aed :fils="$b->total" /></td></tr>
                @empty
                    <tr><td colspan="4" class="note">No bills yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
        <section class="box scroll">
            <h2>Recent payments</h2>
            <table>
                <thead><tr><th>Date</th><th>Payment</th><th class="n">Amount</th></tr></thead>
                <tbody>
                @forelse ($payments as $p)
                    <tr class="{{ $p->status === 'reversed' ? 'muted-row' : '' }}"><td class="note nw">{{ $p->payment_date->format('j M Y') }}</td><td><a href="{{ route('purchases.payments.show', $p) }}">{{ $p->number }}</a>{{ $p->status === 'reversed' ? ' (reversed)' : '' }}</td><td class="n"><x-aed :fils="$p->amount" /></td></tr>
                @empty
                    <tr><td colspan="3" class="note">No payments yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
    </div>
</x-app-layout>
