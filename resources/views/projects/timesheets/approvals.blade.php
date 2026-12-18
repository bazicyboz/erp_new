<x-app-layout title="Timesheet approvals">
    <div class="top"><div><h1>Timesheet approvals</h1><div class="note">Approved hours count toward project cost and can be billed</div></div></div>
    <x-projects-tabs />

    <section class="box scroll" style="margin-bottom:14px">
        <h2>Waiting for you</h2>
        <table>
            <thead><tr><th>Person</th><th>Week</th><th>Sent</th><th class="n">Hours</th><th></th></tr></thead>
            <tbody>
            @forelse ($waiting as $s)
                <tr>
                    <td><b>{{ $s->user->name }}</b><div class="note">{{ $s->user->job_title }}</div></td>
                    <td class="nw">{{ $s->weekLabel() }}</td>
                    <td class="note nw">{{ $s->submitted_at?->format('j M, H:i') }}</td>
                    <td class="n">{{ \App\Support\Hours::format($s->total_minutes) }}</td>
                    <td class="n"><div class="row" style="justify-content:flex-end">
                        <a class="btn ghost" href="{{ route('projects.timesheets.show', $s) }}">Open</a>
                        <form method="POST" action="{{ route('projects.timesheets.approve', $s) }}">@csrf<button class="btn" type="submit">Approve</button></form>
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="5" class="note">Nothing waits for approval.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>

    <section class="box scroll">
        <h2>Reviewed in the last 30 days</h2>
        <table>
            <thead><tr><th>Person</th><th>Week</th><th>Result</th><th>By</th><th class="n">Hours</th></tr></thead>
            <tbody>
            @forelse ($reviewed as $s)
                @php([$l, $t] = $s->statusLabel())
                <tr><td><a href="{{ route('projects.timesheets.show', $s) }}">{{ $s->user->name }}</a></td><td class="nw">{{ $s->weekLabel() }}</td>
                    <td><span class="tag {{ $t }}">{{ $l }}</span></td><td class="note">{{ $s->reviewer?->name }}, {{ $s->reviewed_at?->format('j M') }}</td>
                    <td class="n">{{ \App\Support\Hours::format($s->total_minutes) }}</td></tr>
            @empty
                <tr><td colspan="5" class="note">Nothing reviewed yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
</x-app-layout>
