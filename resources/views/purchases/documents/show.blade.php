@php
    [$statusText, $tone] = $doc->statusLabel();
    $today = now($company->timezone)->toDateString();
    $isBill = $doc->type === 'bill';
    $editRoute = $isBill ? 'purchases.bills' : 'purchases.orders';
@endphp
<x-app-layout :title="$doc->displayNumber()">
    <div class="top">
        <div>
            <h1>{{ $doc->displayNumber() }} <span class="tag {{ $tone }}" style="vertical-align:middle">{{ $statusText }}</span></h1>
            <div class="note">{{ $doc->typeLabel() }} from <a href="{{ route('purchases.suppliers.show', $doc->supplier) }}">{{ $doc->supplier->name }}</a> · {{ $doc->issue_date->format('j F Y') }}
                @if ($isBill && $doc->supplier_reference) · their invoice {{ $doc->supplier_reference }}@endif
                @if (! $isBill && $doc->supplier_reference) · their quote {{ $doc->supplier_reference }}@endif
                @if ($doc->due_date) · due {{ $doc->due_date->format('j M Y') }}@endif
                @if ($doc->expected_date) · expected {{ $doc->expected_date->format('j M Y') }}@endif
                @if ($doc->project) · project @can('projects.view')<a href="{{ route('projects.show', $doc->project) }}">{{ $doc->project->code }}</a>@else{{ $doc->project->code }}@endcan @endif</div>
        </div>
        <div class="row">
            @can('purchases.create')
                @if ($doc->isEditable())
                    <a class="btn ghost" href="{{ route($editRoute.'.edit', $doc) }}">Edit</a>
                @endif
                @if ($doc->isDraft())
                    <form method="POST" action="{{ route($editRoute.'.destroy', $doc) }}" onsubmit="return confirm('Delete this draft?')">@csrf @method('DELETE')<button class="btn danger" type="submit">Delete draft</button></form>
                @endif
                @if ($isBill && $doc->isDraft())
                    <form method="POST" action="{{ route('purchases.bills.post', $doc) }}" onsubmit="return confirm('Post this bill? It gets the next number and is posted to the books. After that it can only be voided.')">@csrf<button class="btn" type="submit">Post bill</button></form>
                @endif
                @if (! $isBill && $doc->status === 'draft')
                    <form method="POST" action="{{ route('purchases.orders.submit', $doc) }}">@csrf<button class="btn" type="submit">Send for approval</button></form>
                @endif
                @if (! $isBill && $doc->status === 'approved')
                    <form method="POST" action="{{ route('purchases.orders.bill', $doc) }}">@csrf<button class="btn" type="submit">Enter the bill</button></form>
                @endif
            @endcan
            @can('payments.make')
                @if ($isBill && $doc->status === 'posted' && $doc->balance() > 0)
                    <a class="btn" href="{{ route('purchases.payments.create', ['bill' => $doc->id]) }}">Pay this bill</a>
                @endif
            @endcan
        </div>
    </div>
    <x-purchases-tabs />

    @if ($doc->status === 'void')
        <div class="warn">Voided on {{ $doc->voided_at->format('j M Y') }}: {{ $doc->void_reason }}. Its entry in the books was reversed, so it counts for nothing.</div>
    @endif
    @if ($doc->status === 'cancelled')
        <div class="warn">Cancelled on {{ $doc->voided_at->format('j M Y') }}: {{ $doc->void_reason }}.</div>
    @endif
    @if (! $isBill && $doc->status === 'draft' && $doc->review_note)
        <div class="warn">Sent back by {{ $doc->approver?->name ?? 'an approver' }}: {{ $doc->review_note }}. Change it and send it again.</div>
    @endif
    @if (! $isBill && $doc->status === 'pending')
        <div class="warn">Waiting for approval, because it's above the limit of <x-aed :fils="$limit" /> before VAT.</div>
    @endif
    @if ($doc->related)
        <p class="note" style="margin-top:0">
            @if ($isBill) For purchase order <a href="{{ route('purchases.orders.show', $doc->related) }}">{{ $doc->related->number }}</a>. @endif
        </p>
    @endif
    @if (! $isBill && $doc->bill)
        <p class="note" style="margin-top:0">Billed as <a href="{{ route('purchases.bills.show', $doc->bill) }}">{{ $doc->bill->displayNumber() }}</a>.</p>
    @endif

    <section class="box scroll" style="margin-bottom:14px">
        <table>
            <thead><tr><th>Description</th><th class="n">Qty</th><th class="n">Unit price</th><th>Account</th><th>VAT</th><th class="n">Amount</th><th class="n">VAT</th></tr></thead>
            <tbody>
            @foreach ($doc->lines as $l)
                <tr>
                    <td>{{ $l->description }}</td>
                    <td class="n">{{ $l->quantityText() }}</td>
                    <td class="n"><x-aed :fils="$l->unit_price" /></td>
                    <td class="note">{{ $l->account->label() }}</td>
                    <td class="note">{{ $l->taxCode ? $l->taxCode->code.' · '.$l->taxCode->ratePercent() : 'No VAT' }}</td>
                    <td class="n"><x-aed :fils="$l->net" /></td>
                    <td class="n">@if ($l->isReverseCharge())<span class="note">RC</span> @endif<x-aed :fils="$l->vat" :blank-zero="true" /></td>
                </tr>
            @endforeach
                <tr class="sub"><td colspan="5">Before VAT</td><td class="n"><x-aed :fils="$doc->subtotal" /></td><td></td></tr>
                <tr class="sub"><td colspan="5">VAT charged by the supplier</td><td></td><td class="n"><x-aed :fils="$doc->vat_total" /></td></tr>
                <tr class="sum"><td colspan="5">Total AED</td><td class="n" colspan="2"><x-aed :fils="$doc->total" /></td></tr>
                @if ($isBill && $doc->status === 'posted')
                    @if ($doc->amount_paid)<tr><td colspan="5">Paid</td><td class="n" colspan="2">-<x-aed :fils="$doc->amount_paid" /></td></tr>@endif
                    <tr class="sum"><td colspan="5">Still to pay</td><td class="n {{ $doc->isOverdue() ? 'dn' : '' }}" colspan="2"><x-aed :fils="$doc->balance()" /></td></tr>
                @endif
            </tbody>
        </table>
        @if ($doc->reverse_charge_vat)
            <p class="note" style="margin-bottom:0">Reverse charge VAT of <x-aed :fils="$doc->reverse_charge_vat" /> isn't paid to the supplier. It goes on the VAT return in boxes 3 and 10, so it cancels out.</p>
        @endif
        @if ($doc->notes)<p style="margin-bottom:0"><span class="note">Notes:</span> {{ $doc->notes }}</p>@endif
    </section>

    <div class="grid g2" style="align-items:start">
        <section class="panel">
            <ul class="list">
                <li><span>Created by</span><span>{{ $doc->creator?->name ?? 'System' }}, {{ $doc->created_at->timezone($company->timezone)->format('j M Y H:i') }}</span></li>
                @if (! $isBill && $doc->approved_at)<li><span>Approved</span><span>{{ $doc->approver?->name ?? 'Within the limit' }}, {{ $doc->approved_at->timezone($company->timezone)->format('j M Y H:i') }}</span></li>@endif
                @if ($doc->posted_at)<li><span>Posted</span><span>{{ $doc->posted_at->timezone($company->timezone)->format('j M Y H:i') }}</span></li>@endif
                @if ($doc->journalEntry)<li><span>In the books as</span>@can('accounting.view')<a href="{{ route('accounting.journals.show', $doc->journalEntry) }}">{{ $doc->journalEntry->number }}</a>@else<span>{{ $doc->journalEntry->number }}</span>@endcan</li>@endif
                @foreach ($doc->allocations as $a)
                    <li><span>Payment {{ $a->payment->payment_date->format('j M Y') }}{{ $a->payment->status === 'reversed' ? ' (reversed)' : '' }}</span><a href="{{ route('purchases.payments.show', $a->payment) }}">{{ $a->payment->number }} · <x-aed :fils="$a->amount" /></a></li>
                @endforeach
            </ul>
        </section>

        <div>
            @if ($canApprove && $doc->status === 'pending')
                <div class="box" style="margin-bottom:14px">
                    <h2>Approve this order</h2>
                    <form method="POST" action="{{ route('purchases.orders.approve', $doc) }}">@csrf<button class="btn" type="submit">Approve</button></form>
                    <form method="POST" action="{{ route('purchases.orders.reject', $doc) }}" style="margin-top:12px">
                        @csrf
                        <x-field name="review_note" label="Or send it back, saying why" />
                        <button class="btn ghost" type="submit" style="margin-top:8px">Send back</button>
                    </form>
                </div>
            @endif
            @can('purchases.create')
                @if (! $isBill && in_array($doc->status, ['draft', 'pending', 'approved']))
                    <form method="POST" action="{{ route('purchases.orders.cancel', $doc) }}" class="box" onsubmit="return confirm('Cancel this order?')">
                        @csrf
                        <h2>Cancel the order</h2>
                        <x-field name="reason" label="Reason" required />
                        <button class="btn danger" type="submit" style="margin-top:10px">Cancel order</button>
                    </form>
                @endif
                @if ($isBill && $doc->status === 'posted' && $doc->amount_paid === 0)
                    <form method="POST" action="{{ route('purchases.bills.void', $doc) }}" class="box" onsubmit="return confirm('Void this bill? Its entry in the books is reversed.')">
                        @csrf
                        <h2>Void this bill</h2>
                        <p class="note" style="margin-top:0">For a bill entered by mistake or twice. For a credit from the supplier, void it and enter the corrected bill.</p>
                        <div class="grid g2">
                            <x-field name="void_date" label="Date" type="date" :value="max($doc->issue_date->toDateString(), $today)" required />
                            <x-field name="reason" label="Reason" required />
                        </div>
                        @error('entry_date')<p class="error">{{ $message }}</p>@enderror
                        <button class="btn danger" type="submit" style="margin-top:10px">Void bill</button>
                    </form>
                @endif
            @endcan
        </div>
    </div>
</x-app-layout>
