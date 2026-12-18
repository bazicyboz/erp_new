<x-app-layout :title="$payment->number">
    <div class="top">
        <div>
            <h1>{{ $payment->number }} @if ($payment->status === 'reversed')<span class="tag dark" style="vertical-align:middle">Reversed</span>@endif</h1>
            <div class="note">Payment to <a href="{{ route('purchases.suppliers.show', $payment->supplier) }}">{{ $payment->supplier->name }}</a> · {{ $payment->payment_date->format('j F Y') }}</div>
        </div>
    </div>
    <x-purchases-tabs />

    <div class="grid g2" style="margin-bottom:14px">
        <section class="panel">
            <ul class="list">
                <li><span>Amount</span><b><x-aed :fils="$payment->amount" /> AED</b></li>
                <li><span>Paid from</span><span>{{ $payment->account->label() }}</span></li>
                <li><span>How</span><span>{{ \App\Models\CustomerPayment::METHODS[$payment->method] ?? $payment->method }}</span></li>
                @if ($payment->reference)<li><span>Reference</span><span>{{ $payment->reference }}</span></li>@endif
                @if ($payment->notes)<li><span>Notes</span><span>{{ $payment->notes }}</span></li>@endif
                <li><span>Recorded by</span><span>{{ $payment->creator?->name ?? 'System' }}</span></li>
                @if ($payment->journalEntry)<li><span>In the books as</span>@can('accounting.view')<a href="{{ route('accounting.journals.show', $payment->journalEntry) }}">{{ $payment->journalEntry->number }}</a>@else<span>{{ $payment->journalEntry->number }}</span>@endcan</li>@endif
            </ul>
        </section>
        <section class="box scroll">
            <h2>Set against</h2>
            <table>
                <thead><tr><th>Bill</th><th>Date</th><th class="n">Amount</th></tr></thead>
                <tbody>
                @foreach ($payment->allocations as $a)
                    <tr><td><a href="{{ route('purchases.bills.show', $a->document) }}">{{ $a->document->number }}</a></td><td class="note">{{ $a->document->issue_date->format('j M Y') }}</td><td class="n"><x-aed :fils="$a->amount" /></td></tr>
                @endforeach
                </tbody>
            </table>
        </section>
    </div>

    @can('payments.make')
        @if ($payment->status === 'posted')
            <form method="POST" action="{{ route('purchases.payments.reverse', $payment) }}" class="box" style="max-width:640px" onsubmit="return confirm('Reverse this payment? The bills it paid become unpaid again.')">
                @csrf
                <h2>Reverse this payment</h2>
                <p class="note" style="margin-top:0">For a payment that bounced or was recorded by mistake. The books keep both entries.</p>
                <div class="grid g2">
                    <x-field name="reverse_date" label="Date" type="date" :value="max($payment->payment_date->toDateString(), $today)" required />
                    <x-field name="reason" label="Reason" required />
                </div>
                @error('entry_date')<p class="error">{{ $message }}</p>@enderror
                @error('payment')<p class="error">{{ $message }}</p>@enderror
                <button class="btn danger" type="submit" style="margin-top:10px">Reverse payment</button>
            </form>
        @endif
    @endcan
</x-app-layout>
