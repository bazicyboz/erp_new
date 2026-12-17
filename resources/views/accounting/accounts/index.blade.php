<x-app-layout title="Chart of accounts">
    <div class="top">
        <div><h1>Chart of accounts</h1><div class="note">Balances as of today, in AED</div></div>
        <div class="row">
            @if ($inactive)<a class="btn ghost" href="{{ request()->boolean('all') ? route('accounting.accounts.index') : route('accounting.accounts.index', ['all' => 1]) }}">{{ request()->boolean('all') ? 'Hide' : 'Show' }} {{ $inactive }} switched off</a>@endif
            @can('accounting.post')<a class="btn" href="{{ route('accounting.accounts.create') }}">Add account</a>@endcan
        </div>
    </div>
    <x-accounting-tabs />

    <section class="box scroll">
        <table>
            <thead><tr><th style="width:90px">Code</th><th>Account</th><th>Used for</th><th class="n">Balance</th><th></th></tr></thead>
            <tbody>
            @foreach (\App\Models\Account::TYPES as $type => $label)
                @continue(! isset($groups[$type]))
                <tr class="head"><td colspan="5">{{ $label }}</td></tr>
                @foreach ($groups[$type] as $a)
                    <tr class="{{ $a->is_active ? '' : 'muted-row' }}">
                        <td>{{ $a->code }}</td>
                        <td><a href="{{ route('accounting.accounts.show', $a) }}">{{ $a->name }}</a> @unless ($a->is_active)<span class="tag">Off</span>@endunless</td>
                        <td class="note">{{ $a->subtype ? \App\Models\Account::SUBTYPES[$a->subtype] : '' }}</td>
                        <td class="n"><x-aed :fils="$a->balance" :blank-zero="true" /></td>
                        <td class="n">@can('accounting.post')<a class="btn small ghost" href="{{ route('accounting.accounts.edit', $a) }}">Edit</a>@endcan</td>
                    </tr>
                @endforeach
            @endforeach
            </tbody>
        </table>
    </section>
</x-app-layout>
