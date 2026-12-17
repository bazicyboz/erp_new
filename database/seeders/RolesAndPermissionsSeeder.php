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
        $new = [];
        foreach ($all as $name) {
            if (! Permission::where('name', $name)->where('guard_name', 'web')->exists()) {
                $new[] = $name;
            }
            Permission::findOrCreate($name, 'web');
        }

        foreach (config('erp.roles') as $roleName => $permissions) {
            $role = Role::findOrCreate($roleName, 'web');
            // Only fill an empty role, so later edits made on the roles screen are kept. Director always gets everything.
            if ($permissions === ['*']) {
                $role->syncPermissions($all);
            } elseif ($role->permissions()->count() === 0) {
                $role->syncPermissions($permissions);
            } elseif ($added = array_values(array_intersect($new, $permissions))) {
                // A permission added in an update goes to the default roles that list it, once, when it first appears.
                $role->givePermissionTo($added);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
