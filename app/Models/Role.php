<?php

namespace App\Models;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;

// Roles and the permissions they hold. Rows are read and written with the query builder like the
// other CRUD models; the class still extends Spatie's Role so the users' `roles` relation and the
// permission checks (`can`, `hasRole`) keep working. Same shape as Cucina's Role model.
class Role extends SpatieRole
{
    // Every permission the app checks, in the order the picker lists them. A permission is named
    // "<action> <resource>". Adding one here does nothing until PermissionSeeder runs (it also
    // hands the new permission to Super Admin). No apostrophes in this list: scripts/harness.php
    // reads every quoted word between the brackets.
    public const PERMISSIONS = [
        'view roles', 'create roles', 'edit roles', 'delete roles',
        'view users', 'create users', 'edit users', 'delete users',
        'view system configuration', 'edit system configuration',
        'view audit logs',
        'view syncs', 'run reporting summaries', 'run egg purchase', 'run dtr sts',
        'view schedules', 'edit schedules',
        'run-white mplf', 'run-brown mplf', 'run-white clf', 'run-brown clf',
        'run-white rmf', 'run-brown rmf', 'run-white mrlf', 'run-brown mrlf',
        'run-white splf', 'run-brown splf', 'run-white vlf', 'run-brown vlf',
        'run-planning mplf', 'run-planning clf', 'run-planning rmf',
        'run-planning mrlf', 'run-planning splf', 'run-planning vlf',
        'run-daily mplf', 'run-daily clf', 'run-daily rmf', 'run-daily mrlf',
        'run-daily splf', 'run-daily vlf', 'run-daily cebu',
    ];

    // How the roles page groups the permissions: section => what belongs in it, named by the action
    // (`run-daily`, one row per farm) or by the resource. The sections after Syncs match the sidebar
    // pages. Only the picker's layout; nothing is checked against it. Anything unlisted is under "Other".
    public const PERMISSION_SECTIONS = [
        'Administration' => ['roles', 'users', 'system configuration', 'audit logs'],
        'Syncs' => ['syncs', 'schedules'],
        'EPP Sync' => ['run-white', 'run-brown', 'egg purchase'],
        'Farm Planning' => ['run-planning'],
        'Daily Farm' => ['run-daily'],
        'Data Updates' => ['dtr sts', 'reporting summaries'],
    ];

    // The seeded role that holds every permission. Nothing in the app can edit or delete it.
    public const SUPER_ADMIN = 'Super Admin';

    // Protected roles cannot be edited or deleted from the app. Add a name to lock another role.
    public const PROTECTED = [
        self::SUPER_ADMIN,
    ];

    // Table names, matching config/permission.php.
    protected const TABLE = 'roles';

    protected const PIVOT_ROLE = 'role_has_permissions';

    protected const PIVOT_USER = 'model_has_roles';

    protected const TABLE_PERMISSION = 'permissions';

    /* -------- Reads -------- */

    // Every role with the number of permissions and users it has, for the list.
    public static function getAll(): Collection
    {
        $permissions = DB::table(self::PIVOT_ROLE)->selectRaw('count(*)')->whereColumn('role_id', self::TABLE.'.id');

        // Only live users count: a deleted account has no access on purpose.
        $users = DB::table(self::PIVOT_USER)
            ->join('users', 'users.id', '=', self::PIVOT_USER.'.model_id')
            ->selectRaw('count(*)')
            ->whereColumn(self::PIVOT_USER.'.role_id', self::TABLE.'.id')
            ->where(self::PIVOT_USER.'.model_type', User::class)
            ->whereNull('users.deleted_at');

        return DB::table(self::TABLE)
            ->select([self::TABLE.'.id', self::TABLE.'.name'])
            ->selectSub($permissions, 'permissions_count')
            ->selectSub($users, 'users_count')
            ->orderBy(self::TABLE.'.name')
            ->get()
            ->map(function (object $role) {
                // The list marks a protected role so its buttons can stay away.
                $role->is_protected = self::isProtectedName($role->name);

                return $role;
            });
    }

    // One role with its permission ids (the edit form ticks them). Named findOneById because the
    // package's Role::findById() is taken.
    public static function findOneById(int $roleId): ?object
    {
        $role = DB::table(self::TABLE)->where('id', $roleId)->first();

        if (! $role) {
            return null;
        }

        $role->permissions = self::permissionIds($roleId);
        $role->is_protected = self::isProtectedName($role->name);

        return $role;
    }

    // Every role's name and raw permission names, keyed by role id: what AccessGuard compares with
    // the acting user's own.
    public static function accessById(): array
    {
        $permissions = DB::table(self::PIVOT_ROLE)
            ->join(self::TABLE_PERMISSION, self::TABLE_PERMISSION.'.id', '=', self::PIVOT_ROLE.'.permission_id')
            ->get([self::PIVOT_ROLE.'.role_id', self::TABLE_PERMISSION.'.name'])
            ->groupBy('role_id');

        return DB::table(self::TABLE)
            ->get(['id', 'name'])
            ->mapWithKeys(fn (object $role) => [(int) $role->id => [
                'name' => $role->name,
                'permissions' => $permissions->get($role->id, collect())->pluck('name')->all(),
            ]])
            ->all();
    }

    // Raw permission names keyed by id.
    public static function permissionNamesById(): array
    {
        return array_column(self::permissionOptionsRaw(), 'name', 'id');
    }

    public static function existsById(int $roleId): bool
    {
        return DB::table(self::TABLE)->where('id', $roleId)->exists();
    }

    // Is this role one of the protected ones? Read from the table, so a renamed row cannot keep a
    // lock the list no longer grants.
    public static function isProtected(int $roleId): bool
    {
        $name = DB::table(self::TABLE)->where('id', $roleId)->value('name');

        return $name !== null && self::isProtectedName($name);
    }

    public static function isProtectedName(string $name): bool
    {
        return in_array($name, self::PROTECTED, true);
    }

    // Is the role still held by a live user?
    public static function isAssignedToUsers(int $roleId): bool
    {
        return DB::table(self::PIVOT_USER)
            ->join('users', 'users.id', '=', self::PIVOT_USER.'.model_id')
            ->where(self::PIVOT_USER.'.role_id', $roleId)
            ->where(self::PIVOT_USER.'.model_type', User::class)
            ->whereNull('users.deleted_at')
            ->exists();
    }

    public static function permissionIds(int $roleId): array
    {
        return DB::table(self::PIVOT_ROLE)
            ->where('role_id', $roleId)
            ->pluck('permission_id')
            ->map(fn ($permissionId) => (int) $permissionId)
            ->all();
    }

    // The permission picker's layout: sections holding one row per resource ("Users", "Roles") with
    // one checkbox per action (View, Create, Edit, Delete). Built from the permission NAMES
    // ("<action> <resource>"), so a new permission lands in its resource's row with no change here;
    // only a brand new resource needs a section in PERMISSION_SECTIONS.
    public static function permissionGroups(): array
    {
        $sectionOf = [];

        foreach (self::PERMISSION_SECTIONS as $section => $keys) {
            foreach ($keys as $key) {
                $sectionOf[$key] = $section;
            }
        }

        $tree = [];

        foreach (self::permissionOptionsRaw() as $permission) {
            [$action, $resource] = array_pad(explode(' ', $permission['name'], 2), 2, '');

            $tree[$sectionOf[$action] ?? $sectionOf[$resource] ?? 'Other'][$resource][] = [
                'id' => $permission['id'],
                'action' => Str::headline($action),
                'name' => $permission['name'],
            ];
        }

        $groups = [];

        foreach ([...array_keys(self::PERMISSION_SECTIONS), 'Other'] as $section) {
            if (empty($tree[$section])) {
                continue;
            }

            $order = array_flip(self::PERMISSION_SECTIONS[$section] ?? []);
            $names = array_keys($tree[$section]);
            usort($names, fn ($a, $b) => ($order[$a] ?? 999) <=> ($order[$b] ?? 999));

            $groups[] = [
                'label' => $section,
                'resources' => array_map(fn (string $resource) => [
                    // A `run-<job> <farm>` row is a farm: its code is initials, so it is shown in capitals.
                    'label' => str_starts_with($tree[$section][$resource][0]['name'], 'run-')
                        ? strtoupper($resource)
                        : str_replace('Dtr Sts', 'DTR STS', Str::headline($resource)),
                    'permissions' => $tree[$section][$resource],
                ], $names),
            ];
        }

        return $groups;
    }

    // Every permission (id + name) in the picker's order: the catalogue order, unknown names last.
    protected static function permissionOptionsRaw(): array
    {
        return DB::table(self::TABLE_PERMISSION)
            ->get(['id', 'name'])
            ->sortBy(function (object $permission) {
                $position = array_search($permission->name, self::PERMISSIONS, true);

                return $position === false ? count(self::PERMISSIONS) : $position;
            })
            ->map(fn (object $permission) => ['id' => (int) $permission->id, 'name' => $permission->name])
            ->values()
            ->all();
    }

    // Role choices ([id, name]) for the user form's picker and the filter.
    public static function options(): array
    {
        return DB::table(self::TABLE)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (object $role) => ['id' => (int) $role->id, 'name' => $role->name])
            ->all();
    }

    // What the audit log compares before and after a change.
    public static function auditSnapshot(int $roleId): array
    {
        return [
            'name' => DB::table(self::TABLE)->where('id', $roleId)->value('name'),
            'permissions' => array_values(array_intersect_key(self::permissionNamesById(), array_flip(self::permissionIds($roleId)))),
        ];
    }

    /* -------- Writes -------- */

    public static function createRole(array $attributes, array $permissionIds): int
    {
        $now = now();

        $roleId = (int) DB::table(self::TABLE)->insertGetId([
            'name' => $attributes['name'],
            'guard_name' => 'web',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        self::syncRolePermissions($roleId, $permissionIds);

        return $roleId;
    }

    public static function updateRole(int $roleId, array $attributes, array $permissionIds): int
    {
        $changed = DB::table(self::TABLE)
            ->where('id', $roleId)
            ->update(['name' => $attributes['name'], 'updated_at' => now()]);

        self::syncRolePermissions($roleId, $permissionIds);

        return $changed;
    }

    public static function deleteRole(int $roleId): bool
    {
        self::syncRolePermissions($roleId, []);

        return DB::table(self::TABLE)->where('id', $roleId)->delete() === 1;
    }

    // Replace a role's permissions: delete its rows, insert the posted ids.
    public static function syncRolePermissions(int $roleId, array $permissionIds): void
    {
        DB::table(self::PIVOT_ROLE)->where('role_id', $roleId)->delete();

        $rows = collect($permissionIds)
            ->map(fn ($permissionId) => (int) $permissionId)
            ->unique()
            ->map(fn (int $permissionId) => ['role_id' => $roleId, 'permission_id' => $permissionId])
            ->values()
            ->all();

        if ($rows) {
            DB::table(self::PIVOT_ROLE)->insert($rows);
        }

        // The package keeps a permission map in its cache; a write behind its back has to drop it.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
