@php
    $plural = ['invoice' => 'Invoices', 'quotation' => 'Quotations', 'credit_note' => 'Credit notes'][$type];
@endphp
<x-app-layout :title="$plural">
    <div class="top">
        <div><h1>{{ $plural }}</h1>
            <div class="note">@switch($type)
                @case('invoice') Drafts get a number and reach the books when you issue them. @break
                @case('quotation') Quotations don't touch the books. Turn an accepted one into an invoice. @break
                @default Raise a credit note from the invoice it corrects. @endswitch</div></div>
        @if ($type !== 'credit_note')
            @can('invoices.create')<a class="btn" href="{{ route($routes.'.create') }}">New {{ strtolower(\App\Models\SalesDocument::TYPES[$type]) }}</a>@endcan
        @endif
    </div>
    <x-sales-tabs />

    <form method="GET" class="panel row" style="margin-bottom:14px">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search number, customer or reference" aria-label="Search" style="flex:2 1 240px">
        @if ($statuses)
            <select name="status" aria-label="Status" style="flex:1 1 150px">
                <option value="">All</option>
                @foreach ($statuses as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach
            </select>
        @endif
        <button class="btn ghost" type="submit">Filter</button>
    </form>

    <section class="box scroll">
        <table>
            <thead><tr><th>Date</th><th>Number</th><th>Customer</th><th>{{ $type === 'invoice' ? 'Due' : ($type === 'quotation' ? 'Valid until' : 'For invoice') }}</th><th>Status</th><th class="n">Total</th>@if ($type === 'invoice')<th class="n">Still owed</th>@endif</tr></thead>
            <tbody>
            @forelse ($docs as $d)
                @php([$label, $tone] = $d->statusLabel())
                <tr class="{{ in_array($d->status, ['void', 'declined']) ? 'muted-row' : '' }}">
                    <td class="note nw">{{ $d->issue_date->format('j M Y') }}</td>
                    <td class="nw"><a href="{{ route($routes.'.show', $d) }}"><b>{{ $d->displayNumber() }}</b></a></td>
                    <td>{{ $d->customer->name }}</td>
                    <td class="note nw">{{ $type === 'invoice' ? $d->due_date?->format('j M Y') : ($type === 'quotation' ? $d->valid_until?->format('j M Y') : $d->reference) }}</td>
                    <td><span class="tag {{ $tone }}">{{ $label }}</span></td>
                    <td class="n"><x-aed :fils="$d->total" /></td>
                    @if ($type === 'invoice')<td class="n">@if ($d->status === 'issued')<x-aed :fils="$d->balance()" :blank-zero="true" />@endif</td>@endif
                </tr>
            @empty
                <tr><td colspan="7" class="note">Nothing here yet.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:12px">{{ $docs->links() }}</div>
    </section>
</x-app-layout>
