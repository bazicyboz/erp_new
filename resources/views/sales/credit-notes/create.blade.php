<x-app-layout :title="'Credit note for '.$invoice->number">
    <div class="top">
        <div><h1>Credit note for {{ $invoice->number }}</h1>
        <div class="note">{{ $invoice->customer->name }} · still owed <x-aed :fils="$invoice->balance()" /> AED. Enter how much of each line to credit. The VAT on it comes off the VAT return.</div></div>
    </div>
    <x-sales-tabs />

    @if ($errors->any())
        <div class="flash bad" role="alert">@foreach (collect($errors->all())->unique()->take(5) as $msg)<div>{{ $msg }}</div>@endforeach</div>
    @endif

    <form method="POST" action="{{ route('sales.invoices.credit.store', $invoice) }}" onsubmit="return confirm('Issue this credit note? It gets the next number and is posted to the books.')">
        @csrf
        <section class="box scroll" style="margin-bottom:14px">
            <table class="lines">
                <thead><tr><th>Description</th><th class="n">Invoiced qty</th><th class="n">Unit price</th><th>VAT</th><th class="n" style="width:140px">Qty to credit</th></tr></thead>
                <tbody>
                @foreach ($invoice->lines as $i => $l)
                    <tr>
                        <td>{{ $l->description }}<input type="hidden" name="credit[{{ $i }}][line_id]" value="{{ $l->id }}"></td>
                        <td class="n">{{ $l->quantityText() }}</td>
                        <td class="n"><x-aed :fils="$l->unit_price" /></td>
                        <td class="note">{{ $l->taxCode ? $l->taxCode->code.' · '.$l->taxCode->ratePercent() : 'No VAT' }}</td>
                        <td><input type="text" inputmode="decimal" class="amt" name="credit[{{ $i }}][quantity]" value="{{ old("credit.$i.quantity") }}" aria-label="Quantity to credit on {{ $l->description }}" placeholder="0"></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="note" style="margin:8px 0 0">To credit part of a single-quantity line, use a fraction: 0.5 credits half of it.</p>
        </section>
        <div class="box grid g2" style="margin-bottom:14px">
            <x-field name="credit_date" label="Credit note date" type="date" :value="max($invoice->issue_date->toDateString(), $today)" required />
            <x-field name="reason" label="Reason, printed on the credit note" required />
        </div>
        <div class="row">
            <button class="btn" type="submit">Issue credit note</button>
            <a class="btn ghost" href="{{ route('sales.invoices.show', $invoice) }}">Cancel</a>
        </div>
    </form>
</x-app-layout>
