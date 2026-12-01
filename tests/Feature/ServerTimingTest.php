<?php

test('there is no Server-Timing header while it is switched off', function () {
    config(['app.server_timing' => false]);

    $this->actingAs(superAdmin())->get('/profile')->assertOk()->assertHeaderMissing('Server-Timing');
});

test('when on, only someone who can view the audit log gets Server-Timing, in ms', function () {
    config(['app.server_timing' => true]);

    $header = $this->actingAs(superAdmin())->get('/profile')->assertOk()->headers->get('Server-Timing');
    expect($header)->toMatch('/total;dur=\d+;desc="total \d+ ms"/')->toMatch('/db;dur=\d+;desc="db \d+ ms, \d+ queries"/');

    $this->actingAs(userWith('view users'))->get('/profile')->assertOk()->assertHeaderMissing('Server-Timing');
});
