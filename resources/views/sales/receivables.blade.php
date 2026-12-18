<x-app-layout title="Who owes what">
    <div class="top">
        <div><h1>Who owes what</h1><div class="note">Unpaid invoices on {{ $today->format('j F Y') }}, by days past the due date. AED, including VAT.</div></div>
    </div>
    <x-sales-tabs />

    <section class="box scroll">
        <table>
            <thead><tr><th>Customer</th>@foreach ($aging['buckets'] as $label)<th class="n">{{ $label }}</th>@endforeach<th class="n">Total</th></tr></thead>
            <tbody>
            @forelse ($aging['rows'] as $row)
                <tr>
                    <td><a href="{{ route('sales.customers.show', $row['customer']) }}"><b>{{ $row['customer']->name }}</b></a>
                        <div class="note">@foreach ($row['invoices'] as $inv)<a href="{{ route('sales.invoices.show', $inv) }}">{{ $inv->number }}</a>{{ $loop->last ? '' : ', ' }}@endforeach</div></td>
                    @foreach (array_keys($aging['buckets']) as $key)
                        <td class="n {{ $key !== 'current' && $row[$key] > 0 ? 'dn' : '' }}"><x-aed :fils="$row[$key]" :blank-zero="true" /></td>
                    @endforeach
                    <td class="n"><b><x-aed :fils="$row['total']" /></b></td>
                </tr>
            @empty
                <tr><td colspan="{{ count($aging['buckets']) + 2 }}" class="note">Nobody owes anything right now.</td></tr>
            @endforelse
            @if ($aging['rows'])
                <tr class="sum"><td>Total</td>@foreach (array_keys($aging['buckets']) as $key)<td class="n"><x-aed :fils="$aging['totals'][$key]" /></td>@endforeach<td class="n"><x-aed :fils="$aging['totals']['total']" /></td></tr>
            @endif
            </tbody>
        </table>
    </section>
    <p class="note">This matches the Accounts receivable balance in Accounting, as long as nothing was posted to that account by hand.</p>
</x-app-layout>
