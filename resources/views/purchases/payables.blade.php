<x-app-layout title="Who we owe">
    <div class="top">
        <div><h1>Who we owe</h1><div class="note">Unpaid supplier bills on {{ $today->format('j F Y') }}, by days past the due date. AED, including VAT.</div></div>
        @can('payments.make')<a class="btn" href="{{ route('purchases.payments.create') }}">Pay a supplier</a>@endcan
    </div>
    <x-purchases-tabs />

    <section class="box scroll">
        <table>
            <thead><tr><th>Supplier</th>@foreach ($aging['buckets'] as $label)<th class="n">{{ $label }}</th>@endforeach<th class="n">Total</th></tr></thead>
            <tbody>
            @forelse ($aging['rows'] as $row)
                <tr>
                    <td><a href="{{ route('purchases.suppliers.show', $row['supplier']) }}"><b>{{ $row['supplier']->name }}</b></a>
                        <div class="note">@foreach ($row['bills'] as $b)<a href="{{ route('purchases.bills.show', $b) }}">{{ $b->number }}</a>{{ $loop->last ? '' : ', ' }}@endforeach</div></td>
                    @foreach (array_keys($aging['buckets']) as $key)
                        <td class="n {{ $key !== 'current' && $row[$key] > 0 ? 'dn' : '' }}"><x-aed :fils="$row[$key]" :blank-zero="true" /></td>
                    @endforeach
                    <td class="n"><b><x-aed :fils="$row['total']" /></b></td>
                </tr>
            @empty
                <tr><td colspan="{{ count($aging['buckets']) + 2 }}" class="note">We don't owe any supplier right now.</td></tr>
            @endforelse
            @if ($aging['rows'])
                <tr class="sum"><td>Total</td>@foreach (array_keys($aging['buckets']) as $key)<td class="n"><x-aed :fils="$aging['totals'][$key]" /></td>@endforeach<td class="n"><x-aed :fils="$aging['totals']['total']" /></td></tr>
            @endif
            </tbody>
        </table>
    </section>
    <p class="note">This matches the Accounts payable balance in Accounting, as long as nothing was posted to that account by hand. Staff expense claims are owed separately, under Claims to pay.</p>
</x-app-layout>
