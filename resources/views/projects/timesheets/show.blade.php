@php([$label, $tone] = $sheet->statusLabel())
<x-app-layout :title="$sheet->user->name.' · '.$sheet->weekLabel()">
    <div class="top"><div><h1>{{ $sheet->user->name }}</h1><div class="note">Week of {{ $sheet->weekLabel() }} · <span class="tag {{ $tone }}">{{ $label }}</span>
        @if ($sheet->reviewer) · reviewed by {{ $sheet->reviewer->name }} on {{ $sheet->reviewed_at->format('j M Y') }}@endif</div></div></div>
    <x-projects-tabs />

    @if ($sheet->review_note)<div class="warn"><b>Note:</b> {{ $sheet->review_note }}</div>@endif

    <section class="box scroll" style="margin-bottom:14px">
        <table class="matrix">
            <thead><tr><th>Project</th><th>Task</th><th>Note</th>@foreach ($days as $d)<th class="c n">{{ $d->format('D') }}<div class="note">{{ $d->format('j M') }}</div></th>@endforeach<th class="n">Total</th></tr></thead>
            <tbody>
            @forelse ($rows as $row)
                <tr><td>{{ $row['project']->code }} · {{ $row['project']->name }}</td>
                    <td>{{ $row['task']?->name ?? 'General work' }}@unless ($row['is_billable']) <span class="tag">Not billed</span>@endunless
                        @foreach ($row['billed'] as $inv)<div class="note">On {{ $inv->displayNumber() }}</div>@endforeach</td>
                    <td class="note">{{ $row['note'] }}</td>
                    @foreach ($row['minutes'] as $m)<td class="c n">{{ \App\Support\Hours::format($m, true) }}</td>@endforeach
                    <td class="n"><b>{{ \App\Support\Hours::format(array_sum($row['minutes'])) }}</b></td></tr>
            @empty
                <tr><td colspan="11" class="note">No hours this week.</td></tr>
            @endforelse
            <tr class="sum"><td colspan="3">Total hours</td>
                @foreach (range(0, 6) as $d)<td class="c n">{{ \App\Support\Hours::format($rows->sum(fn ($r) => $r['minutes'][$d]), true) }}</td>@endforeach
                <td class="n">{{ \App\Support\Hours::format($sheet->total_minutes) }}</td></tr>
            </tbody>
        </table>
    </section>

    @error('sheet')<div class="flash bad">{{ $message }}</div>@enderror
    @if ($canReview && $sheet->status === 'submitted')
        <div class="grid g2" style="max-width:960px">
            <form method="POST" action="{{ route('projects.timesheets.approve', $sheet) }}" class="box">@csrf
                <h2>Approve</h2><p class="note">The hours then count toward project cost, and billable hours can go on an invoice.</p>
                <button class="btn" type="submit">Approve this week</button></form>
            <form method="POST" action="{{ route('projects.timesheets.reject', $sheet) }}" class="box">@csrf
                <h2>Send back</h2>
                <label class="field"><span>What needs changing</span><textarea name="note" rows="2" required maxlength="500">{{ old('note') }}</textarea>@error('note')<span class="error">{{ $message }}</span>@enderror</label>
                <button class="btn ghost" type="submit" style="margin-top:8px">Send back with this note</button></form>
        </div>
    @elseif ($canReview && $sheet->status === 'approved')
        <form method="POST" action="{{ route('projects.timesheets.unapprove', $sheet) }}" class="row">@csrf
            <button class="btn ghost" type="submit">Take back the approval</button>
            <span class="note">Only while none of these hours are on an invoice.</span></form>
    @endif
</x-app-layout>
