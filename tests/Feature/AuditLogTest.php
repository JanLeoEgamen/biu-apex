<?php

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The audit log (docs/security.md, "Audit log").

function entry(string $action): ?object
{
    $row = DB::table('audit_logs')->where('action', $action)->latest('id')->first();

    if ($row) {
        $row->changes = json_decode($row->changes ?? '[]', true);
    }

    return $row;
}

test('the page and its feed need view audit logs, and nothing can change an entry', function () {
    $this->get('/audit-logs')->assertRedirect('/login');

    $plain = userWith('view users');
    $this->actingAs($plain)->get('/audit-logs')->assertForbidden();
    $this->actingAs($plain)->getJson('/audit-logs', ['X-Requested-With' => 'XMLHttpRequest'])->assertForbidden();

    $viewer = userWith('view audit logs');
    $this->actingAs($viewer)->get('/audit-logs')->assertOk()->assertSee('id="audit-logs-table"', false);
    $this->actingAs($viewer)->deleteJson('/audit-logs')->assertStatus(405);
});

test('a role change records which permissions were added and removed', function () {
    $admin = userWith(...Role::PERMISSIONS);
    $role = roleWith('support', 'view users');

    $this->actingAs($admin)->putJson("/roles/{$role}", ['name' => 'helpdesk', 'permissions' => permissionIds('view roles')])->assertOk();

    $entry = entry('Edited a role');
    expect($entry->user_id)->toBe($admin->id)
        ->and($entry->subject)->toBe('support')
        ->and($entry->changes['name'])->toBe(['support', 'helpdesk'])
        ->and($entry->changes['permissions'])->toBe(['added' => ['view roles'], 'removed' => ['view users']]);
});

test('a user edit records roles and that the password changed, never its value', function () {
    $admin = superAdmin();
    $user = userInRole('support', 'view users');

    $this->actingAs($admin)->putJson("/users/{$user->id}", userPayload(
        [roleWith('other')],
        ['email' => $user->email, 'password' => 'top-secret-123', 'password_confirmation' => 'top-secret-123'],
    ))->assertOk();

    $entry = entry('Edited a user');
    expect($entry->changes['roles'])->toBe(['added' => ['other'], 'removed' => ['support']])
        ->and($entry->changes['password'])->toBe(['(hidden)', 'changed'])
        ->and(DB::table('audit_logs')->get()->toJson())->not->toContain('top-secret-123');
});

test('a refused change records nothing', function () {
    $this->actingAs(userWith('view roles'))->postJson('/roles', ['name' => 'x'])->assertForbidden();

    expect(DB::table('audit_logs')->count())->toBe(0);
});

test('sign in, failed sign in and sign out are recorded', function () {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->post('/logout');

    expect(entry('Failed to sign in'))->user_id->toBeNull()->subject->toBe($user->email)
        ->and(entry('Signed in')->user_id)->toBe($user->id)
        ->and(entry('Signed out')->user_id)->toBe($user->id);
});

test('the feed escapes what people typed and ignores a column that is not listed', function () {
    AuditLog::record('Edited a user', '<b>x</b>', ['first_name' => ['a', '<script>']]);

    $viewer = userWith('view audit logs');
    $row = feedRows($viewer, '/audit-logs')[0];

    expect($row['subject'])->toBe('&lt;b&gt;x&lt;/b&gt;')
        ->and($row['details'])->toContain('&lt;script&gt;')->not->toContain('<script>');

    // A forged column name must not reach the SQL.
    feedRows($viewer, '/audit-logs?'.http_build_query([
        'columns' => [['data' => 'nope', 'searchable' => 'true', 'orderable' => 'true']],
        'search' => ['value' => 'x'],
        'order' => [['column' => 0, 'dir' => 'asc']],
        'draw' => 1,
    ]));
});

test('a log that cannot be written does not block the change', function () {
    $admin = superAdmin();
    // shortcut: renaming inside the test transaction would commit it on MySQL, so the insert is broken by a listener.
    DB::beforeExecuting(function (string $query) {
        if (str_starts_with($query, 'insert into `audit_logs`')) {
            throw new RuntimeException('log is broken');
        }
    });

    $this->actingAs($admin)->postJson('/roles', ['name' => 'still-works'])->assertOk();

    expect(DB::table('roles')->where('name', 'still-works')->exists())->toBeTrue()
        ->and(Schema::hasTable('audit_logs'))->toBeTrue();
});

test('the feed answers the page: newest first, searched on the server', function () {
    AuditLog::record('Created a role', 'first');
    AuditLog::record('Deleted a role', 'second');

    // The columns exactly as resources/js/pages/audit-logs.js declares them.
    $columns = collect([['created_at', 'id', false], ['actor', '', true], ['action', '', true], ['subject', '', true], ['details', '', false], ['ip', '', true]])
        ->map(fn (array $column) => ['data' => $column[0], 'name' => $column[1], 'searchable' => $column[2] ? 'true' : 'false', 'orderable' => $column[0] === 'details' ? 'false' : 'true'])
        ->all();
    $query = ['draw' => 1, 'start' => 0, 'length' => 10, 'columns' => $columns, 'order' => [['column' => 0, 'dir' => 'desc']]];
    $viewer = userWith('view audit logs');

    expect(array_column(feedRows($viewer, '/audit-logs?'.http_build_query($query)), 'subject'))->toBe(['second', 'first'])
        ->and(array_column(feedRows($viewer, '/audit-logs?'.http_build_query($query + ['search' => ['value' => 'Created']])), 'subject'))->toBe(['first']);
});
