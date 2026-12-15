<?php

use App\Jobs\RunSync;
use App\Models\Role;
use App\Models\SyncRun;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

beforeEach(function () {
    config([
        'mergepoint.test_mode' => false,
        'mergepoint.client_id' => 'id',
        'mergepoint.client_secret' => 'secret',
        'mergepoint.farms.mplf' => 'sheet-mplf',
    ]);

    // Nothing in these tests may reach the real MergePoint.
    Http::preventStrayRequests();
    Sleep::fake();
});

// The patterns must not overlap: Laravel calls every fake that matches a URL.
function fakeMergePoint(mixed $api = null): void
{
    $api ??= Http::response(['status' => 'success', 'rows_inserted' => 7, 'rows_deleted_for_sync_period' => 5]);

    Http::fake([
        '*/token' => Http::response(['access_token' => 'tok']),
        '*/ingest/*' => $api,
        '*/refresh_reporting_summaries*' => $api,
    ]);
}

function run(string ...$scripts)
{
    return test()->postJson('/syncs', ['scripts' => $scripts]);
}

function lastRun(): object
{
    return DB::table('sync_runs')->orderByDesc('id')->first();
}

test('the page needs view syncs and draws only the syncs you may run', function () {
    $this->actingAs(userWith())->get('/syncs')->assertForbidden();

    $this->actingAs(userWith('view syncs', 'run-white mplf'))->get('/syncs')
        ->assertOk()
        ->assertSee('data-label="MPLF White"', false)
        ->assertDontSee('data-label="MPLF Brown"', false)
        ->assertDontSee('data-label="CLF White"', false)
        ->assertDontSee('data-label="Refresh reporting summaries"', false);
});

test('a permission runs only its own farm and colour, and a mixed request is refused whole', function () {
    Queue::fake();
    $this->actingAs(userWith('view syncs', 'run-white mplf'));

    run('mplf-brown')->assertForbidden();
    run('clf-white')->assertForbidden();
    run('mplf-white', 'mplf-brown')->assertForbidden();
    run(SyncRun::REFRESH)->assertForbidden();
    run('nonsense')->assertUnprocessable();

    expect(DB::table('sync_runs')->count())->toBe(0);
    Queue::assertNothingPushed();

    run('mplf-white')->assertOk();
    Queue::assertPushed(RunSync::class, 1);
});

test('a colour a farm does not have is neither shown nor run', function () {
    Queue::fake();
    $this->actingAs(userWith('view syncs', 'run-white splf', 'run-brown splf'));

    $this->get('/syncs')
        ->assertSee('data-label="SPLF White"', false)
        ->assertDontSee('data-label="SPLF Brown"', false);
    run('splf-brown')->assertUnprocessable();

    expect(SyncRun::items())->toHaveKeys(['mplf-brown', 'splf-white', 'vlf-white', 'vlf-brown'])
        ->not->toHaveKey('splf-brown');
    Queue::assertNothingPushed();
});

test('a run permission without view syncs is not enough', function () {
    $this->actingAs(userWith('run-white mplf'));

    run('mplf-white')->assertForbidden();
});

test('the same sync cannot be queued while one is unfinished', function () {
    Queue::fake();
    $this->actingAs(userWith('view syncs', 'run-white mplf'));

    run('mplf-white')->assertOk();
    run('mplf-white')->assertUnprocessable();

    expect(DB::table('sync_runs')->count())->toBe(1);
});

test('a run sends the sheet, tab and current period, and records the rows', function () {
    fakeMergePoint();
    $this->travelTo('2026-11-30 20:00:00'); // already December in Manila
    $this->actingAs(userWith('view syncs', 'run-white mplf'));

    run('mplf-white')->assertOk();

    Http::assertSent(fn ($request) => str_contains($request->url(), '/ingest/epp')
        && $request->hasHeader('Authorization', 'Bearer tok')
        && $request['googlesheet_id'] === 'sheet-mplf'
        && $request['sheetname'] === 'EPP_WHITE_DATASHEET'
        && $request['farm'] === 'MPLF'
        && $request['year'] === '2026'
        && $request['month'] === '12'
        && $request['mode'] === 'sync'
        && $request['connection'] === 'farm_live');

    expect(lastRun())->status->toBe('success')->rows_inserted->toBe(7)->rows_deleted->toBe(5);
});

test('an EPP run can be for a past month, but not a future or malformed one', function () {
    fakeMergePoint();
    $this->travelTo('2026-12-31 04:00:00');
    $this->actingAs(userWith('view syncs', 'run-white mplf'));

    foreach (['2027-01', '2026-13', '1999-12', '2026-11-01'] as $period) {
        $this->postJson('/syncs', ['scripts' => ['mplf-white'], 'period' => $period])->assertUnprocessable();
    }

    $this->postJson('/syncs', ['scripts' => ['mplf-white'], 'period' => '2026-11'])->assertOk();

    Http::assertSent(fn ($request) => str_contains($request->url(), '/ingest/epp')
        && $request['year'] === '2026'
        && $request['month'] === '11');
});

test('a planning run takes a picked month, a daily one does not', function () {
    Queue::fake();
    $this->travelTo('2026-12-09 04:00:00');
    $this->actingAs(userWith('view syncs', 'run-planning mplf', 'run-daily mplf'));

    $this->get('/syncs/farm-planning')->assertSee('id="run-month"', false);
    $this->get('/syncs/daily-farm')->assertDontSee('id="run-month"', false);

    $this->postJson('/syncs', ['scripts' => ['mplf-planning'], 'period' => '2026-03'])->assertOk();
    expect(lastRun())->year->toBe(2026)->month->toBe(3);

    $this->postJson('/syncs', ['scripts' => ['mplf-h1-10-daily'], 'period' => '2026-03'])->assertOk();
    expect(lastRun())->year->toBe(2026)->month->toBe(12);
});

test('one token serves several runs', function () {
    fakeMergePoint();
    $this->actingAs(userWith('view syncs', 'run-white mplf', 'run-brown mplf'));

    run('mplf-white', 'mplf-brown')->assertOk();

    Http::assertSentCount(3); // one token, two syncs
});

test('a refused token is replaced once, and a rate limit is waited out', function () {
    Http::fake([
        '*/token' => Http::sequence()->push('', 429)->push(['access_token' => 'old'])->push(['access_token' => 'new']),
        '*/ingest/*' => Http::sequence()->push('', 401)->push('', 429)->push(['rows_inserted' => 1]),
    ]);
    $this->actingAs(userWith('view syncs', 'run-white mplf'));

    run('mplf-white')->assertOk();

    expect(lastRun()->status)->toBe('success');
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer new'));
    Sleep::assertSleptTimes(2);
});

test('an API error is recorded as failed', function () {
    fakeMergePoint(Http::response(['status' => 'error', 'error' => 'Sheet not shared']));
    $this->actingAs(userWith('view syncs', 'run-white mplf'));

    run('mplf-white')->assertOk();

    expect(lastRun())->status->toBe('failed')->message->toBe('Sheet not shared');
});

test('a lost connection does not put the sheet id in the history', function () {
    fakeMergePoint(fn () => throw new ConnectionException('timed out: /ingest/epp?googlesheet_id=sheet-mplf'));
    $this->actingAs(userWith('view syncs', 'run-white mplf'));

    run('mplf-white')->assertOk();

    expect(lastRun()->status)->toBe('failed')
        ->and(lastRun()->message)->toContain('Could not reach MergePoint')
        ->and(lastRun()->message)->not->toContain('sheet-mplf');
});

test('test mode sends nothing', function () {
    config(['mergepoint.test_mode' => true]);
    Http::fake();
    $this->actingAs(userWith('view syncs', 'run-white mplf'));

    run('mplf-white')->assertOk();

    Http::assertNothingSent();
    expect(lastRun()->status)->toBe('test');
});

test('refreshing the reporting summaries posts the current year and month to MergePoint', function () {
    fakeMergePoint(Http::response(['status' => 'success']));
    $this->travelTo('2026-12-09 04:00:00');
    $this->actingAs(userWith('view syncs', 'run reporting summaries'));

    run(SyncRun::REFRESH)->assertOk();

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && str_ends_with($request->url(), '/refresh_reporting_summaries?year=2026&month=12'));
    expect(lastRun())->status->toBe('success')->year->toBe(2026)->month->toBe(12);
});

test('the summaries can be refreshed for a picked month, but not a future or malformed one', function () {
    fakeMergePoint(Http::response(['status' => 'success']));
    $this->travelTo('2026-12-09 04:00:00');
    $this->actingAs(userWith('view syncs', 'run reporting summaries', 'run dtr sts'));

    $this->get('/syncs/data-updates')->assertSee('id="refresh-month"', false);

    foreach (['2027-01', '2026-13', '1999-12', '2026-11-01'] as $period) {
        $this->postJson('/syncs', ['scripts' => [SyncRun::REFRESH], 'period' => $period])->assertUnprocessable();
    }

    $this->postJson('/syncs', ['scripts' => [SyncRun::REFRESH], 'period' => '2026-03'])->assertOk();

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/refresh_reporting_summaries?year=2026&month=03'));
    expect(lastRun())->year->toBe(2026)->month->toBe(3);

    // A DTR STS update has a date, never a month.
    $this->postJson('/syncs', ['scripts' => [SyncRun::DTR_STS], 'date' => '2026-12-01', 'period' => '2026-03'])->assertOk();
    expect(lastRun())->year->toBe(2026)->month->toBe(12);
});

test('egg purchase needs its own permission and sends only the current period', function () {
    fakeMergePoint();
    $this->travelTo('2026-11-30 20:00:00'); // already December in Manila

    $this->actingAs(userWith('view syncs', 'run reporting summaries'));
    run(SyncRun::EGG_PURCHASE)->assertForbidden();

    $this->actingAs(userWith('view syncs', 'run egg purchase'));
    $this->get('/syncs')->assertSee('data-label="Egg purchase"', false);
    run(SyncRun::EGG_PURCHASE)->assertOk();

    Http::assertSent(fn ($request) => $request->method() === 'GET'
        && str_ends_with($request->url(), '/ingest/egg_purchase?year=2026&month=12&mode=sync'));
    expect(lastRun())->status->toBe('success')->rows_inserted->toBe(7);
});

test('the history names who ran what and escapes the message', function () {
    fakeMergePoint(Http::response(['status' => 'error', 'error' => '<script>x</script>']));
    $user = userWith('view syncs', 'run-white mplf');
    $this->actingAs($user);
    run('mplf-white');

    $row = feedRows($user, '/syncs')[0];

    expect($row['sync'])->toBe('MPLF White')
        ->and($row['by'])->toBe(e($user->name)) // the feed escapes it
        ->and($row['details'])->not->toContain('<script>')
        ->and($row['unfinished'])->toBeFalse()
        // What the history's filters test.
        ->and($row['status'])->toBe('failed')
        ->and((bool) $row['scheduled'])->toBeFalse();

    $this->get('/syncs')->assertSee('data-filter-syncs="[&quot;MPLF White&quot;,&quot;MPLF Brown&quot;,', false);
});

test('the live log shows each step without the token, secret or sheet id', function () {
    fakeMergePoint();
    config(['mergepoint.client_secret' => 'very-secret']);
    $this->actingAs(userWith('view syncs', 'run-white mplf'));
    run('mplf-white')->assertOk();

    $log = $this->getJson('/syncs/log')->assertOk()->assertJson(['unfinished' => false])->json('text');

    expect($log)->toContain('=== MPLF White', 'START MPLF White', 'Requesting a new token', 'Response HTTP 200', 'SUCCESS rows_inserted=7 rows_deleted=5')
        ->and($log)->not->toContain('sheet-mplf')
        ->and($log)->not->toContain('very-secret')
        ->and($log)->not->toContain('Bearer');

    // The table view gets the same lines, one row each.
    $rows = $this->getJson('/syncs/log')->json('rows');

    expect($rows[0])->sync->toBe('MPLF White')->status->toBe('success')->message->toStartWith('START MPLF White')
        ->and($rows[0]['time'])->toMatch('/^\d\d:\d\d:\d\d$/')
        ->and(end($rows)['message'])->toBe('SUCCESS rows_inserted=7 rows_deleted=5');
});

test('the live log needs view syncs, and says when a run is still waiting', function () {
    Queue::fake();
    $this->actingAs(userWith())->getJson('/syncs/log')->assertForbidden();

    $this->actingAs(userWith('view syncs', 'run-white mplf'));
    run('mplf-white')->assertOk();

    $response = $this->getJson('/syncs/log')->assertOk()->assertJson(['unfinished' => true]);

    expect($response->json('text'))->toContain('Waiting for the queue worker')
        ->and($response->json('rows.0'))->toMatchArray(['time' => '', 'message' => 'Waiting for the queue worker...']);
});

test('a queued run can be cancelled, never runs, and can be queued again', function () {
    Queue::fake();
    Http::fake();
    $this->actingAs(userWith('view syncs', 'run-white mplf'));
    run('mplf-white')->assertOk();
    $id = lastRun()->id;

    $this->postJson("/syncs/{$id}/cancel")->assertOk();
    (new RunSync($id))->handle();

    Http::assertNothingSent();
    expect(lastRun()->status)->toBe('cancelled');
    $this->postJson("/syncs/{$id}/cancel")->assertUnprocessable();
    run('mplf-white')->assertOk();
});

test('stopping before the request is sent keeps it from MergePoint', function () {
    Http::fake([
        '*/token' => function () {
            SyncRun::cancel(lastRun()->id);

            return Http::response(['access_token' => 'tok']);
        },
    ]);
    $this->actingAs(userWith('view syncs', 'run-white mplf'));

    run('mplf-white')->assertOk();

    Http::assertSentCount(1); // the token only
    expect(lastRun())->status->toBe('cancelled')->log->toContain('STOPPED before the request was sent');
});

test('a stop that comes after the request was sent still records what happened', function () {
    fakeMergePoint(function () {
        SyncRun::cancel(lastRun()->id);

        return Http::response(['rows_inserted' => 3]);
    });
    $this->actingAs(userWith('view syncs', 'run-white mplf'));

    run('mplf-white')->assertOk();

    expect(lastRun())->status->toBe('success')->log->toContain('Stop came too late');
});

test('only someone who may run the item can stop it', function () {
    Queue::fake();
    $this->actingAs(userWith('view syncs', 'run-white mplf'));
    run('mplf-white')->assertOk();
    $id = lastRun()->id;
    $other = userWith('view syncs', 'run-brown mplf');

    expect(feedRows($other, '/syncs')[0]['action'])->not->toContain('data-row-action="stop"');
    $this->actingAs($other)->postJson("/syncs/{$id}/cancel")->assertForbidden();
    $this->actingAs($other)->postJson('/syncs/999999/cancel')->assertNotFound();

    expect(lastRun()->status)->toBe('queued')
        ->and(feedRows(superAdmin(), '/syncs')[0]['action'])->toContain('data-row-action="stop"');
});

test('a running run is asked to stop, and closed once its worker has gone silent', function () {
    Queue::fake();
    $this->actingAs(userWith('view syncs', 'run-white mplf'));
    run('mplf-white')->assertOk();
    $id = lastRun()->id;
    SyncRun::markRunning($id);

    $this->travel(5)->minutes();
    $this->postJson("/syncs/{$id}/cancel")->assertOk();
    expect(lastRun()->status)->toBe('stopping');
    run('mplf-white')->assertUnprocessable(); // still counts as unfinished

    // Pressing Stop must not reset the silence: 12 minutes after the worker's last sign, it closes.
    $this->travel(7)->minutes();
    $this->postJson("/syncs/{$id}/cancel")->assertOk();

    expect(lastRun()->status)->toBe('cancelled');
});

test('the log can be narrowed to one run', function () {
    Queue::fake();
    $this->actingAs(userWith('view syncs', 'run-white mplf', 'run-brown mplf'));
    run('mplf-white', 'mplf-brown')->assertOk();

    $text = $this->getJson('/syncs/log?run='.lastRun()->id)->assertOk()->json('text');

    expect($text)->toContain('MPLF Brown')->not->toContain('MPLF White');
});

test('farm planning has its own permission, sheet and endpoint', function () {
    config(['mergepoint.planning_sheets.mplf' => 'plan-mplf']);
    fakeMergePoint();
    $this->travelTo('2026-11-30 20:00:00'); // already December in Manila

    $this->actingAs(userWith('view syncs', 'run-white mplf'));
    run('mplf-planning')->assertForbidden();

    $this->actingAs(userWith('run-planning mplf'))->get('/syncs/farm-planning')->assertForbidden();

    $user = userWith('view syncs', 'run-planning mplf', 'run-white mplf');
    $this->actingAs($user);
    $this->get('/syncs/farm-planning')
        ->assertSee('data-label="MPLF Planning"', false)
        ->assertDontSee('data-label="MPLF White"', false);
    $this->get('/syncs')
        ->assertSee('data-label="MPLF White"', false)
        ->assertDontSee('data-label="MPLF Planning"', false);
    run('mplf-planning')->assertOk();

    Http::assertSent(fn ($request) => str_contains($request->url(), '/ingest/farm_planning?')
        && $request['googlesheet_id'] === 'plan-mplf'
        && $request['sheetname'] === 'FARM_DATASHEET'
        && $request['farm'] === 'MPLF'
        && $request['year'] === '2026'
        && $request['month'] === '12'
        && $request['mode'] === 'sync'
        && $request['connection'] === 'farm_live');
    expect(lastRun())->status->toBe('success')->rows_inserted->toBe(7);

    // Each page keeps its own history and live log.
    expect(feedRows($user, '/syncs/farm-planning'))->toHaveCount(1)
        ->and(feedRows($user, '/syncs'))->toHaveCount(0)
        ->and($this->getJson('/syncs/log?page=planning')->json('text'))->toContain('MPLF Planning')
        ->and($this->getJson('/syncs/log')->json('text'))->toBe('')
        ->and($this->getJson('/syncs/log?page=planning&run='.lastRun()->id)->json('text'))->toContain('MPLF Planning');
});

test('DTR STS sends the chosen day, and a scheduled run takes yesterday', function () {
    fakeMergePoint();
    Http::fake(['*/mergepoint/dtr_sts/*' => Http::response(['status' => 'success'])]);
    $this->travelTo('2026-11-27 02:00:00'); // 10:00 on the 27th in Manila

    $this->actingAs(userWith('view syncs', 'run reporting summaries'))->get('/syncs/data-updates')
        ->assertDontSee('data-label="DTR STS update"', false);
    run(SyncRun::DTR_STS)->assertUnprocessable(); // no date

    $user = userWith('view syncs', 'run dtr sts', 'run reporting summaries');
    $this->actingAs($user)->get('/syncs/data-updates')
        ->assertSee('data-label="DTR STS update"', false)
        ->assertSee('data-label="Refresh reporting summaries"', false);
    $this->get('/syncs')->assertDontSee('data-label="Refresh reporting summaries"', false);

    foreach (['25-11-2026', '2026-11-28'] as $bad) { // wrong shape, in the future
        $this->postJson('/syncs', ['scripts' => [SyncRun::DTR_STS], 'date' => $bad])->assertUnprocessable();
    }

    $this->postJson('/syncs', ['scripts' => [SyncRun::DTR_STS], 'date' => '2026-11-25'])->assertOk();

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && str_ends_with($request->url(), '/mergepoint/dtr_sts/update?date=2026-11-25'));
    expect(lastRun())->status->toBe('success')
        ->and(feedRows($user, '/syncs/data-updates')[0]['period'])->toBe('2026-11-25');

    SyncRun::queue([SyncRun::DTR_STS], $user->id, scheduled: true);

    expect(lastRun()->sync_date)->toBe('2026-11-26');
});

test('daily farm sends each job its own sheet and tab, with no period', function () {
    config([
        'mergepoint.daily_sheets.DAILY_FARM_GOOGLE_SHEET_ID' => 'daily',
        'mergepoint.daily_sheets.MPLF_H1_10_GOOGLE_SHEET_ID' => 'half-one',
        'mergepoint.daily_sheets.MPLF_H11_20_GOOGLE_SHEET_ID' => null,
    ]);
    fakeMergePoint();
    $this->actingAs(userWith('view syncs', 'run-daily rmf'));
    run('cebu-daily')->assertForbidden();

    $user = userWith('view syncs', 'run-daily cebu', 'run-daily mplf');
    $this->actingAs($user)->get('/syncs/daily-farm')
        ->assertSee('data-label="CEBU Daily"', false)
        ->assertSee('data-label="MPLF H1-10 Daily"', false)
        ->assertDontSee('data-label="RMF Daily"', false);

    run('cebu-daily', 'mplf-h1-10-daily')->assertOk();

    foreach (['googlesheet_id=daily&sheetname=CEBU', 'googlesheet_id=half-one&sheetname=MPLF'] as $query) {
        Http::assertSent(fn ($request) => str_ends_with($request->url(), "/ingest/dailyFarmOperations?{$query}&mode=sync"));
    }

    run('mplf-h11-20-daily')->assertOk();

    expect(lastRun())->status->toBe('failed')->message->toBe('Missing Google Sheet ID: MPLF_H11_20_GOOGLE_SHEET_ID')
        ->and(feedRows($user, '/syncs/daily-farm'))->toHaveCount(3)
        ->and(feedRows($user, '/syncs/daily-farm')[0]['period'])->toBe('');
});

test('every farm item has its permission in the catalogue', function () {
    seedPermissions();

    foreach (SyncRun::items() as $item) {
        expect(Role::PERMISSIONS)->toContain($item['permission']);
    }
});

test('the page names the month it replaces, and the log feeds the cards', function () {
    Queue::fake();
    $this->travelTo('2026-11-30 20:00:00'); // already December in Manila
    $this->actingAs(userWith('view syncs', 'run-white mplf'));

    $this->get('/syncs')
        ->assertSee('<strong id="run-period">December 2026</strong>', false)
        ->assertSee('<title>EPP Sync · ', false);
    $this->get('/syncs/daily-farm')->assertDontSee('id="run-period"', false);

    $this->getJson('/syncs/log')->assertJsonPath('busy', [])->assertJsonPath('last', []);
    run('mplf-white')->assertOk();

    $this->getJson('/syncs/log')
        ->assertJsonPath('period', 'December 2026')
        ->assertJsonPath('busy', ['mplf-white'])
        ->assertJsonPath('last.mplf-white.status', 'queued')
        ->assertJsonPath('last.mplf-white.when', 'Dec 1 04:00');
    $this->getJson('/syncs/log?page=planning')->assertJsonPath('busy', []);
    $this->getJson('/syncs/log?run='.lastRun()->id)->assertJsonMissingPath('busy');
});

test('syncs of different farms start 3 minutes apart, one farm\'s together', function () {
    Queue::fake();
    $this->freezeTime();
    $this->actingAs(userWith('view syncs', 'run-white mplf', 'run-brown mplf', 'run-white clf', 'run-white rmf', 'run-brown rmf'));

    // The EPP page has an All farms card too.
    $this->get('/syncs')->assertSee('Run all')->assertSee('the last one 12 minutes from now');

    run('rmf-white', 'rmf-brown')->assertOk();
    run('mplf-white', 'mplf-brown', 'clf-white')->assertOk();

    $delays = Queue::pushed(RunSync::class)->map(fn (RunSync $job) => (int) round(now()->diffInSeconds($job->delay) / 60))->values()->all();

    expect($delays)->toBe([0, 0, 0, 3, 6])
        ->and(lastRun()->log)->toContain('starts at about');
});

test('a dead run is closed by the page itself, which names it for the finished notice', function () {
    Queue::fake();
    $this->actingAs(userWith('view syncs', 'run-white mplf'));
    run('mplf-white')->assertOk();
    SyncRun::markRunning(lastRun()->id);

    $this->travel(10)->minutes();
    $this->getJson('/syncs/log')->assertJsonPath('last.mplf-white.status', 'running');

    $this->travel(2)->minutes();
    $this->getJson('/syncs/log')
        ->assertJsonPath('last.mplf-white.status', 'cancelled')
        ->assertJsonPath('last.mplf-white.label', 'MPLF White')
        ->assertJsonPath('busy', []);

    expect(lastRun()->message)->toContain('stopped responding');
    run('mplf-white')->assertOk();
});

test('every daily job is spaced, the two MPLF ones too, but not one farm\'s White and Brown', function () {
    expect(SyncRun::gapMinutes(['mplf-h1-10-daily', 'mplf-h11-20-daily']))->toBe(3)
        ->and(SyncRun::gapMinutes(['mplf-white', 'mplf-brown', 'mplf-planning']))->toBe(0);
});
