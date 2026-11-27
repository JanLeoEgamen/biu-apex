<?php

use App\Support\ScheduledSyncs;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Needs `php artisan schedule:work` locally, or the cron `* * * * * php artisan schedule:run` on a server.
Schedule::call(fn () => ScheduledSyncs::run())->everyMinute()->name('scheduled-syncs');
