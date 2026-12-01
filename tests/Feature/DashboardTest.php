<?php

use App\Models\Setting;
use App\Models\SyncRun;
use App\Support\ScheduledSyncs;

test('the dashboard shows runs and schedules only to those who may see them', function () {
    SyncRun::createRun('mplf-white', userWith()->id);
    Setting::put([ScheduledSyncs::SETTING => '1']);

    $this->actingAs(userWith())->get('/dashboard')
        ->assertOk()
        ->assertSee('nothing to show')
        ->assertDontSee('MPLF White')
        ->assertDontSee('Schedules on');

    $this->actingAs(userWith('view syncs', 'view schedules'))->get('/dashboard')
        ->assertOk()
        ->assertSee('Recent runs')
        ->assertSee('MPLF White')
        ->assertSee('Schedules on')
        ->assertViewHas('inProgress', 1);
});
