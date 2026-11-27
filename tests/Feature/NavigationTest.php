<?php

use App\Models\User;

// resources/js/ui/navigate.js depends on these hooks; without them every click is a full reload again.
it('marks what AJAX navigation swaps and follows', function () {
    $this->actingAs(User::factory()->create())
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('id="page" data-nav-swap', false)
        ->assertSee('id="sidebar-nav" data-nav-swap', false)
        ->assertSee('id="account-profile-link" data-nav data-nav-swap', false)
        ->assertSee('href="'.route('dashboard').'" data-nav', false);
});
