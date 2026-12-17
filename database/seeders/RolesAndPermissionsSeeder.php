<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Syncs config/erp.php permissions and default roles. Safe to run again. */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = collect(config('erp.permissions'))->flatMap(fn ($group) => array_keys($group))->values();
        foreach ($all as $name) {
            Permission::findOrCreate($name, 'web');
        }

        foreach (config('erp.roles') as $roleName => $permissions) {
            $role = Role::findOrCreate($roleName, 'web');
            // Only fill an empty role, so later edits made on the roles screen are kept. Director always gets everything.
            if ($permissions === ['*']) {
                $role->syncPermissions($all);
            } elseif ($role->permissions()->count() === 0) {
                $role->syncPermissions($permissions);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
