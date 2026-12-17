<x-app-layout :title="$entry->displayNumber()">
    <div class="top">
        <div>
            <h1>{{ $entry->displayNumber() }} <span class="tag {{ ['posted' => 'ok', 'draft' => '', 'reversed' => 'dark'][$entry->status] }}" style="vertical-align:middle">{{ ucfirst($entry->status) }}</span></h1>
            <div class="note">{{ $entry->entry_date->format('j F Y') }}{{ $entry->reference ? ' · Ref '.$entry->reference : '' }}</div>
        </div>
        @can('accounting.post')
            <div class="row">
                @if ($entry->isDraft())
                    <a class="btn ghost" href="{{ route('accounting.journals.edit', $entry) }}">Edit draft</a>
                    <form method="POST" action="{{ route('accounting.journals.destroy', $entry) }}" onsubmit="return confirm('Delete this draft?')">@csrf @method('DELETE')<button class="btn danger" type="submit">Delete draft</button></form>
                    <form method="POST" action="{{ route('accounting.journals.post', $entry) }}">@csrf<button class="btn" type="submit">Post to the books</button></form>
                @endif
            </div>
        @endcan
    </div>
    <x-accounting-tabs />

    @if ($entry->memo)<p style="margin-top:0">{{ $entry->memo }}</p>@endif
    @if ($entry->reversalOf)<p class="note">This entry reverses <a href="{{ route('accounting.journals.show', $entry->reversalOf) }}">{{ $entry->reversalOf->number }}</a>.</p>@endif
    @if ($entry->reversedBy)<p class="note">Reversed by <a href="{{ route('accounting.journals.show', $entry->reversedBy) }}">{{ $entry->reversedBy->number }}</a> on {{ $entry->reversedBy->entry_date->format('j M Y') }}.</p>@endif

    <section class="box scroll" style="margin-bottom:14px">
        <table>
            <thead><tr><th>#</th><th>Account</th><th>Details</th><th>VAT</th><th class="n">Debit</th><th class="n">Credit</th></tr></thead>
            <tbody>
            @foreach ($entry->lines as $l)
                <tr class="{{ $l->isVatLine() ? 'muted-row' : '' }}">
                    <td class="note">{{ $l->line_no }}</td>
                    <td class="{{ $l->isVatLine() ? 'ind' : '' }}"><a href="{{ route('accounting.accounts.show', $l->account) }}">{{ $l->account->label() }}</a></td>
                    <td>{{ $l->description }}</td>
                    <td class="note">{{ $l->taxCode?->code }}{{ $l->emirate ? ' · '.$l->emirate : '' }}{{ $l->tax_amount ? ' · VAT '.\App\Support\Money::format($l->tax_amount) : '' }}</td>
                    <td class="n"><x-aed :fils="$l->debit" :blank-zero="true" /></td>
                    <td class="n"><x-aed :fils="$l->credit" :blank-zero="true" /></td>
                </tr>
            @endforeach
                <tr class="sum"><td colspan="4">Total</td><td class="n"><x-aed :fils="$entry->totalDebit()" /></td><td class="n"><x-aed :fils="$entry->totalCredit()" /></td></tr>
            </tbody>
        </table>
    </section>

    <div class="grid g2">
        <section class="panel">
            <ul class="list">
                <li><span>Created by</span><span>{{ $entry->creator?->name ?? 'System' }}, {{ $entry->created_at->timezone($company->timezone)->format('j M Y H:i') }}</span></li>
                @if ($entry->posted_at)<li><span>Posted by</span><span>{{ $entry->poster?->name ?? 'System' }}, {{ $entry->posted_at->timezone($company->timezone)->format('j M Y H:i') }}</span></li>@endif
                @if ($entry->source_type)<li><span>Made by the app from</span><span>{{ class_basename($entry->source_type) === 'VatReturn' ? 'VAT return' : class_basename($entry->source_type) }}</span></li>@endif
            </ul>
        </section>
        @can('accounting.post')
            @if ($entry->status === 'posted' && ! $entry->reversal_of_id)
                <form method="POST" action="{{ route('accounting.journals.reverse', $entry) }}" class="box" onsubmit="return confirm('Post a reversing entry?')">
                    @csrf
                    <h2>Reverse this entry</h2>
                    <p class="note" style="margin-top:0">Posts a new entry with the debits and credits swapped, so the books show both the mistake and the fix.</p>
                    <div class="grid g2">
                        <x-field name="reverse_date" label="Date of the reversal" type="date" :value="max($entry->entry_date->toDateString(), now($company->timezone)->toDateString())" required />
                        <x-field name="reason" label="Reason (optional)" />
                    </div>
                    @error('entry_date')<p class="error">{{ $message }}</p>@enderror
                    <button class="btn ghost" type="submit" style="margin-top:12px">Reverse entry</button>
                </form>
            @endif
        @endcan
    </div>
</x-app-layout>
