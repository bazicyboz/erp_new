@php($fmt = fn ($d) => rtrim(rtrim(number_format($d, 1), '0'), '.'))
<x-app-layout title="Leave to approve">
    <div class="top">
        <div><h1>Leave to approve</h1><div class="note">You can decide for the people you manage. HR can decide for anyone. Nobody approves their own.</div></div>
    </div>
    <x-hr-tabs />

    <section class="box scroll" style="margin-bottom:14px">
        <table>
            <thead><tr><th>Who</th><th>Type</th><th>Dates</th><th class="n">Days</th><th class="n">Free after</th><th></th></tr></thead>
            <tbody>
            @forelse ($pending as $row)
                @php($l = $row['leave'])
                <tr>
                    <td><b>{{ $l->employee->displayName() }}</b><div class="note">{{ $l->employee->user->department?->name }}</div></td>
                    <td>{{ $l->typeLabel() }}@if ($l->reason)<div class="note">{{ $l->reason }}</div>@endif</td>
                    <td class="nw">{{ $l->dates() }}</td>
                    <td class="n">{{ $fmt($l->days) }}</td>
                    <td class="n">@if ($row['balance'] !== null)<span class="{{ $row['balance'] - $l->days < 0 ? 'tag red' : '' }}">{{ $fmt($row['balance'] - $l->days) }}</span>@else<span class="note">n/a</span>@endif</td>
                    <td>
                        @if ($row['canDecide'])
                            <div class="row" style="gap:6px;flex-wrap:nowrap">
                                <form method="POST" action="{{ route('hr.leave.approve', $l) }}">@csrf<button class="btn small" type="submit">Approve</button></form>
                                <form method="POST" action="{{ route('hr.leave.reject', $l) }}" class="row" style="gap:6px;flex-wrap:nowrap">@csrf
                                    <input type="text" name="decision_note" placeholder="Why not?" aria-label="Reason" required style="width:130px">
                                    <button class="btn small ghost" type="submit">Decline</button>
                                </form>
                            </div>
                        @else
                            <span class="note">{{ $l->employee->user_id === auth()->id() ? 'Yours, needs someone else' : 'For their manager or HR' }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="note">No leave waits for a decision.</td></tr>
            @endforelse
            </tbody>
        </table>
        @error('decision_note')<div class="error">{{ $message }}</div>@enderror
    </section>

    <section class="box scroll">
        <h2>Who's away in the next 30 days</h2>
        <table>
            <thead><tr><th>Who</th><th>Type</th><th>Dates</th><th class="n">Days</th></tr></thead>
            <tbody>
            @forelse ($away as $l)
                <tr><td>{{ $l->employee->displayName() }}</td><td>{{ $l->typeLabel() }}</td><td class="nw">{{ $l->dates() }}@if ($l->start_date->lte($today) && $l->end_date->gte($today)) <span class="tag ok">away now</span>@endif</td><td class="n">{{ $fmt($l->days) }}</td></tr>
            @empty
                <tr><td colspan="4" class="note">Nobody has approved leave in the next 30 days.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
</x-app-layout>
