@php
    $tabs = [
        ['accounting.overview', 'Overview', 'accounting.overview'],
        ['accounting.journals.index', 'Journal entries', 'accounting.journals.*'],
        ['accounting.accounts.index', 'Chart of accounts', 'accounting.accounts.*'],
        ['accounting.reports.profit-and-loss', 'Profit & loss', 'accounting.reports.profit-and-loss'],
        ['accounting.reports.balance-sheet', 'Balance sheet', 'accounting.reports.balance-sheet'],
        ['accounting.reports.trial-balance', 'Trial balance', 'accounting.reports.trial-balance'],
        ['accounting.vat.index', 'VAT return', 'accounting.vat.*'],
        ['accounting.settings', 'Settings', 'accounting.settings*'],
    ];
@endphp
<nav class="tabs" aria-label="Accounting">
    @foreach ($tabs as [$route, $label, $pattern])
        <a href="{{ route($route) }}" class="{{ request()->routeIs($pattern) ? 'on' : '' }}" @if (request()->routeIs($pattern)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
