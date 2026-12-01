<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\DB;

// Roles are managed over AJAX (docs/api.md): one view, a JSON table feed, JSON answers.

test('roles pages need view roles', function () {
    $this->get('/roles')->assertRedirect('/login');

    seedPermissions();
    $plain = User::factory()->create();
    $this->actingAs($plain)->get('/roles')->assertForbidden();
    $this->actingAs($plain)->getJson('/roles', ['X-Requested-With' => 'XMLHttpRequest'])->assertForbidden();
    $this->actingAs(userWith('view roles'))->get('/roles')->assertOk()
        ->assertSee('id="roles-table"', false)->assertSee('data-endpoint="'.route('roles.index').'"', false);
});

test('the roles feed lists every role with its counts and a protected tag', function () {
    $viewer = userWith('view roles');
    $role = roleWith('support', 'view users', 'edit users');
    User::syncUserRoles(User::factory()->create()->id, [$role]);

    $rows = feedRows($viewer, '/roles');

    expect(rowOf($rows, $role))->toMatchArray(['name' => 'support', 'permissions_count' => 2, 'users_count' => 1, 'is_protected' => false]);
    expect(rowOf($rows, roleId(Role::SUPER_ADMIN))['role'])->toContain('protected');
});

test('view roles alone cannot write', function () {
    $viewer = userWith('view roles');
    $role = roleWith('plain');

    $this->actingAs($viewer)->postJson('/roles', ['name' => 'x'])->assertForbidden();
    $this->actingAs($viewer)->getJson("/roles/{$role}/edit")->assertForbidden();
    $this->actingAs($viewer)->putJson("/roles/{$role}", ['name' => 'x'])->assertForbidden();
    $this->actingAs($viewer)->deleteJson("/roles/{$role}")->assertForbidden();
});

test('a role is created with permissions chosen by id', function () {
    $admin = userWith(...Role::PERMISSIONS);

    $this->actingAs($admin)->postJson('/roles', ['name' => 'support', 'permissions' => permissionIds('view users', 'edit users')])
        ->assertOk()->assertExactJson(['status' => 'success', 'message' => 'Role created successfully.']);

    $granted = DB::table('role_has_permissions')->where('role_id', roleId('support'))->pluck('permission_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    expect($granted)->toBe(collect(permissionIds('view users', 'edit users'))->sort()->values()->all());
});

test('a role with no permission is allowed: it grants nothing', function () {
    $this->actingAs(userWith('create roles'))->postJson('/roles', ['name' => 'empty'])->assertOk();

    expect(DB::table('role_has_permissions')->where('role_id', roleId('empty'))->count())->toBe(0);
});

test('a permission id that does not exist is rejected', function () {
    $this->actingAs(userWith('create roles'))->postJson('/roles', ['name' => 'bad', 'permissions' => [999999]])
        ->assertUnprocessable()->assertJsonValidationErrors('permissions.0');
});

test('role names are required and unique, including the Super Admin name', function () {
    $admin = userWith('create roles');
    roleWith('taken');

    $this->actingAs($admin)->postJson('/roles', ['name' => ''])->assertJsonValidationErrors('name');
    $this->actingAs($admin)->postJson('/roles', ['name' => 'taken'])->assertJsonValidationErrors('name');
    $this->actingAs($admin)->postJson('/roles', ['name' => Role::SUPER_ADMIN])->assertJsonValidationErrors('name');
});

test('a role is renamed and its permissions replaced, and unticking everything clears them', function () {
    $admin = userWith(...Role::PERMISSIONS);
    $role = roleWith('old', 'view users');

    $this->actingAs($admin)->putJson("/roles/{$role}", ['name' => 'new', 'permissions' => permissionIds('view roles')])->assertOk();
    expect(DB::table('roles')->where('id', $role)->value('name'))->toBe('new')
        ->and(Role::permissionIds($role))->toBe(permissionIds('view roles'));

    $this->actingAs($admin)->putJson("/roles/{$role}", ['name' => 'new'])->assertOk();
    expect(Role::permissionIds($role))->toBe([]);
});

test('the edit modal loads a role with the permission ids it holds', function () {
    $admin = userWith(...Role::PERMISSIONS);
    $role = roleWith('shown', 'view users');

    $this->actingAs($admin)->getJson("/roles/{$role}/edit")->assertOk()
        ->assertJson(['id' => $role, 'name' => 'shown', 'permissions' => permissionIds('view users'), 'is_protected' => false]);
    $this->actingAs($admin)->getJson('/roles/999999/edit')->assertNotFound()->assertJson(['status' => 'failed']);
    $this->actingAs($admin)->getJson('/roles/abc/edit')->assertNotFound();
});

test('a protected role cannot be edited, renamed or deleted, even by a Super Admin', function () {
    $boss = superAdmin();
    $super = roleId(Role::SUPER_ADMIN);

    $this->actingAs($boss)->putJson("/roles/{$super}", ['name' => 'renamed', 'permissions' => []])->assertUnprocessable()->assertJson(['message' => 'This role is protected and cannot be edited.']);
    $this->actingAs($boss)->deleteJson("/roles/{$super}")->assertUnprocessable()->assertJson(['message' => 'This role is protected and cannot be deleted.']);

    expect(DB::table('roles')->where('id', $super)->value('name'))->toBe(Role::SUPER_ADMIN)
        ->and(Role::permissionIds($super))->toHaveCount(count(Role::PERMISSIONS));
});

test('a role held by a live user cannot be deleted; once that user is deleted it can', function () {
    $admin = userWith('delete roles');
    $role = roleWith('used');
    $holder = User::factory()->create();
    User::syncUserRoles($holder->id, [$role]);

    $this->actingAs($admin)->deleteJson("/roles/{$role}")->assertUnprocessable()->assertJson(['message' => 'Cannot delete this role because it is still assigned to users.']);
    expect(Role::existsById($role))->toBeTrue();

    User::deleteUser($holder->id);
    $this->actingAs($admin)->deleteJson("/roles/{$role}")->assertOk();
    expect(Role::existsById($role))->toBeFalse();
});

test('deleting a role also removes its permission links', function () {
    $role = roleWith('temp', 'view users');

    $this->actingAs(userWith('delete roles', 'view users'))->deleteJson("/roles/{$role}")->assertOk();

    expect(DB::table('role_has_permissions')->where('role_id', $role)->count())->toBe(0);
});

test('the permission picker is grouped: a section, a row per resource, a box per action', function () {
    seedPermissions();
    $groups = Role::permissionGroups();

    expect(array_column($groups, 'label'))->toBe(['Administration', 'Syncs', 'EPP Sync', 'Farm Planning', 'Daily Farm', 'Data Updates'])
        ->and(array_column($groups[0]['resources'], 'label'))->toBe(['Roles', 'Users', 'System Configuration', 'Audit Logs'])
        ->and(array_column($groups[0]['resources'][1]['permissions'], 'action'))->toBe(['View', 'Create', 'Edit', 'Delete'])
        ->and(array_column($groups[2]['resources'], 'label'))->toBe(['Egg Purchase', 'MPLF', 'CLF', 'RMF', 'MRLF', 'SPLF', 'VLF'])
        ->and(array_column($groups[2]['resources'][1]['permissions'], 'action'))->toBe(['Run White', 'Run Brown'])
        ->and(array_column($groups[4]['resources'], 'label'))->toBe(['MPLF', 'CLF', 'RMF', 'MRLF', 'SPLF', 'VLF', 'CEBU'])
        ->and(array_column($groups[5]['resources'], 'label'))->toBe(['DTR STS', 'Reporting Summaries']);
});

test('a permission nobody grouped is listed under Other, not lost', function () {
    seedPermissions();
    DB::table('permissions')->insert(['name' => 'export reports', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);

    $other = collect(Role::permissionGroups())->firstWhere('label', 'Other');

    expect($other['resources'][0]['label'])->toBe('Reports');
});

/* -------- seeding and the in-place rename -------- */

test('PermissionSeeder writes every permission, is safe to run twice, and Super Admin holds them all', function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(PermissionSeeder::class);

    expect(DB::table('permissions')->pluck('name')->sort()->values()->all())->toBe(collect(Role::PERMISSIONS)->sort()->values()->all())
        ->and(DB::table('roles')->where('name', Role::SUPER_ADMIN)->count())->toBe(1)
        ->and(Role::permissionIds(roleId(Role::SUPER_ADMIN)))->toHaveCount(count(Role::PERMISSIONS));
});

test('a permission added later reaches Super Admin when the seeder runs again', function () {
    seedPermissions();
    DB::table('permissions')->insert(['name' => 'export reports', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);

    expect(Role::permissionIds(roleId(Role::SUPER_ADMIN)))->toHaveCount(count(Role::PERMISSIONS));

    seedPermissions();

    expect(Role::permissionIds(roleId(Role::SUPER_ADMIN)))->toHaveCount(count(Role::PERMISSIONS) + 1);
});

test('the seeder gives no account a role by itself, and the dev account and owner are Super Admin', function () {
    config(['seed.owner.email' => 'Owner@Example.com', 'seed.owner.password' => 'owner-pass-123', 'seed.owner.name' => 'The Owner']);

    $this->seed(PermissionSeeder::class);
    $existing = User::factory()->create();
    expect(User::roleIdsOfUser($existing->id))->toBe([]);

    $this->seed(UserSeeder::class);

    expect(User::isSuperAdmin(User::where('email', 'test@example.com')->firstOrFail()->id))->toBeTrue()
        ->and(User::isSuperAdmin(User::where('email', 'owner@example.com')->firstOrFail()->id))->toBeTrue()
        ->and(User::roleIdsOfUser($existing->id))->toBe([]);
});

test('the seeder never promotes an account that already exists', function () {
    seedPermissions();
    $taken = User::factory()->create(['email' => 'owner@example.com']);
    config(['seed.owner.email' => 'owner@example.com', 'seed.owner.password' => 'owner-pass-123']);

    $this->seed(UserSeeder::class);

    expect(User::isSuperAdmin($taken->id))->toBeFalse();
});

test('no owner email means no owner account', function () {
    config(['seed.owner.email' => null]);

    $this->seed(UserSeeder::class);

    expect(User::where('email', '!=', 'test@example.com')->count())->toBe(0);
});

test('the rename migration turns the old dotted names into "<action> <resource>" in place', function () {
    $now = now();
    $old = ['users.view', 'users.update', 'roles.delete', 'users.assign-roles'];
    foreach ($old as $name) {
        DB::table('permissions')->insert(['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
    }
    $roleId = DB::table('roles')->insertGetId(['name' => 'super-admin', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
    foreach (DB::table('permissions')->pluck('id') as $permissionId) {
        DB::table('role_has_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]);
    }

    (require database_path('migrations/2026_11_27_100100_rename_permissions_to_action_resource.php'))->up();

    expect(DB::table('permissions')->orderBy('name')->pluck('name')->all())->toBe(['delete roles', 'edit users', 'view users'])
        ->and(DB::table('roles')->where('id', $roleId)->value('name'))->toBe('Super Admin')
        // The role keeps what it held (three renamed rows); the dropped permission's link is gone.
        ->and(DB::table('role_has_permissions')->where('role_id', $roleId)->count())->toBe(3);
});
