<x-app-layout title="Hours report">
    <div class="top"><div><h1>Hours report</h1><div class="note">{{ $month->format('F Y') }} · {{ $approvedOnly ? 'approved hours only' : 'sent and approved hours' }}</div></div></div>
    <x-projects-tabs />

    <form method="GET" class="panel row" style="margin-bottom:14px">
        <select name="month" aria-label="Month">
            @foreach ($months as $m)<option value="{{ $m->format('Y-m') }}" @selected($m->format('Y-m') === $month->format('Y-m'))>{{ $m->format('F Y') }}</option>@endforeach
        </select>
        <label class="check"><input type="checkbox" name="approved" value="1" @checked($approvedOnly)> Approved only</label>
        <button class="btn ghost" type="submit">Show</button>
    </form>

    <section class="box scroll">
        <table class="matrix">
            <thead><tr><th>Person</th>@foreach ($projects as $p)<th class="n" title="{{ $p->name }}">{{ $p->code }}<div class="note">{{ Str::limit($p->name, 16) }}</div></th>@endforeach<th class="n">Total</th><th class="n">Billable</th></tr></thead>
            <tbody>
            @forelse ($people as $u)
                @php($row = $cells[$u->id] ?? [])
                <tr><td class="nw">{{ $u->name }}</td>
                    @foreach ($projects as $p)<td class="n">{{ \App\Support\Hours::format($row[$p->id] ?? 0, true) }}</td>@endforeach
                    <td class="n"><b>{{ \App\Support\Hours::format(array_sum($row)) }}</b></td>
                    <td class="n">{{ array_sum($row) ? round(($billable[$u->id] ?? 0) * 100 / array_sum($row)).'%' : '' }}</td></tr>
            @empty
                <tr><td colspan="3" class="note">No hours for this month.</td></tr>
            @endforelse
            @if ($people->isNotEmpty())
                <tr class="sum"><td>Total</td>
                    @foreach ($projects as $p)<td class="n">{{ \App\Support\Hours::format(collect($cells)->sum(fn ($r) => $r[$p->id] ?? 0)) }}</td>@endforeach
                    <td class="n">{{ \App\Support\Hours::format(collect($cells)->sum(fn ($r) => array_sum($r))) }}</td>
                    <td class="n">{{ round($billable->sum() * 100 / max(1, collect($cells)->sum(fn ($r) => array_sum($r)))) }}%</td></tr>
            @endif
            </tbody>
        </table>
    </section>
</x-app-layout>
