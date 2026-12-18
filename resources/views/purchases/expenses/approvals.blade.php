<x-app-layout title="Claims to approve">
    <div class="top">
        <div><h1>Claims to approve</h1><div class="note">Check each receipt before you approve. You can't approve your own claims.</div></div>
    </div>
    <x-purchases-tabs />

    <section class="box scroll" style="margin-bottom:14px">
        <table>
            <thead><tr><th>Sent</th><th>Claim</th><th>Who</th><th>What for</th><th class="n">Lines</th><th class="n">Total (AED)</th><th></th></tr></thead>
            <tbody>
            @forelse ($claims as $c)
                @php($own = $c->user_id === $user->id && ! $user->hasRole(config('erp.protected_role')))
                <tr>
                    <td class="note nw">{{ $c->submitted_at?->format('j M Y') }}</td>
                    <td class="nw"><a href="{{ route('purchases.expenses.show', $c) }}"><b>{{ $c->number }}</b></a></td>
                    <td>{{ $c->user->name }}</td>
                    <td>{{ $c->title }}@if ($c->project) <span class="note">{{ $c->project->code }}</span>@endif</td>
                    <td class="n">{{ $c->lines->count() }}</td>
                    <td class="n"><x-aed :fils="$c->total" /></td>
                    <td class="nw">@if ($own)<span class="note">Yours, needs someone else</span>@else<a class="btn small" href="{{ route('purchases.expenses.show', $c) }}">Check receipts</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7" class="note">No claims wait for approval.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>

    @if ($recent->isNotEmpty())
        <section class="box scroll">
            <h2>Recently decided</h2>
            <table>
                <thead><tr><th>Claim</th><th>Who</th><th>Decided by</th><th>Status</th><th class="n">Total</th></tr></thead>
                <tbody>
                @foreach ($recent as $c)
                    <tr><td><a href="{{ route('purchases.expenses.show', $c) }}">{{ $c->number }}</a></td><td>{{ $c->user->name }}</td><td class="note">{{ $c->reviewer?->name }}, {{ $c->reviewed_at->format('j M') }}</td><td><span class="tag {{ $c->statusLabel()[1] }}">{{ $c->statusLabel()[0] }}</span></td><td class="n"><x-aed :fils="$c->total" /></td></tr>
                @endforeach
                </tbody>
            </table>
        </section>
    @endif
</x-app-layout>
