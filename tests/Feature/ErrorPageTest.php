<?php

use App\Models\Setting;

test('error pages use our layout, with the saved name even without a session', function () {
    Setting::put(['name' => 'Acme Sync']);

    $this->get('/no-such-page')->assertNotFound()
        ->assertSee('Acme Sync')->assertSee('Go home')->assertSee('address has a typo');
});

test('every status gets the page and server errors hide their message', function (int $status) {
    Route::get('/boom', fn () => abort($status, $status >= 500 ? 'secret detail' : ''));

    $this->get('/boom')->assertStatus($status)
        ->assertSee('Go home')->assertSee((string) $status)->assertDontSee('secret detail');
})->with([401, 402, 403, 404, 405, 418, 419, 429, 500, 502, 503]);
