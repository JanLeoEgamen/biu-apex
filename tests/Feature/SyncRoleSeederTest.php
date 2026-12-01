<?php

use App\Models\Role;
use Database\Seeders\SyncRoleSeeder;

test('each sync page gets its own role, and a re-run leaves an edited role alone', function () {
    $this->seed(SyncRoleSeeder::class);

    $held = fn (string $role) => Role::findByName($role)->permissions()->pluck('name')->sort()->values()->all();
    $expected = function (string ...$prefixes) {
        $names = array_filter(Role::PERMISSIONS, fn (string $name) => $name === 'view syncs' || str($name)->startsWith($prefixes));
        sort($names);

        return $names;
    };

    expect($held('EPP Sync'))->toBe($expected('run-white ', 'run-brown ', 'run egg purchase'))
        ->and($held('Farm Planning'))->toBe($expected('run-planning '))
        ->and($held('Daily Farm'))->toBe($expected('run-daily '));

    Role::updateRole(Role::findByName('Daily Farm')->id, ['name' => 'Daily Farm'], []);
    $this->seed(SyncRoleSeeder::class);

    expect($held('Daily Farm'))->toBe([]);
});
