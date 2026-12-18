@php
    $user = auth()->user();
    $tabs = [];
    if ($user->can('purchases.view')) {
        $tabs[] = ['purchases.bills.index', 'Bills', 'purchases.bills.*'];
        $tabs[] = ['purchases.orders.index', 'Purchase orders', 'purchases.orders.index|purchases.orders.show|purchases.orders.create|purchases.orders.edit'];
    }
    if ($user->can('purchases.approve')) {
        $tabs[] = ['purchases.orders.approvals', 'Orders to approve', 'purchases.orders.approvals'];
    }
    if ($user->can('purchases.view')) {
        $tabs[] = ['purchases.payments.index', 'Payments', 'purchases.payments.*'];
        $tabs[] = ['purchases.suppliers.index', 'Suppliers', 'purchases.suppliers.*'];
        $tabs[] = ['purchases.payables', 'Who we owe', 'purchases.payables'];
    }
    if ($user->can('expenses.submit')) {
        $tabs[] = ['purchases.expenses.mine', 'My expense claims', 'purchases.expenses.mine|purchases.expenses.create|purchases.expenses.edit|purchases.expenses.show'];
    }
    if ($user->can('expenses.approve')) {
        $tabs[] = ['purchases.expenses.approvals', 'Claims to approve', 'purchases.expenses.approvals'];
    }
    if ($user->can('payments.make')) {
        $tabs[] = ['purchases.expenses.to-pay', 'Claims to pay', 'purchases.expenses.to-pay'];
    }
@endphp
<nav class="tabs" aria-label="Purchases">
    @foreach ($tabs as [$route, $label, $pattern])
        @php($on = request()->routeIs(...explode('|', $pattern)))
        <a href="{{ route($route) }}" class="{{ $on ? 'on' : '' }}" @if ($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
