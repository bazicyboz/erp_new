<x-app-layout :title="'Bill hours for '.$project->name">
    <div class="top"><div><h1>Bill approved hours</h1><div class="note">{{ $project->code }} · {{ $project->name }} · {{ $project->customer?->name }}</div></div></div>
    <x-projects-tabs />

    <form method="GET" class="panel row" style="margin-bottom:14px;align-items:end">
        <label class="field" style="flex:0 1 220px"><span>Hours worked up to</span><input type="date" name="up_to" value="{{ $upTo }}"></label>
        <button class="btn ghost" type="submit">Show</button>
        <span class="note">Leave the date empty to bill every approved hour.</span>
    </form>

    <section class="box scroll" style="max-width:960px">
        <table>
            <thead><tr><th>Invoice line</th><th>Dates</th><th class="n">Hours</th><th class="n">Rate</th><th class="n">Amount</th></tr></thead>
            <tbody>
            @forelse ($lines as $line)
                <tr><td>{{ $line['description'] }}</td><td class="note nw">{{ $line['from']->format('j M') }} to {{ $line['to']->format('j M') }}</td>
                    <td class="n">{{ \App\Support\Hours::format($line['minutes']) }}</td><td class="n"><x-aed :fils="$line['rate']" /></td><td class="n"><x-aed :fils="$line['amount']" /></td></tr>
            @empty
                <tr><td colspan="5" class="note">No approved, unbilled hours{{ $upTo ? ' up to that date' : '' }}.</td></tr>
            @endforelse
            @if ($lines->isNotEmpty())
                <tr class="sum"><td colspan="2">Before VAT</td><td class="n">{{ \App\Support\Hours::format($lines->sum('minutes')) }}</td><td></td><td class="n"><x-aed :fils="$lines->sum('amount')" /></td></tr>
            @endif
            </tbody>
        </table>
        @error('bill')<p class="error">{{ $message }}</p>@enderror
        @if ($lines->isNotEmpty())
            <form method="POST" action="{{ route('projects.bill.store', $project) }}" class="row" style="margin-top:14px">
                @csrf
                <input type="hidden" name="up_to" value="{{ $upTo }}">
                <button class="btn" type="submit">Make a draft invoice</button>
                <span class="note">You can check and change the draft before issuing it. Deleting the draft makes these hours billable again.</span>
            </form>
        @endif
    </section>
</x-app-layout>
