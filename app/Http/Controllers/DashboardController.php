<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Department;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $company = Company::current();

        $setup = [
            ['label' => 'Company details, TRN and WPS IDs', 'done' => $company->missingSetup() === [], 'route' => 'admin.company.edit', 'can' => 'company.view'],
            ['label' => 'Departments added', 'done' => Department::exists(), 'route' => 'admin.departments.index', 'can' => 'users.view'],
            ['label' => 'Staff logins created', 'done' => User::count() > 1, 'route' => 'admin.users.index', 'can' => 'users.view'],
            ['label' => 'Roles checked', 'done' => AuditLog::where('auditable_type', 'Role')->exists(), 'route' => 'admin.roles.index', 'can' => 'roles.view'],
        ];

        $modules = collect(config('erp.modules'))->sortBy('phase');

        return view('dashboard', [
            'company' => $company,
            'kpis' => [
                ['label' => 'Active users', 'value' => User::active()->count(), 'note' => User::where('is_active', false)->count().' switched off'],
                ['label' => 'Departments', 'value' => Department::count(), 'note' => 'Used for approvals'],
                ['label' => 'Roles', 'value' => Role::count(), 'note' => 'Director, Finance, HR and more'],
                ['label' => 'Changes logged', 'value' => AuditLog::count(), 'note' => 'Last 30 days: '.AuditLog::where('created_at', '>=', now()->subDays(30))->count()],
            ],
            'setup' => $setup,
            'modules' => $modules,
            'activity' => $request->user()->can('audit.view')
                ? AuditLog::with('user')->latest('id')->limit(6)->get()
                : collect(),
        ]);
    }
}
