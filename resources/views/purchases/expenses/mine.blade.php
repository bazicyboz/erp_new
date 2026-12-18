<x-app-layout title="My expense claims">
    <div class="top">
        <div><h1>My expense claims</h1><div class="note">Money you spent for work and want back. Add each receipt, then send the claim for approval.</div></div>
        <a class="btn" href="{{ route('purchases.expenses.create') }}">New claim</a>
    </div>
    <x-purchases-tabs />

    <div class="grid g2" style="margin-bottom:14px">
        <div class="box kpi"><div class="l">Approved, to be paid to you</div><div class="big"><x-aed :fils="$owed" /></div><div class="d">AED, paid with the next batch</div></div>
        <div class="box kpi"><div class="l">Waiting for approval</div><div class="big"><x-aed :fils="$waiting" /></div><div class="d">AED</div></div>
    </div>

    <section class="box scroll">
        <table>
            <thead><tr><th>Number</th><th>What for</th><th>Project</th><th>Status</th><th class="n">Total (AED)</th></tr></thead>
            <tbody>
            @forelse ($claims as $c)
                @php([$label, $tone] = $c->statusLabel())
                <tr>
                    <td class="nw"><a href="{{ route('purchases.expenses.show', $c) }}"><b>{{ $c->displayNumber() }}</b></a></td>
                    <td>{{ $c->title }}@if ($c->status === 'rejected' && $c->review_note)<div class="note">{{ $c->review_note }}</div>@endif</td>
                    <td class="note">{{ $c->project?->code }}</td>
                    <td><span class="tag {{ $tone }}">{{ $label }}</span>@if ($c->paid_on) <span class="note">{{ $c->paid_on->format('j M') }}</span>@endif</td>
                    <td class="n"><x-aed :fils="$c->total" /></td>
                </tr>
            @empty
                <tr><td colspan="5" class="note">No claims yet.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:12px">{{ $claims->links() }}</div>
    </section>
</x-app-layout>
