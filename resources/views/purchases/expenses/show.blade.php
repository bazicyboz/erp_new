@php
    [$statusText, $tone] = $claim->statusLabel();
    $own = $claim->user_id === auth()->id();
@endphp
<x-app-layout :title="$claim->displayNumber()">
    <div class="top">
        <div>
            <h1>{{ $claim->displayNumber() }} <span class="tag {{ $tone }}" style="vertical-align:middle">{{ $statusText }}</span></h1>
            <div class="note">{{ $claim->title }} · {{ $claim->user->name }}
                @if ($claim->submitted_at) · sent {{ $claim->submitted_at->timezone($company->timezone)->format('j M Y') }}@endif
                @if ($claim->project) · project {{ $claim->project->code }}@endif</div>
        </div>
        <div class="row">
            @if ($own && $claim->isEditable())
                <a class="btn ghost" href="{{ route('purchases.expenses.edit', $claim) }}">Edit</a>
                @if ($claim->status === 'draft' && ! $claim->number)
                    <form method="POST" action="{{ route('purchases.expenses.destroy', $claim) }}" onsubmit="return confirm('Delete this claim and its receipts?')">@csrf @method('DELETE')<button class="btn danger" type="submit">Delete</button></form>
                @endif
                <form method="POST" action="{{ route('purchases.expenses.submit', $claim) }}">@csrf<button class="btn" type="submit">Send for approval</button></form>
            @endif
            @if ($own && $claim->status === 'submitted')
                <form method="POST" action="{{ route('purchases.expenses.recall', $claim) }}">@csrf<button class="btn ghost" type="submit">Take it back to change</button></form>
            @endif
        </div>
    </div>
    <x-purchases-tabs />

    @if ($claim->status === 'rejected' && $claim->review_note)
        <div class="warn">Sent back by {{ $claim->reviewer?->name }}: {{ $claim->review_note }}</div>
    @endif

    <section class="box scroll" style="margin-bottom:14px">
        <table>
            <thead><tr><th>Date</th><th>Where</th><th>What</th><th>Type</th><th>VAT</th><th class="n">Total paid</th><th class="n">of which VAT</th><th>Receipt</th></tr></thead>
            <tbody>
            @foreach ($claim->lines as $l)
                <tr>
                    <td class="note nw">{{ $l->expense_date->format('j M Y') }}</td>
                    <td>{{ $l->merchant }}</td>
                    <td>{{ $l->description }}</td>
                    <td class="note">{{ $l->account->name }}</td>
                    <td class="note">{{ $l->taxCode ? $l->taxCode->code : 'No VAT' }}</td>
                    <td class="n"><x-aed :fils="$l->amount" /></td>
                    <td class="n"><x-aed :fils="$l->vat" :blank-zero="true" /></td>
                    <td>@if ($l->receipt_path)<a href="{{ route('purchases.expenses.receipt', [$claim, $l]) }}" target="_blank" rel="noopener">{{ \Illuminate\Support\Str::limit($l->receipt_name ?? 'Receipt', 28) }}</a>@else<span class="note">None</span>@endif</td>
                </tr>
            @endforeach
                <tr class="sub"><td colspan="5">VAT we can reclaim</td><td></td><td class="n"><x-aed :fils="$claim->vat_total" /></td><td></td></tr>
                <tr class="sum"><td colspan="5">To pay back AED</td><td class="n"><x-aed :fils="$claim->total" /></td><td colspan="2"></td></tr>
            </tbody>
        </table>
    </section>

    <div class="grid g2">
        <section class="panel">
            <ul class="list">
                <li><span>Claimed by</span><span>{{ $claim->user->name }}</span></li>
                @if ($claim->reviewed_at)<li><span>{{ $claim->status === 'rejected' ? 'Sent back' : 'Approved' }}</span><span>{{ $claim->reviewer?->name }}, {{ $claim->reviewed_at->timezone($company->timezone)->format('j M Y H:i') }}</span></li>@endif
                @if ($claim->journalEntry)<li><span>In the books as</span>@can('accounting.view')<a href="{{ route('accounting.journals.show', $claim->journalEntry) }}">{{ $claim->journalEntry->number }}</a>@else<span>{{ $claim->journalEntry->number }}</span>@endcan</li>@endif
                @if ($claim->paid_on)
                    <li><span>Paid</span><span>{{ $claim->paid_on->format('j M Y') }} from {{ $claim->paymentAccount?->name }}{{ $claim->payment_reference ? ' · '.$claim->payment_reference : '' }}</span></li>
                    @if ($claim->paymentEntry)<li><span>Payment in the books</span>@can('accounting.view')<a href="{{ route('accounting.journals.show', $claim->paymentEntry) }}">{{ $claim->paymentEntry->number }}</a>@else<span>{{ $claim->paymentEntry->number }}</span>@endcan</li>@endif
                @endif
            </ul>
        </section>
        @if ($canReview && $claim->status === 'submitted')
            <div class="box">
                <h2>Approve this claim</h2>
                <p class="note" style="margin-top:0">Approving posts it to the books and puts it on the list to pay.</p>
                <form method="POST" action="{{ route('purchases.expenses.approve', $claim) }}">@csrf<button class="btn" type="submit">Approve</button></form>
                <form method="POST" action="{{ route('purchases.expenses.reject', $claim) }}" style="margin-top:12px">
                    @csrf
                    <x-field name="review_note" label="Or send it back, saying why" />
                    <button class="btn ghost" type="submit" style="margin-top:8px">Send back</button>
                </form>
            </div>
        @endif
    </div>
</x-app-layout>
