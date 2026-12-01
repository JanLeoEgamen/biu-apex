<?php

use App\Jobs\RunSync;
use App\Models\Setting;
use App\Models\SyncRun;
use App\Models\SyncSchedule;
use App\Models\User;
use App\Support\MergePoint;
use App\Support\ScheduledSyncs;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

// Tuesday 1 December 2026, 12:00 in Manila.
const TUESDAY_NOON = '2026-12-01 04:00:00';

beforeEach(function () {
    config(['mergepoint.test_mode' => true, 'mergepoint.timezone' => 'Asia/Manila']);
});

function switchSchedules(bool $on): void
{
    Setting::put([ScheduledSyncs::SETTING => $on ? '1' : '0']);
}

/** A user allowed to schedule and run MPLF White, with that schedule set for Tuesday 12:00. */
function scheduledOwner(): User
{
    $owner = userWith('edit schedules', 'run-white mplf');
    SyncSchedule::saveFor('mplf-white', true, [2], '12:00', $owner->id);
    switchSchedules(true);

    return $owner;
}

function schedulePayload(array $overrides = []): array
{
    return array_merge(['items' => ['mplf-white'], 'enabled' => 1, 'days' => [4, 2], 'time' => '12:00'], $overrides);
}

function runs(): int
{
    return DB::table('sync_runs')->count();
}

test('the page needs view schedules, and saving needs edit schedules and the right to run the item', function () {
    switchSchedules(true);
    $this->actingAs(userWith())->get('/schedules')->assertForbidden();
    $this->actingAs(userWith('view schedules'))->get('/schedules')->assertOk();
    $this->actingAs(userWith('view schedules', 'run-white mplf'))->putJson('/schedules', schedulePayload())->assertForbidden();
    $this->actingAs(userWith('edit schedules', 'run-brown mplf'))->putJson('/schedules', schedulePayload())->assertForbidden();

    expect(DB::table('sync_schedules')->count())->toBe(0);

    $editor = userWith('view schedules', 'edit schedules', 'run-white mplf');
    $this->actingAs($editor)->putJson('/schedules', schedulePayload())->assertOk();

    $rows = feedRows($editor, '/schedules');

    expect($rows[0])->sync->toBe('MPLF White')->days->toBe('Tue, Thu')->time->toBe('12:00')
        ->and($rows[0]['action'])->toContain('data-row-action="edit"')
        ->and($rows[1]['action'])->toBe(''); // MPLF Brown is not theirs to run
});

test('a schedule needs a known item, a day and a real time', function () {
    switchSchedules(true);
    $this->actingAs(userWith('edit schedules', 'run-white mplf'));

    foreach ([['items' => ['nope']], ['items' => []], ['days' => []], ['days' => [8]], ['time' => '25:00']] as $wrong) {
        $this->putJson('/schedules', schedulePayload($wrong))->assertUnprocessable();
    }
});

test('nothing runs while the switch is off', function () {
    scheduledOwner();
    switchSchedules(false);
    $this->travelTo(TUESDAY_NOON);

    ScheduledSyncs::run();

    expect(runs())->toBe(0);
});

test('a due schedule runs once, marked scheduled, as whoever set it', function () {
    $owner = scheduledOwner();
    $this->travelTo(TUESDAY_NOON);

    ScheduledSyncs::run();
    ScheduledSyncs::run();
    $this->travel(2)->minutes();
    ScheduledSyncs::run();

    expect(runs())->toBe(1)
        ->and(DB::table('sync_runs')->first())->item->toBe('mplf-white')->user_id->toBe($owner->id)->scheduled->toBe(1)->status->toBe('test');

    $row = feedRows(userWith('view syncs'), '/syncs')[0];

    expect($row['by'])->toContain('(scheduled)');
});

test('nothing runs on another day, before the time, or long after it', function (string $utc) {
    scheduledOwner();
    $this->travelTo($utc);

    ScheduledSyncs::run();

    expect(runs())->toBe(0);
})->with([
    'Wednesday noon' => '2026-12-02 04:00:00',
    'a minute early' => '2026-12-01 03:59:00',
    'ten minutes late' => '2026-12-01 04:10:00',
]);

test('a schedule stops when whoever set it may no longer run it', function () {
    $owner = scheduledOwner();
    $owner->revokePermissionTo('run-white mplf');
    $this->travelTo(TUESDAY_NOON);

    ScheduledSyncs::run();

    expect(DB::table('sync_runs')->first())->status->toBe('cancelled')->message->toContain('may no longer run it');
});

test('a sync that is already waiting is not queued again', function () {
    Queue::fake();
    $owner = scheduledOwner();
    $this->travelTo(TUESDAY_NOON);
    SyncRun::queue(['mplf-white'], $owner->id);

    ScheduledSyncs::run();

    Queue::assertPushed(RunSync::class, 1);
    expect(DB::table('sync_runs')->where('status', 'cancelled')->value('message'))->toContain('already queued or running');
});

test('turning the switch off also stops a scheduled run that is still waiting', function () {
    Queue::fake();
    scheduledOwner();
    $this->travelTo(TUESDAY_NOON);
    ScheduledSyncs::run();
    switchSchedules(false);

    (new RunSync(DB::table('sync_runs')->value('id')))->handle();

    expect(DB::table('sync_runs')->first())->status->toBe('cancelled')->message->toContain('switched off');
});

test('System Configuration turns scheduled syncs on and off', function () {
    $admin = userWith('view system configuration', 'edit system configuration');
    $this->actingAs($admin);

    expect(ScheduledSyncs::allowed())->toBeFalse();

    $this->put('/system-configuration', ['name' => 'Hub', 'scheduled_syncs' => '1'])->assertSessionHasNoErrors();
    expect(ScheduledSyncs::allowed())->toBeTrue();

    // An unticked box sends nothing.
    $this->put('/system-configuration', ['name' => 'Hub'])->assertSessionHasNoErrors();
    expect(ScheduledSyncs::allowed())->toBeFalse();
});

test('the Test mode switch wins over .env once saved, and a running worker follows it', function () {
    config(['mergepoint.test_mode' => true]);
    $this->actingAs(userWith('view system configuration', 'edit system configuration', 'view syncs'));

    expect(MergePoint::testMode())->toBeTrue(); // nothing saved yet: .env decides

    $this->put('/system-configuration', ['name' => 'Hub', 'test_mode' => '0'])->assertSessionHasNoErrors();
    expect(MergePoint::testMode())->toBeFalse();
    $this->get('/syncs')->assertDontSee('Test mode is on');

    // A save that does not carry the field leaves the mode alone.
    $this->put('/system-configuration', ['name' => 'Hub'])->assertSessionHasNoErrors();
    expect(MergePoint::testMode())->toBeFalse();

    config(['mergepoint.test_mode' => false]);
    $this->put('/system-configuration', ['name' => 'Hub', 'test_mode' => '1'])->assertSessionHasNoErrors();
    expect(MergePoint::testMode())->toBeTrue();
    $this->get('/syncs')->assertSee('Test mode is on');
});

test('the feed carries what the Type, Schedule and Day filters test', function () {
    scheduledOwner();
    $viewer = userWith('view schedules');

    $rows = collect(feedRows($viewer, '/schedules'))->keyBy('sync');

    expect($rows['MPLF White'])->toMatchArray(['page' => 'epp', 'on' => true, 'days' => 'Tue'])
        ->and($rows['MPLF Planning'])->toMatchArray(['page' => 'planning', 'on' => false, 'days' => '']);
});

test('the page warns until the scheduler has checked in', function () {
    switchSchedules(true);
    $this->actingAs(userWith('view schedules'));

    $this->get('/schedules')->assertSee('data-alive="0"', false);
    $this->getJson('/schedules/log')->assertOk()->assertJson(['alive' => false, 'checked' => null]);

    ScheduledSyncs::run();

    $this->get('/schedules')->assertSee('data-alive="1"', false);
    $this->getJson('/schedules/log')->assertJson(['alive' => true]);
});

test('the scheduler log says what happened, and once why a schedule did not fire', function () {
    $owner = scheduledOwner();
    $this->travelTo(TUESDAY_NOON);
    ScheduledSyncs::run();

    SyncSchedule::saveFor('mplf-brown', false, [2], '12:00', $owner->id);
    ScheduledSyncs::run();
    ScheduledSyncs::run();

    $text = $this->actingAs(userWith('view schedules'))->getJson('/schedules/log')->json('text');

    expect($text)->toContain('MPLF White: queued')
        ->and(substr_count($text, 'MPLF Brown: its time (12:00) has come, but this schedule is off.'))->toBe(1);

    $this->actingAs(userWith())->getJson('/schedules/log')->assertForbidden();
});

test('the log says when the master switch is what stopped a schedule', function () {
    scheduledOwner();
    switchSchedules(false);
    $this->travelTo(TUESDAY_NOON);

    ScheduledSyncs::run();

    expect(implode(' ', ScheduledSyncs::logLines()))->toContain('switched off in System Configuration');
});

test('saving says whether the schedule is on', function () {
    switchSchedules(true);
    $this->actingAs(userWith('edit schedules', 'run-white mplf'));

    $this->putJson('/schedules', schedulePayload())->assertJson(['message' => 'Schedule saved and turned on.']);
    $this->putJson('/schedules', schedulePayload(['enabled' => 0]))->assertJson(['message' => 'Schedule saved, but it is OFF, so it will not run.']);
});

test('several syncs take one schedule, farms 3 minutes apart in catalogue order', function () {
    switchSchedules(true);
    $this->actingAs(userWith('edit schedules', 'run-white mplf', 'run-brown mplf', 'run-white clf'));

    $this->putJson('/schedules', schedulePayload(['items' => ['clf-white', 'mplf-white']]))
        ->assertJson(['message' => '2 schedules saved and turned on. Times: 12:00 to 12:03, 3 minutes apart.']);

    expect(DB::table('sync_schedules')->pluck('time', 'item')->all())->toEqual(['clf-white' => '12:03', 'mplf-white' => '12:00']);

    // One farm's two colours share the time.
    $this->putJson('/schedules', schedulePayload(['items' => ['mplf-white', 'mplf-brown'], 'time' => '23:59']))->assertOk();
    expect(DB::table('sync_schedules')->where('item', 'mplf-brown')->value('time'))->toBe('23:59');

    // Past midnight, or one sync that is not theirs, saves nothing.
    $this->putJson('/schedules', schedulePayload(['items' => ['mplf-white', 'clf-white'], 'time' => '23:58']))->assertUnprocessable();
    $this->putJson('/schedules', schedulePayload(['items' => ['mplf-white', 'clf-brown'], 'time' => '08:00']))->assertForbidden();
    expect(DB::table('sync_schedules')->where('item', 'mplf-white')->value('time'))->toBe('23:59');
});

test('with the switch off, Schedules is neither shown nor reachable', function () {
    switchSchedules(false);
    $this->actingAs(userWith('view schedules', 'edit schedules', 'run-white mplf'));

    $this->get('/schedules')->assertNotFound();
    $this->getJson('/schedules/log')->assertNotFound();
    $this->putJson('/schedules', schedulePayload())->assertNotFound();
    $this->get('/dashboard')->assertDontSee('href="'.route('schedules.index').'"', false)->assertDontSee('Schedules on');

    switchSchedules(true);
    $this->get('/dashboard')->assertSee('href="'.route('schedules.index').'"', false);

    expect(DB::table('sync_schedules')->count())->toBe(0);
});

test('the scheduler is registered to run every minute', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('scheduled-syncs')->assertSuccessful();
});
