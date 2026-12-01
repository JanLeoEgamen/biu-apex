<?php

use App\Models\User;

it('splits a stored name at its last space', function (string $name, array $parts) {
    $migration = require database_path('migrations/2026_11_27_120000_split_users_name_into_first_and_last_name.php');

    expect($migration->split($name))->toBe($parts);
})->with([
    ['Test User', ['Test', 'User']],
    ['Jan Leo Egamen', ['Jan Leo', 'Egamen']],
    ['  Maria   Santos ', ['Maria', 'Santos']],
    ['Owner', ['Owner', '']],
]);

it('requires both a first and a last name on the profile', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch('/profile', ['first_name' => 'Only', 'email' => $user->email])
        ->assertSessionHasErrors('last_name');
});
