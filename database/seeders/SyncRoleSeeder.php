<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

// One role per sync page (EPP Sync, Farm Planning, Daily Farm), holding `view syncs` and that page's
// run permissions only. A role that already exists is left as it is, so edits made on the roles page
// survive a re-run. It gives no account a role.
class SyncRoleSeeder extends Seeder
{
    // Each is a role name and a section of Role::PERMISSION_SECTIONS.
    private const ROLES = ['EPP Sync', 'Farm Planning', 'Daily Farm'];

    public function run(): void
    {
        if (DB::table('permissions')->whereIn('name', Role::PERMISSIONS)->count() < count(Role::PERMISSIONS)) {
            $this->call(PermissionSeeder::class);
        }

        foreach (self::ROLES as $role) {
            if (DB::table('roles')->where('name', $role)->where('guard_name', 'web')->exists()) {
                continue;
            }

            $keys = Role::PERMISSION_SECTIONS[$role];
            $names = array_filter(Role::PERMISSIONS, function (string $permission) use ($keys) {
                [$action, $resource] = explode(' ', $permission, 2);

                return in_array($action, $keys, true) || in_array($resource, $keys, true);
            });

            Role::createRole(
                ['name' => $role],
                DB::table('permissions')->whereIn('name', ['view syncs', ...$names])->pluck('id')->all(),
            );
        }
    }
}
