<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** HR lands on the staff list, payroll people on payroll, everyone else on their own leave. */
class HomeController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        return match (true) {
            $user->can('hr.view') => redirect()->route('hr.staff.index'),
            $user->canAny(['payroll.run', 'payroll.approve', 'payments.make']) => redirect()->route('hr.payroll.index'),
            $user->can('leave.request') => redirect()->route('hr.leave.mine'),
            (bool) $user->employee => redirect()->route('hr.payslips.mine'),
            default => abort(403),
        };
    }
}
