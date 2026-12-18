<x-app-layout :title="$customer->name">
    <div class="top">
        <div>
            <h1>{{ $customer->name }} @unless ($customer->is_active)<span class="tag" style="vertical-align:middle">Off</span>@endunless</h1>
            <div class="note">{{ $customer->isInUae() ? $customer->emirate.', UAE' : $customer->country }} · {{ $customer->trn ? 'TRN '.$customer->trn : 'Not VAT registered' }} · {{ $customer->payment_terms_days ? $customer->payment_terms_days.' days to pay' : 'Due on receipt' }}</div>
        </div>
        <div class="row">
            @can('customers.manage')<a class="btn ghost" href="{{ route('sales.customers.edit', $customer) }}">Edit</a>@endcan
            @can('invoices.create')<a class="btn ghost" href="{{ route('sales.quotations.create', ['customer' => $customer->id]) }}">New quotation</a>@endcan
            @can('payments.receive')@if ($open->isNotEmpty())<a class="btn ghost" href="{{ route('sales.payments.create', ['customer' => $customer->id]) }}">Record a payment</a>@endif @endcan
            @can('invoices.create')<a class="btn" href="{{ route('sales.invoices.create', ['customer' => $customer->id]) }}">New invoice</a>@endcan
        </div>
    </div>
    <x-sales-tabs />

    <div class="grid g2" style="margin-bottom:14px">
        <section class="panel">
            <h2>Owes now <span style="float:right"><x-aed :fils="(int) $open->sum(fn ($d) => $d->balance())" /></span></h2>
            <ul class="list">
                @forelse ($open as $d)
                    <li><span><a href="{{ route('sales.invoices.show', $d) }}">{{ $d->number }}</a> · due {{ $d->due_date->format('j M Y') }}
                        @if ($d->isOverdue())<span class="tag red">{{ $d->daysOverdue() }} days late</span>@endif</span>
                        <x-aed :fils="$d->balance()" /></li>
                @empty
                    <li><span class="note">Nothing unpaid.</span></li>
                @endforelse
            </ul>
            @if ($drafts->isNotEmpty() || $quotes->isNotEmpty())
                <h2 style="margin-top:16px">In progress</h2>
                <ul class="list">
                    @foreach ($drafts as $d)<li><a href="{{ route('sales.invoices.show', $d) }}">{{ $d->displayNumber() }}</a><x-aed :fils="$d->total" /></li>@endforeach
                    @foreach ($quotes as $q)<li><span><a href="{{ route('sales.quotations.show', $q) }}">{{ $q->number }}</a> <span class="tag {{ $q->statusLabel()[1] }}">{{ $q->statusLabel()[0] }}</span></span><x-aed :fils="$q->total" /></li>@endforeach
                </ul>
            @endif
        </section>
        <section class="box">
            <h2>Contact</h2>
            <ul class="list">
                @if ($customer->legal_name)<li><span>Legal name</span><span>{{ $customer->legal_name }}</span></li>@endif
                <li><span>Contact</span><span>{{ $customer->contact_name ?: '-' }}</span></li>
                <li><span>Email</span><span>{{ $customer->email ?: '-' }}</span></li>
                <li><span>Phone</span><span>{{ $customer->phone ?: '-' }}</span></li>
                <li><span>Address</span><span>{{ $customer->address ?: '-' }}</span></li>
            </ul>
            @if ($customer->notes)<p class="note">{{ $customer->notes }}</p>@endif
        </section>
    </div>

    <section class="box scroll">
        <h2>Statement</h2>
        <table>
            <thead><tr><th>Date</th><th>What</th><th>Number</th><th class="n">Charged</th><th class="n">Paid or credited</th><th class="n">Balance</th></tr></thead>
            <tbody>
            @forelse ($statement as $e)
                <tr>
                    <td class="note nw">{{ $e['date']->format('j M Y') }}</td>
                    <td>{{ $e['kind'] }}</td>
                    <td class="nw">
                        @isset($e['doc'])<a href="{{ route($e['doc']->type === 'invoice' ? 'sales.invoices.show' : 'sales.credit-notes.show', $e['doc']) }}">{{ $e['doc']->number }}</a>@endisset
                        @isset($e['payment'])<a href="{{ route('sales.payments.show', $e['payment']) }}">{{ $e['payment']->number }}</a>@endisset
                    </td>
                    <td class="n"><x-aed :fils="$e['debit']" :blank-zero="true" /></td>
                    <td class="n"><x-aed :fils="$e['credit']" :blank-zero="true" /></td>
                    <td class="n"><x-aed :fils="$e['balance']" /></td>
                </tr>
            @empty
                <tr><td colspan="6" class="note">No invoices or payments yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
</x-app-layout>
