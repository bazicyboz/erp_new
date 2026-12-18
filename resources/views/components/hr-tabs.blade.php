@php
    $user = auth()->user();
    $tabs = [];
    if ($user->can('hr.view')) {
        $tabs[] = ['hr.staff.index', 'Staff', 'hr.staff.*'];
    }
    if ($user->canAny(['payroll.run', 'payroll.approve', 'payments.make'])) {
        $tabs[] = ['hr.payroll.index', 'Payroll', 'hr.payroll.*'];
    }
    if ($user->can('leave.request')) {
        $tabs[] = ['hr.leave.mine', 'My leave', 'hr.leave.mine'];
    }
    if ($user->can('leave.approve')) {
        $tabs[] = ['hr.leave.approvals', 'Leave to approve', 'hr.leave.approvals'];
    }
    if ($user->canAny(['leave.request', 'hr.view'])) {
        $tabs[] = ['hr.holidays.index', 'Holidays', 'hr.holidays.*'];
    }
    if ($user->employee) {
        $tabs[] = ['hr.payslips.mine', 'My payslips', 'hr.payslips.*'];
    }
@endphp
<nav class="tabs" aria-label="HR and payroll">
    @foreach ($tabs as [$route, $label, $pattern])
        @php($on = request()->routeIs(...explode('|', $pattern)))
        <a href="{{ route($route) }}" class="{{ $on ? 'on' : '' }}" @if ($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
