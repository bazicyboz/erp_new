<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index(): View
    {
        $roles = Role::withCount('users')->with('permissions:id,name')->orderBy('name')->get();

        return view('admin.roles.index', [
            'roles' => $roles,
            'groups' => config('erp.permissions'),
            'protected' => config('erp.protected_role'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('roles', 'name')],
            'copy_from' => ['nullable', 'exists:roles,name'],
        ]);
        $role = Role::create(['name' => $data['name'], 'guard_name' => 'web']);
        if ($data['copy_from'] ?? null) {
            $role->syncPermissions(Role::findByName($data['copy_from'])->permissions);
        }
        AuditLog::record('created', $role, [], ['name' => $role->name], 'Role '.$role->name.' added');

        return redirect()->route('admin.roles.edit', $role)->with('status', 'Role added. Pick what it can do.');
    }

    public function edit(Role $role): View
    {
        return view('admin.roles.edit', [
            'role' => $role->load('permissions:id,name'),
            'groups' => config('erp.permissions'),
            'locked' => $role->name === config('erp.protected_role'),
        ]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        abort_if($role->name === config('erp.protected_role'), 403, 'The Director role always has every permission.');

        $data = $request->validate([
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(Permission::pluck('name'))],
        ]);
        $old = $role->permissions->pluck('name')->sort()->values()->all();
        $new = collect($data['permissions'] ?? [])->sort()->values()->all();
        $role->syncPermissions($new);

        if ($old !== $new) {
            AuditLog::record('permissions_changed', $role,
                ['removed' => array_values(array_diff($old, $new))],
                ['added' => array_values(array_diff($new, $old))],
                'Permissions changed for '.$role->name);
        }

        return redirect()->route('admin.roles.index')->with('status', 'Saved the '.$role->name.' role.');
    }

    public function destroy(Role $role): RedirectResponse
    {
        if (array_key_exists($role->name, config('erp.roles'))) {
            return back()->withErrors(['role' => 'Built-in roles can\'t be removed.']);
        }
        if ($role->users()->exists()) {
            return back()->withErrors(['role' => 'Move the people in '.$role->name.' to another role first.']);
        }
        AuditLog::record('deleted', $role, ['name' => $role->name], [], 'Role '.$role->name.' removed');
        $role->delete();

        return redirect()->route('admin.roles.index')->with('status', 'Role removed.');
    }
}
