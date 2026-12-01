<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

// The permissions were first written "users.view"; the project's convention is "<action> <resource>"
// ("view users"). Renamed IN PLACE so every role that held the old name keeps it, as Cucina's
// own rename did. A fresh database has no rows, so this does nothing there.
return new class extends Migration
{
    private const PERMISSIONS = [
        'users.view' => 'view users',
        'users.create' => 'create users',
        'users.update' => 'edit users',
        'users.delete' => 'delete users',
        'roles.view' => 'view roles',
        'roles.create' => 'create roles',
        'roles.update' => 'edit roles',
        'roles.delete' => 'delete roles',
    ];

    public function up(): void
    {
        $this->rename(self::PERMISSIONS, ['super-admin' => 'Super Admin']);

        // "users.assign-roles" is gone: giving a role is now part of creating or editing a user and is
        // limited by AccessGuard (you give only roles whose access you hold), so it needs no permission.
        $id = DB::table('permissions')->where('name', 'users.assign-roles')->value('id');

        if ($id) {
            DB::table('role_has_permissions')->where('permission_id', $id)->delete();
            DB::table('model_has_permissions')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // The dropped "users.assign-roles" is not restored: nothing refers to it.
    public function down(): void
    {
        $this->rename(array_flip(self::PERMISSIONS), ['Super Admin' => 'super-admin']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // A name is changed only when the target name is free, so running it twice is harmless.
    private function rename(array $permissions, array $roles): void
    {
        foreach ($permissions as $from => $to) {
            if (! DB::table('permissions')->where('name', $to)->exists()) {
                DB::table('permissions')->where('name', $from)->update(['name' => $to]);
            }
        }

        foreach ($roles as $from => $to) {
            if (! DB::table('roles')->where('name', $to)->exists()) {
                DB::table('roles')->where('name', $from)->update(['name' => $to]);
            }
        }
    }
};
