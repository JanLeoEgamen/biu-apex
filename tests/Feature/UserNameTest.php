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

it('requires both a first and a last name', function () {
    $this->post('/register', [
        'first_name' => 'Only',
        'email' => 'only@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasErrors('last_name');

    expect(User::where('email', 'only@example.com')->exists())->toBeFalse();
});
