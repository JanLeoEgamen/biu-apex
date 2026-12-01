<?php

use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

beforeEach(fn () => config(['services.google.client_id' => 'test-id', 'services.google.client_secret' => 'test-secret']));

function fakeGoogle(string $email, bool $verified = true): void
{
    Socialite::fake('google', (new GoogleUser)
        ->setRaw(['email_verified' => $verified])
        ->map(['id' => '123', 'email' => $email, 'name' => 'Ana Cruz']));
}

test('an existing account signs in with Google, whatever the case of the address', function () {
    $user = User::factory()->create(['email' => 'ana@example.com']);
    fakeGoogle('Ana@Example.com');

    $this->get('/auth/google/callback')->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

test('the first Google sign-in fills in an invited name, and never replaces one', function () {
    $invited = User::factory()->create(['first_name' => '', 'last_name' => '']);
    fakeGoogle($invited->email);
    $this->get('/auth/google/callback');

    expect($invited->fresh()->name)->toBe('Ana Cruz');

    auth()->logout();
    $named = User::factory()->create(['first_name' => 'Kept', 'last_name' => 'Name']);
    fakeGoogle($named->email);
    $this->get('/auth/google/callback');

    expect($named->fresh()->name)->toBe('Kept Name');
});

test('there is no public registration', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', ['email' => 'stranger@example.com'])->assertNotFound();
});

test('Google sign-in never creates an account', function () {
    fakeGoogle('stranger@example.com');

    $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(User::count())->toBe(0);
});

test('an unverified Google address is refused', function () {
    $user = User::factory()->create();
    fakeGoogle($user->email, verified: false);

    $this->get('/auth/google/callback')->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('a deleted account cannot sign in with Google', function () {
    $user = User::factory()->create();
    $user->delete();
    fakeGoogle($user->email);

    $this->get('/auth/google/callback')->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('a callback without a valid state goes back to the sign-in form', function () {
    $this->get('/auth/google/callback?code=x&state=forged')->assertRedirect(route('login'))->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('the redirect goes to Google and the button is shown', function () {
    $this->get('/auth/google')
        ->assertRedirectContains('accounts.google.com')
        ->assertRedirectContains('prompt=select_account')
        ->assertRedirectContains('redirect_uri='.urlencode(config('app.url').'/auth/google/callback'));
    $this->get('/login')->assertSee('Continue with Google');
});

test('the email form starts hidden, and open when there is an error to read', function () {
    $this->get('/login')->assertSee('Use email and password')->assertSee('style="display: none"', false);

    $this->followingRedirects()->from('/login')->post('/login', ['email' => 'nobody@example.com', 'password' => 'wrong'])
        ->assertDontSee('Use email and password')->assertDontSee('style="display: none"', false);
});

test('Google sign-in is off without a client id', function () {
    config(['services.google.client_id' => null]);

    $this->get('/auth/google')->assertNotFound();
    $this->get('/auth/google/callback')->assertNotFound();
    $this->get('/login')->assertDontSee('Continue with Google');
});
