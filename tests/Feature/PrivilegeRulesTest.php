<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

// Nobody gives, changes or takes away more access than they have (App\Support\AccessGuard,
// docs/security.md "Privilege rules"). Same cases as Cucina's PrivilegeRulesTest, over AJAX.

/** A user manager: may create and edit users, holds nothing else. */
function userManager(): User
{
    return userWith('view users', 'create users', 'edit users', 'delete users');
}

/** A role manager: may create and edit roles, holds nothing else. */
function roleManager(): User
{
    return userWith('view roles', 'create roles', 'edit roles', 'delete roles');
}

/* -------- giving a role -------- */

test('you can give a role whose permissions you all hold', function () {
    $manager = userManager();
    $role = roleWith('viewer', 'view users');

    $this->actingAs($manager)->postJson('/users', userPayload([$role]))->assertOk();
});

test('you cannot give a role that holds a permission you lack', function () {
    $manager = userManager();
    $role = roleWith('role admin', 'view users', 'edit roles');

    $this->actingAs($manager)->postJson('/users', userPayload([$role]))->assertUnprocessable()->assertJsonValidationErrors('roles');
    expect(User::where('email', 'new@example.com')->exists())->toBeFalse();
});

test('Super Admin is only given by a Super Admin, even to someone who holds every permission', function () {
    $everything = userWith(...Role::PERMISSIONS);
    $superRole = roleId(Role::SUPER_ADMIN);

    $this->actingAs($everything)->postJson('/users', userPayload([$superRole]))->assertJsonValidationErrors('roles');

    $this->actingAs(superAdmin())->postJson('/users', userPayload([$superRole]))->assertOk();
    expect(User::isSuperAdmin(User::where('email', 'new@example.com')->firstOrFail()->id))->toBeTrue();
});

test('the role boxes on the users page only offer roles you may give', function () {
    $manager = userManager();
    $viewer = roleWith('viewer', 'view users');
    $roleAdmin = roleWith('role admin', 'edit roles');

    // The Role filter above the table lists every role (same as Cucina); the boxes in the modal do not.
    $box = fn (int $id) => 'name="roles[]" value="'.$id.'"';

    $page = $this->actingAs($manager)->get('/users')->assertOk();
    $page->assertSee($box($viewer), false)->assertDontSee($box($roleAdmin), false)->assertDontSee($box(roleId(Role::SUPER_ADMIN)), false);
    $page->assertSee('data-filter-roles=', false);
});

/* -------- changing someone else's account -------- */

test('you cannot edit, re-password or delete an account that has more access than you', function () {
    $manager = userManager();
    $victim = userInRole('role admin', 'view users', 'edit roles');
    $hash = $victim->password;

    // The takeover attempt: setting the password would be a way to sign in as the stronger account.
    $this->actingAs($manager)->putJson("/users/{$victim->id}", userPayload([roleId('role admin')], ['email' => $victim->email, 'password' => 'takeover-pass-1', 'password_confirmation' => 'takeover-pass-1']))->assertForbidden();
    $this->actingAs($manager)->deleteJson("/users/{$victim->id}")->assertForbidden();

    expect($victim->fresh()->password)->toBe($hash)->and(User::existsById($victim->id))->toBeTrue();
});

test('a permission given directly to the account counts too', function () {
    $manager = userManager();
    $victim = userWith('edit roles');

    $this->actingAs($manager)->putJson("/users/{$victim->id}", userPayload([roleWith('viewer', 'view users')], ['email' => $victim->email]))->assertForbidden();
});

test('you can edit an account whose access you cover', function () {
    $manager = userManager();
    $peer = userInRole('viewer', 'view users');

    $this->actingAs($manager)->putJson("/users/{$peer->id}", userPayload([roleId('viewer')], ['email' => $peer->email, 'first_name' => 'Peer', 'last_name' => 'Renamed']))->assertOk();
    expect($peer->fresh()->name)->toBe('Peer Renamed');
});

test('only a Super Admin edits a Super Admin account', function () {
    $victim = superAdmin();
    $body = userPayload([roleId(Role::SUPER_ADMIN)], ['email' => $victim->email, 'first_name' => 'Edited', 'last_name' => 'Person']);

    $this->actingAs(userWith(...Role::PERMISSIONS))->putJson("/users/{$victim->id}", $body)->assertForbidden();
    $this->actingAs(superAdmin())->putJson("/users/{$victim->id}", $body)->assertOk();
    expect($victim->fresh()->name)->toBe('Edited Person');
});

/* -------- your own account -------- */

test('your own roles never change, but your other details can', function () {
    $manager = userInRole('manager', 'view users', 'edit users');
    $own = roleId('manager');
    $other = roleWith('viewer', 'view users');

    $this->actingAs($manager)->putJson("/users/{$manager->id}", userPayload([$own, $other], ['email' => $manager->email]))->assertJsonValidationErrors('roles');
    $this->actingAs($manager)->putJson("/users/{$manager->id}", userPayload([$other], ['email' => $manager->email]))->assertJsonValidationErrors('roles');
    expect(User::roleIdsOfUser($manager->id))->toBe([$own]);

    $this->actingAs($manager)->putJson("/users/{$manager->id}", userPayload([$own], ['email' => $manager->email, 'first_name' => 'Me', 'last_name' => 'Again']))->assertOk();
    expect($manager->fresh()->name)->toBe('Me Again');
});

test('a Super Admin cannot drop their own Super Admin role either', function () {
    $boss = superAdmin();
    $viewer = roleWith('viewer', 'view users');

    $this->actingAs($boss)->putJson("/users/{$boss->id}", userPayload([$viewer], ['email' => $boss->email]))->assertJsonValidationErrors('roles');
    expect(User::isSuperAdmin($boss->id))->toBeTrue();
});

/* -------- creating and editing roles -------- */

test('you can only put permissions you hold into a role', function () {
    $manager = roleManager();

    $this->actingAs($manager)->postJson('/roles', ['name' => 'ok', 'permissions' => permissionIds('view roles')])->assertOk();
    $this->actingAs($manager)->postJson('/roles', ['name' => 'too much', 'permissions' => permissionIds('view roles', 'delete users')])->assertJsonValidationErrors('permissions');
    expect(DB::table('roles')->where('name', 'too much')->exists())->toBeFalse();
});

test('the roles page disables the permissions you may not give', function () {
    $this->actingAs(roleManager())->get('/roles')->assertOk()
        ->assertSee('You can only give permissions you have yourself.');

    // A Super Admin has nothing locked.
    $this->actingAs(superAdmin())->get('/roles')->assertOk()
        ->assertDontSee('You can only give permissions you have yourself.');
});

test('you cannot edit or delete a role that holds more than you, so you cannot strip a stronger one', function () {
    $manager = roleManager();
    $strong = roleWith('strong', 'view roles', 'delete users');

    $this->actingAs($manager)->putJson("/roles/{$strong}", ['name' => 'strong', 'permissions' => []])->assertForbidden();
    $this->actingAs($manager)->deleteJson("/roles/{$strong}")->assertForbidden();

    expect(DB::table('role_has_permissions')->where('role_id', $strong)->count())->toBe(2);
});

test('you can edit a role whose permissions you all hold', function () {
    $manager = roleManager();
    $role = roleWith('small', 'view roles');

    $this->actingAs($manager)->putJson("/roles/{$role}", ['name' => 'smaller', 'permissions' => permissionIds('create roles')])->assertOk();

    expect(DB::table('roles')->where('id', $role)->value('name'))->toBe('smaller')
        ->and(Role::permissionIds($role))->toBe(permissionIds('create roles'));
});

test('the roles feed carries Edit and Delete only where they would work', function () {
    $manager = roleManager();
    $small = roleWith('small', 'view roles');
    $strong = roleWith('strong', 'delete users');

    $rows = feedRows($manager, '/roles');

    expect(rowOf($rows, $small)['action'])->toContain('data-edit-url="'.route('roles.edit', $small).'"')
        ->and(rowOf($rows, $strong)['action'])->toBe('')
        ->and(rowOf($rows, roleId(Role::SUPER_ADMIN))['action'])->toBe('');
});
