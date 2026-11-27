<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;

// resources/js/ui/confirm.js and the page modules depend on these hooks; without them a save no longer asks.
it('marks every edit form so saving asks first', function () {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    $user->assignRole(Role::SUPER_ADMIN);
    $this->actingAs($user);

    foreach (['/users', '/roles'] as $page) {
        $this->get($page)->assertOk()->assertSee('data-form-actions', false)->assertSee('data-confirm-bar', false);
    }

    foreach (['/profile' => 2, '/system-configuration' => 1] as $page => $forms) {
        $html = $this->get($page)->assertOk()->assertSee('id="confirm-modal-yes"', false)->getContent();

        expect(substr_count($html, 'data-confirm="'))->toBe($forms);
    }
});
