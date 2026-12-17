<x-app-layout title="Journal entries">
    <div class="top">
        <div><h1>Journal entries</h1><div class="note">Drafts don't touch the books until they're posted. Posted entries are reversed, never edited.</div></div>
        @can('accounting.post')<a class="btn" href="{{ route('accounting.journals.create') }}">New journal entry</a>@endcan
    </div>
    <x-accounting-tabs />

    <form method="GET" class="panel row" style="margin-bottom:14px">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search number, reference or memo" aria-label="Search" style="flex:2 1 240px">
        <select name="status" aria-label="Status" style="flex:1 1 150px">
            <option value="">All</option>
            @foreach (['draft' => 'Drafts', 'posted' => 'Posted', 'reversed' => 'Reversed'] as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach
        </select>
        <button class="btn ghost" type="submit">Filter</button>
    </form>

    <section class="box scroll">
        <table>
            <thead><tr><th>Date</th><th>Number</th><th>Reference</th><th>Memo</th><th>Status</th><th class="n">Amount (AED)</th></tr></thead>
            <tbody>
            @forelse ($entries as $e)
                <tr class="{{ $e->status === 'reversed' ? 'muted-row' : '' }}">
                    <td class="note nw">{{ $e->entry_date->format('j M Y') }}</td>
                    <td><a href="{{ route('accounting.journals.show', $e) }}"><b>{{ $e->displayNumber() }}</b></a></td>
                    <td>{{ $e->reference }}</td>
                    <td>{{ Str::limit($e->memo, 50) }}</td>
                    <td><span class="tag {{ ['posted' => 'ok', 'draft' => '', 'reversed' => 'dark'][$e->status] }}">{{ ucfirst($e->status) }}</span></td>
                    <td class="n"><x-aed :fils="$e->totalDebit()" /></td>
                </tr>
            @empty
                <tr><td colspan="6" class="note">No entries match.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:12px">{{ $entries->links() }}</div>
    </section>
</x-app-layout>
