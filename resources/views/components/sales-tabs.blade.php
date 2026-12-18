@php
    $tabs = [
        ['sales.overview', 'Overview', 'sales.overview'],
        ['sales.invoices.index', 'Invoices', 'sales.invoices.*'],
        ['sales.quotations.index', 'Quotations', 'sales.quotations.*'],
        ['sales.credit-notes.index', 'Credit notes', 'sales.credit-notes.*'],
        ['sales.payments.index', 'Payments', 'sales.payments.*'],
        ['sales.customers.index', 'Customers', 'sales.customers.*'],
        ['sales.receivables', 'Who owes what', 'sales.receivables'],
    ];
@endphp
<nav class="tabs" aria-label="Sales">
    @foreach ($tabs as [$route, $label, $pattern])
        <a href="{{ route($route) }}" class="{{ request()->routeIs($pattern) ? 'on' : '' }}" @if (request()->routeIs($pattern)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
