<?php

use App\Models\Role;
use App\Models\SyncSchedule;
use App\Models\User;
use App\Notifications\UserInvited;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

// Users are managed over AJAX (docs/api.md): the page is one view, the table is a JSON feed, and
// every write answers JSON ({ status, message } or a 422 with errors).

test('guests are sent to login', function () {
    $this->get('/users')->assertRedirect('/login');
    $this->getJson('/users')->assertUnauthorized();
});

test('a signed-in user without view users is forbidden, page and feed', function () {
    seedPermissions();
    $plain = User::factory()->create();

    $this->actingAs($plain)->get('/users')->assertForbidden();
    $this->actingAs($plain)->getJson('/users', ['X-Requested-With' => 'XMLHttpRequest'])->assertForbidden();
});

test('the users page is one view that points at its feed', function () {
    $this->actingAs(userWith('view users'))->get('/users')->assertOk()
        ->assertSee('id="users-table"', false)->assertSee('data-endpoint="'.route('users.index').'"', false);
});

test('view users feeds the table with names and role chips but does not allow writing', function () {
    $viewer = userWith('view users');
    $listed = User::factory()->create(['first_name' => 'Visible', 'last_name' => 'Person']);
    User::syncUserRoles($listed->id, [roleWith('editor')]);

    $row = rowOf(feedRows($viewer, '/users'), $listed->id);

    expect($row['name'])->toBe('Visible Person')->and($row['roles'])->toContain('editor')->and($row['action'])->toBe('');

    $this->actingAs($viewer)->postJson('/users', [])->assertForbidden();
    $this->actingAs($viewer)->getJson("/users/{$viewer->id}/edit")->assertForbidden();
    $this->actingAs($viewer)->putJson("/users/{$viewer->id}", [])->assertForbidden();
    $this->actingAs($viewer)->deleteJson("/users/{$viewer->id}")->assertForbidden();
});

test('inviting takes an email and at least one role, and emails the invitation', function () {
    Notification::fake();
    $admin = userWith('create users');
    $role = roleWith('editor');

    $this->actingAs($admin)->postJson('/users', userPayload([]))->assertUnprocessable()->assertJsonValidationErrors('roles');
    expect(User::where('email', 'new@example.com')->exists())->toBeFalse();

    $this->actingAs($admin)->postJson('/users', userPayload([$role]))
        ->assertOk()->assertExactJson(['status' => 'success', 'message' => 'Invitation sent to new@example.com.']);

    $created = User::where('email', 'new@example.com')->firstOrFail();
    // A posted name or password is ignored: nobody knows the new account's password.
    expect(Hash::check('password-123', $created->password))->toBeFalse()
        ->and($created->first_name)->toBe('')
        ->and($created->name)->toBe('new@example.com')
        ->and(User::roleIdsOfUser($created->id))->toBe([$role]);

    Notification::assertSentTo($created, UserInvited::class, function (UserInvited $invite) use ($created) {
        return $invite->toMail($created)->actionUrl === route('login');
    });

    expect(rowOf(feedRows(userWith('view users'), '/users'), $created->id))
        ->toMatchArray(['name' => 'new@example.com', 'invited' => true]);
});

test('the account stands when the invitation email cannot be sent', function () {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.url' => null, 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

    $this->actingAs(userWith('create users'))->postJson('/users', userPayload([roleWith('editor')]))
        ->assertOk()->assertJsonPath('message', 'User created, but the invitation email could not be sent. Ask them to open the sign-in page.');

    expect(User::where('email', 'new@example.com')->exists())->toBeTrue();
});

test('an invitation can be sent again, only while the person has no name and only within your access', function () {
    Notification::fake();
    seedPermissions();
    $admin = userWith('view users', 'create users');
    $invited = User::factory()->create(['first_name' => '', 'last_name' => '']);
    $named = User::factory()->create();
    $boss = superAdmin();
    $boss->update(['first_name' => '', 'last_name' => '']);

    expect(rowOf(feedRows($admin, '/users'), $invited->id)['action'])->toContain(route('users.invite', $invited->id))
        ->and(rowOf(feedRows($admin, '/users'), $named->id)['action'])->not->toContain('/invite')
        ->and(rowOf(feedRows($admin, '/users'), $boss->id)['action'])->not->toContain('/invite');

    $this->actingAs($admin)->postJson("/users/{$invited->id}/invite")->assertOk();
    Notification::assertSentTo($invited, UserInvited::class);

    $this->actingAs($admin)->postJson("/users/{$named->id}/invite")->assertUnprocessable();
    $this->actingAs($admin)->postJson("/users/{$boss->id}/invite")->assertForbidden();
    $this->actingAs($admin)->postJson('/users/999999/invite')->assertNotFound();
    $this->actingAs(userWith('view users'))->postJson("/users/{$invited->id}/invite")->assertForbidden();

    Notification::assertCount(1);
});

test('email must be lowercase and unique', function () {
    $admin = userWith('create users');
    $role = roleWith('editor');
    $existing = User::factory()->create();

    $this->actingAs($admin)->postJson('/users', userPayload([$role], ['email' => 'Upper@Example.com']))->assertJsonValidationErrors('email');
    $this->actingAs($admin)->postJson('/users', userPayload([$role], ['email' => $existing->email]))->assertJsonValidationErrors('email');
});

test('a role id that does not exist is rejected', function () {
    $this->actingAs(userWith('create users'))->postJson('/users', userPayload([999999]))->assertJsonValidationErrors('roles.0');
});

test('update keeps the password when left blank, changes it when given, and replaces the roles', function () {
    $admin = userWith('edit users');
    $a = roleWith('a');
    $b = roleWith('b');
    $target = User::factory()->create();
    User::syncUserRoles($target->id, [$a]);
    $oldHash = $target->password;
    $body = userPayload([$b], ['first_name' => 'Renamed', 'last_name' => 'Person', 'email' => $target->email, 'password' => '', 'password_confirmation' => '']);

    $this->actingAs($admin)->putJson("/users/{$target->id}", $body)->assertOk()->assertJson(['status' => 'success']);
    expect($target->fresh()->name)->toBe('Renamed Person')
        ->and($target->fresh()->password)->toBe($oldHash)
        ->and(User::roleIdsOfUser($target->id))->toBe([$b]);

    // A new password must be confirmed.
    $this->actingAs($admin)->putJson("/users/{$target->id}", array_merge($body, ['password' => 'brand-new-pass-1']))->assertJsonValidationErrors('password');

    $this->actingAs($admin)->putJson("/users/{$target->id}", array_merge($body, ['password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1']))->assertOk();
    expect(Hash::check('brand-new-pass-1', $target->fresh()->password))->toBeTrue();
});

test('the edit modal loads a record with its role ids, and a missing or non-numeric id is not found', function () {
    $admin = userWith('edit users');
    $target = User::factory()->create(['first_name' => 'Edit', 'last_name' => 'Me']);
    $role = roleWith('editor');
    User::syncUserRoles($target->id, [$role]);

    $this->actingAs($admin)->getJson("/users/{$target->id}/edit")->assertOk()
        ->assertJson(['id' => $target->id, 'first_name' => 'Edit', 'last_name' => 'Me', 'email' => $target->email, 'roles' => [$role], 'is_own' => false])
        ->assertJsonMissing(['password']);
    $this->actingAs($admin)->getJson("/users/{$admin->id}/edit")->assertJson(['is_own' => true]);
    $this->actingAs($admin)->getJson('/users/999999/edit')->assertNotFound()->assertJson(['status' => 'failed']);
    $this->actingAs($admin)->putJson('/users/999999', userPayload([1]))->assertNotFound();
    $this->actingAs($admin)->getJson('/users/abc/edit')->assertNotFound();
});

test('deleting a user is a soft delete: the row stays, the roles go, sign in stops, the feed forgets them', function () {
    $admin = userWith('delete users', 'view users');
    $target = User::factory()->create(['first_name' => 'Gone', 'last_name' => 'Person']);
    User::syncUserRoles($target->id, [roleWith('editor')]);

    $this->actingAs($admin)->deleteJson("/users/{$target->id}")->assertOk()->assertExactJson(['status' => 'success', 'message' => 'User deleted successfully.']);

    $row = DB::table('users')->where('id', $target->id)->first();
    expect($row)->not->toBeNull()->and($row->deleted_at)->not->toBeNull()
        ->and(User::roleIdsOfUser($target->id))->toBe([])
        ->and(User::existsById($target->id))->toBeFalse()
        ->and(rowOf(feedRows($admin, '/users'), $target->id))->toBeNull();

    auth()->logout();
    $this->post('/login', ['email' => $target->email, 'password' => 'password'])->assertSessionHasErrors();
    $this->assertGuest();
});

test('inviting a deleted email restores the account with only the new roles and nothing from before', function () {
    Notification::fake();
    $admin = userWith('create users');
    $role = roleWith('editor');
    $gone = userWith('view roles');
    $gone->forceFill(['remember_token' => 'old-cookie'])->save();
    SyncSchedule::saveFor('some-item', true, [1], '08:00', $gone->id);
    DB::table('sessions')->insert(['id' => 'old-session', 'user_id' => $gone->id, 'payload' => '', 'last_activity' => time()]);
    DB::table('password_reset_tokens')->insert(['email' => $gone->email, 'token' => 'old-token']);
    User::deleteUser($gone->id);

    $this->actingAs($admin)->postJson('/users', userPayload([$role], ['email' => $gone->email]))->assertOk();

    $back = User::findOrFail($gone->id);
    expect($back->first_name)->toBe('')
        ->and($back->remember_token)->toBeNull()
        ->and(Hash::check('password', $back->password))->toBeFalse()
        ->and(User::roleIdsOfUser($back->id))->toBe([$role])
        ->and($back->can('view roles'))->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $back->id)->exists())->toBeFalse()
        ->and(DB::table('password_reset_tokens')->count())->toBe(0)
        ->and((bool) DB::table('sync_schedules')->value('enabled'))->toBeFalse()
        ->and(User::withTrashed()->where('email', $gone->email)->count())->toBe(1);
    Notification::assertSentTo($back, UserInvited::class);
});

test('an edit cannot take a deleted account\'s email', function () {
    $admin = userWith('edit users');
    $role = roleWith('editor');
    $gone = User::factory()->create();
    $other = User::factory()->create();
    User::deleteUser($gone->id);

    $this->actingAs($admin)->putJson("/users/{$other->id}", userPayload([$role], ['email' => $gone->email]))->assertJsonValidationErrors('email');
});

test('you cannot delete yourself or a Super Admin', function () {
    $admin = userWith('delete users');
    $boss = superAdmin();

    $this->actingAs($admin)->deleteJson("/users/{$admin->id}")->assertUnprocessable()->assertJson(['message' => 'You cannot delete your own account.']);
    expect(User::existsById($admin->id))->toBeTrue();

    // Even a Super Admin cannot delete another Super Admin: that account is what can fix everything else.
    $this->actingAs($boss)->deleteJson('/users/'.superAdmin()->id)->assertUnprocessable()->assertJson(['message' => 'A Super Admin account cannot be deleted.']);
    expect(User::isSuperAdmin($boss->id))->toBeTrue();
});

test('User::deleteUser refuses a Super Admin even when called directly', function () {
    $boss = superAdmin();

    expect(User::deleteUser($boss->id))->toBeFalse()->and(User::existsById($boss->id))->toBeTrue();
});

test('a user can delete their own account, a Super Admin cannot', function () {
    seedPermissions();
    $plain = User::factory()->create();
    $boss = superAdmin();

    $this->actingAs($boss)->delete('/profile', ['password' => 'password'])->assertSessionHasErrorsIn('userDeletion', 'password');
    expect(User::existsById($boss->id))->toBeTrue();

    $this->actingAs($plain)->delete('/profile', ['password' => 'password'])->assertRedirect('/');
    expect(User::existsById($plain->id))->toBeFalse();
});

test('the sidebar only shows links the user may use', function () {
    $this->actingAs(userWith('view users'))->get('/dashboard')
        ->assertSee(route('users.index'))->assertDontSee(route('roles.index'));
});

test('the feed carries Edit and Delete only where they would work', function () {
    $manager = userWith('view users', 'edit users', 'delete users');
    $plain = User::factory()->create(['first_name' => 'Plain', 'last_name' => 'Person']);
    $boss = superAdmin();

    $rows = feedRows($manager, '/users');

    // Match the data attribute exactly: /users/5 is also the start of /users/5/edit.
    $deleteUrl = fn (User $user) => 'data-delete-url="'.route('users.destroy', $user->id).'"';
    $editUrl = fn (User $user) => 'data-edit-url="'.route('users.edit', $user->id).'"';

    expect(rowOf($rows, $plain->id)['action'])->toContain($editUrl($plain))->toContain($deleteUrl($plain));
    // The Super Admin row has more access than the manager: no buttons at all.
    expect(rowOf($rows, $boss->id)['action'])->toBe('');

    // A Super Admin sees Edit on another Super Admin but never Delete.
    $other = superAdmin();
    $asBoss = feedRows($boss, '/users');
    expect(rowOf($asBoss, $other->id)['action'])->toContain($editUrl($other))->not->toContain('data-delete-url')
        ->and(rowOf($asBoss, $plain->id)['action'])->toContain($deleteUrl($plain));
});

test('Super Admin is still the protected role name', function () {
    expect(Role::SUPER_ADMIN)->toBe('Super Admin')->and(Role::isProtectedName('Super Admin'))->toBeTrue();
});

test('a session ends once the account password changes', function () {
    $user = User::factory()->create();
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->get('/profile')->assertOk();

    DB::table('users')->where('id', $user->id)->update(['password' => Hash::make('changed-elsewhere')]);
    Auth::forgetGuards();

    $this->get('/profile')->assertRedirect('/login');
});

test('the signed-in user is cached until a write changes their access', function () {
    $user = userInRole('viewer', 'view users');
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    Auth::forgetGuards();
    $this->get('/users')->assertOk();

    Auth::forgetGuards();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get('/users')->assertOk();
    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql) => str_contains($sql, 'model_has_')))->toBeEmpty();

    User::syncUserRoles($user->id, []);
    Auth::forgetGuards();
    $this->get('/users')->assertForbidden();
});

test('changing your own password on the users page keeps you signed in', function () {
    $user = superAdmin();
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->get('/users')->assertOk();

    $this->putJson("/users/{$user->id}", userPayload(User::roleIdsOfUser($user->id), [
        'email' => $user->email, 'password' => 'New-passw0rd!', 'password_confirmation' => 'New-passw0rd!',
    ]))->assertOk();
    Auth::forgetGuards();

    $this->get('/users')->assertOk();
});
