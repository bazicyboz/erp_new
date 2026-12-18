@php
    $plural = $type === 'bill' ? 'Bills' : 'Purchase orders';
@endphp
<x-app-layout :title="$plural">
    <div class="top">
        <div><h1>{{ $plural }}</h1>
            <div class="note">@if ($type === 'bill') Bills from suppliers. A bill reaches the books when you post it, and is paid from Payments.
                @else Orders up to <x-aed :fils="$limit" /> before VAT are approved when sent. Larger ones wait for an approver. @endif</div></div>
        @can('purchases.create')<a class="btn" href="{{ route($routes.'.create') }}">New {{ $type === 'bill' ? 'bill' : 'purchase order' }}</a>@endcan
    </div>
    <x-purchases-tabs />

    <form method="GET" class="panel row" style="margin-bottom:14px">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search number, supplier or their invoice number" aria-label="Search" style="flex:2 1 240px">
        <select name="status" aria-label="Status" style="flex:1 1 150px">
            <option value="">All</option>
            @foreach ($statuses as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach
        </select>
        <button class="btn ghost" type="submit">Filter</button>
    </form>

    <section class="box scroll">
        <table>
            <thead><tr><th>Date</th><th>Number</th><th>Supplier</th><th>{{ $type === 'bill' ? 'Their invoice' : 'Expected' }}</th>@if ($type === 'bill')<th>Due</th>@endif<th>Status</th><th class="n">Total</th>@if ($type === 'bill')<th class="n">Still to pay</th>@endif</tr></thead>
            <tbody>
            @forelse ($docs as $d)
                @php([$label, $tone] = $d->statusLabel())
                <tr class="{{ in_array($d->status, ['void', 'cancelled']) ? 'muted-row' : '' }}">
                    <td class="note nw">{{ $d->issue_date->format('j M Y') }}</td>
                    <td class="nw"><a href="{{ route($routes.'.show', $d) }}"><b>{{ $d->displayNumber() }}</b></a></td>
                    <td>{{ $d->supplier->name }}</td>
                    <td class="note nw">{{ $type === 'bill' ? $d->supplier_reference : $d->expected_date?->format('j M Y') }}</td>
                    @if ($type === 'bill')<td class="note nw">{{ $d->due_date?->format('j M Y') }}</td>@endif
                    <td><span class="tag {{ $tone }}">{{ $label }}</span></td>
                    <td class="n"><x-aed :fils="$d->total" /></td>
                    @if ($type === 'bill')<td class="n">@if ($d->status === 'posted')<x-aed :fils="$d->balance()" :blank-zero="true" />@endif</td>@endif
                </tr>
            @empty
                <tr><td colspan="8" class="note">Nothing here yet.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:12px">{{ $docs->links() }}</div>
    </section>
</x-app-layout>
