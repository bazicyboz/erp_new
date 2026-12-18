@php
    [$statusText, $tone] = $doc->statusLabel();
    $today = now($company->timezone)->toDateString();
@endphp
<x-app-layout :title="$doc->displayNumber()">
    <div class="top">
        <div>
            <h1>{{ $doc->displayNumber() }} <span class="tag {{ $tone }}" style="vertical-align:middle">{{ $statusText }}</span></h1>
            <div class="note">{{ $doc->typeLabel() }} for <a href="{{ route('sales.customers.show', $doc->customer) }}">{{ $doc->customer->name }}</a> · {{ $doc->issue_date->format('j F Y') }}
                @if ($doc->due_date) · due {{ $doc->due_date->format('j M Y') }}@endif
                @if ($doc->valid_until) · valid until {{ $doc->valid_until->format('j M Y') }}@endif
                @if ($doc->reference) · {{ $doc->type === 'credit_note' ? 'for' : 'ref' }} {{ $doc->reference }}@endif
                @if ($doc->project) · project @can('projects.view')<a href="{{ route('projects.show', $doc->project) }}">{{ $doc->project->code }}</a>@else{{ $doc->project->code }}@endcan @endif</div>
        </div>
        <div class="row">
            @if (! $doc->isDraft() || $doc->type === 'quotation')
                <a class="btn ghost" href="{{ route($routes.'.print', $doc) }}" target="_blank" rel="noopener">Print or save as PDF</a>
            @endif
            @can('invoices.create')
                @if ($doc->isEditable())
                    <a class="btn ghost" href="{{ route($routes.'.edit', $doc) }}">Edit</a>
                @endif
                @if ($doc->isDraft() && $doc->type !== 'credit_note')
                    <form method="POST" action="{{ route($routes.'.destroy', $doc) }}" onsubmit="return confirm('Delete this draft?')">@csrf @method('DELETE')<button class="btn danger" type="submit">Delete draft</button></form>
                @endif
                @if ($doc->type === 'invoice' && $doc->isDraft())
                    <form method="POST" action="{{ route('sales.invoices.issue', $doc) }}" onsubmit="return confirm('Issue this invoice? It gets the next number and is posted to the books. After that it can only be voided or credited.')">@csrf<button class="btn" type="submit">Issue invoice</button></form>
                @endif
                @if ($doc->type === 'quotation' && ! in_array($doc->status, ['invoiced', 'declined']))
                    <form method="POST" action="{{ route('sales.quotations.convert', $doc) }}">@csrf<button class="btn" type="submit">Make an invoice</button></form>
                @endif
            @endcan
            @can('payments.receive')
                @if ($doc->type === 'invoice' && $doc->status === 'issued' && $doc->balance() > 0)
                    <a class="btn" href="{{ route('sales.payments.create', ['invoice' => $doc->id]) }}">Record a payment</a>
                @endif
            @endcan
        </div>
    </div>
    <x-sales-tabs />

    @if ($doc->status === 'void')
        <div class="warn">Voided on {{ $doc->voided_at->format('j M Y') }}: {{ $doc->void_reason }}. Its entry in the books was reversed, so it counts for nothing.</div>
    @endif
    @if ($doc->related)
        <p class="note" style="margin-top:0">
            @if ($doc->type === 'credit_note') Credits invoice <a href="{{ route('sales.invoices.show', $doc->related) }}">{{ $doc->related->number }}</a>.
            @else Made from quotation <a href="{{ route('sales.quotations.show', $doc->related) }}">{{ $doc->related->number }}</a>. @endif
        </p>
    @endif

    <section class="box scroll" style="margin-bottom:14px">
        <table>
            <thead><tr><th>Description</th><th class="n">Qty</th><th class="n">Unit price</th><th>Income account</th><th>VAT</th><th class="n">Amount</th><th class="n">VAT</th></tr></thead>
            <tbody>
            @foreach ($doc->lines as $l)
                <tr>
                    <td>{{ $l->description }}</td>
                    <td class="n">{{ $l->quantityText() }}</td>
                    <td class="n"><x-aed :fils="$l->unit_price" /></td>
                    <td class="note">{{ $l->account->label() }}</td>
                    <td class="note">{{ $l->taxCode ? $l->taxCode->code.' · '.$l->taxCode->ratePercent() : 'No VAT' }}</td>
                    <td class="n"><x-aed :fils="$l->net" /></td>
                    <td class="n"><x-aed :fils="$l->vat" :blank-zero="true" /></td>
                </tr>
            @endforeach
                <tr class="sub"><td colspan="5">Before VAT</td><td class="n"><x-aed :fils="$doc->subtotal" /></td><td></td></tr>
                <tr class="sub"><td colspan="5">VAT{{ $doc->emirate ? ' (place of supply: '.$doc->emirate.')' : '' }}</td><td></td><td class="n"><x-aed :fils="$doc->vat_total" /></td></tr>
                <tr class="sum"><td colspan="5">Total AED</td><td class="n" colspan="2"><x-aed :fils="$doc->total" /></td></tr>
                @if ($doc->type === 'invoice' && $doc->status === 'issued')
                    @if ($doc->amount_credited)<tr><td colspan="5">Credit notes</td><td class="n" colspan="2">-<x-aed :fils="$doc->amount_credited" /></td></tr>@endif
                    @if ($doc->amount_paid)<tr><td colspan="5">Paid</td><td class="n" colspan="2">-<x-aed :fils="$doc->amount_paid" /></td></tr>@endif
                    <tr class="sum"><td colspan="5">Still owed</td><td class="n {{ $doc->isOverdue() ? 'dn' : '' }}" colspan="2"><x-aed :fils="$doc->balance()" /></td></tr>
                @endif
            </tbody>
        </table>
        @if ($doc->notes)<p style="margin-bottom:0"><span class="note">{{ $doc->type === 'credit_note' ? 'Reason' : 'Notes' }}:</span> {{ $doc->notes }}</p>@endif
    </section>

    <div class="grid g2">
        <section class="panel">
            <ul class="list">
                <li><span>Created by</span><span>{{ $doc->creator?->name ?? 'System' }}, {{ $doc->created_at->timezone($company->timezone)->format('j M Y H:i') }}</span></li>
                @if ($doc->issued_at)<li><span>Issued</span><span>{{ $doc->issued_at->timezone($company->timezone)->format('j M Y H:i') }}</span></li>@endif
                @if ($doc->journalEntry)<li><span>In the books as</span>@can('accounting.view')<a href="{{ route('accounting.journals.show', $doc->journalEntry) }}">{{ $doc->journalEntry->number }}</a>@else<span>{{ $doc->journalEntry->number }}</span>@endcan</li>@endif
                @if ($doc->type === 'invoice' && $doc->status === 'issued')
                    <li><span>Sent to the customer</span>
                        <span class="row">{{ $doc->sent_at ? $doc->sent_at->timezone($company->timezone)->format('j M Y') : 'Not yet' }}
                        @can('invoices.create')<form method="POST" action="{{ route('sales.invoices.sent', $doc) }}">@csrf<button class="btn small ghost" type="submit">{{ $doc->sent_at ? 'Undo' : 'Mark as sent' }}</button></form>@endcan</span></li>
                @endif
                @foreach ($doc->allocations as $a)
                    <li><span>Payment {{ $a->payment->payment_date->format('j M Y') }}{{ $a->payment->status === 'reversed' ? ' (reversed)' : '' }}</span><a href="{{ route('sales.payments.show', $a->payment) }}">{{ $a->payment->number }} · <x-aed :fils="$a->amount" /></a></li>
                @endforeach
                @foreach ($doc->creditNotes as $cn)
                    <li><span>Credit note {{ $cn->issue_date->format('j M Y') }}</span><a href="{{ route('sales.credit-notes.show', $cn) }}">{{ $cn->number }} · <x-aed :fils="$cn->total" /></a></li>
                @endforeach
            </ul>
            @if ($doc->type === 'quotation' && $doc->status !== 'invoiced')
                @can('invoices.create')
                    <form method="POST" action="{{ route('sales.quotations.status', $doc) }}" class="row" style="margin-top:12px">
                        @csrf
                        <span class="note">Mark as</span>
                        @foreach (['sent' => 'Sent', 'accepted' => 'Accepted', 'declined' => 'Declined'] as $k => $l)
                            @if ($doc->status !== $k)<button class="btn small ghost" name="status" value="{{ $k }}">{{ $l }}</button>@endif
                        @endforeach
                    </form>
                @endcan
            @endif
        </section>

        @can('invoices.void')
            @if ($doc->type === 'invoice' && $doc->status === 'issued')
                <div class="box">
                    @if ($doc->balance() > 0)
                        <h2>Correct this invoice</h2>
                        <p class="note" style="margin-top:0">An issued invoice isn't edited. Raise a credit note for the part that was wrong, then a new invoice if needed.</p>
                        <a class="btn ghost" href="{{ route('sales.invoices.credit', $doc) }}">Raise a credit note</a>
                    @endif
                    @if ($doc->amount_paid === 0 && $doc->amount_credited === 0)
                        <form method="POST" action="{{ route('sales.invoices.void', $doc) }}" onsubmit="return confirm('Void this invoice? Its entry in the books is reversed. The number stays used.')" style="margin-top:16px">
                            @csrf
                            <h2>Void it instead</h2>
                            <p class="note" style="margin-top:0">For an invoice issued by mistake and never sent. The number stays used, and the books show both entries.</p>
                            <div class="grid g2">
                                <x-field name="void_date" label="Date" type="date" :value="max($doc->issue_date->toDateString(), $today)" required />
                                <x-field name="reason" label="Reason" required />
                            </div>
                            @error('entry_date')<p class="error">{{ $message }}</p>@enderror
                            <button class="btn danger" type="submit" style="margin-top:10px">Void invoice</button>
                        </form>
                    @endif
                </div>
            @endif
        @endcan
    </div>
</x-app-layout>
