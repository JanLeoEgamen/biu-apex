<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\SyncRun;
use App\Models\SyncSchedule;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

// The scheduled syncs. routes/console.php calls run() every minute.
class ScheduledSyncs
{
    // System Configuration's master switch ('1' = on; off until someone turns it on).
    public const SETTING = 'scheduled_syncs';

    private const HEARTBEAT = 'scheduler.heartbeat';

    private const LOG = 'scheduler.log';

    // shortcut: the scheduler log is the last 200 lines in the cache, and cache:clear empties it; give
    // it a table if it ever has to be kept. The runs themselves are kept in sync_runs.
    private const LOG_LINES = 200;

    // How late a run may still start. A server that was down longer skips it rather than surprise.
    private const LATE_MINUTES = 10;

    public static function allowed(): bool
    {
        return (Setting::values()[self::SETTING] ?? '0') === '1';
    }

    // When the scheduler process last checked in, or null if it never has.
    public static function lastChecked(): ?CarbonInterface
    {
        $at = (int) Cache::get(self::HEARTBEAT, 0);

        return $at ? Carbon::createFromTimestamp($at, config('mergepoint.timezone')) : null;
    }

    // Has it checked in lately? The Schedules page warns when it has not.
    public static function alive(): bool
    {
        return now()->timestamp - (int) Cache::get(self::HEARTBEAT, 0) < 180;
    }

    // What the scheduler did, oldest first.
    public static function logLines(): array
    {
        return Cache::get(self::LOG, []);
    }

    public static function run(): void
    {
        Cache::forever(self::HEARTBEAT, now()->timestamp);

        $allowed = self::allowed();
        $now = now(config('mergepoint.timezone'));
        $schedules = SyncSchedule::getAll();

        // In catalogue order, so a farm's White is queued before its Brown.
        foreach (SyncRun::items() as $key => $item) {
            $schedule = $schedules->get($key);

            if (! $schedule || ! in_array((string) $now->dayOfWeekIso, explode(',', $schedule->days), true)) {
                continue;
            }

            $due = $now->copy()->setTimeFromTimeString($schedule->time);

            if ($now->lt($due) || $now->gte($due->copy()->addMinutes(self::LATE_MINUTES))) {
                continue;
            }

            $slot = $due->format('Y-m-d H:i');

            // A schedule that will not fire says why, once per slot.
            if (! $schedule->enabled || ! $allowed) {
                if (Cache::add("scheduler.noted.{$key}.{$slot}", true, 3600)) {
                    self::note($item['label'].': its time ('.$schedule->time.') has come, but '.($schedule->enabled
                        ? 'scheduled syncs are switched off in System Configuration.'
                        : 'this schedule is off.'));
                }

                continue;
            }

            if (! SyncSchedule::claim($schedule->id, $slot)) {
                continue;
            }

            // Whoever set it must still be allowed to: a removed role or account stops its schedules.
            $owner = User::find($schedule->user_id);

            if (! $owner?->can('edit schedules') || ! $owner->can($item['permission'])) {
                self::skip($key, $item['label'], $schedule->user_id, 'whoever set this schedule may no longer run it.');
            } elseif (SyncRun::queue([$key], $owner->id, scheduled: true)) {
                self::note($item['label'].': queued (set by '.$owner->name.').');
            } else {
                self::skip($key, $item['label'], $owner->id, 'this sync was already queued or running.');
            }
        }
    }

    private static function skip(string $key, string $label, int $userId, string $why): void
    {
        SyncRun::recordSkipped($key, $userId, 'Skipped: '.$why);
        self::note($label.': skipped, '.$why);
    }

    private static function note(string $line): void
    {
        $lines = self::logLines();
        $lines[] = now(config('mergepoint.timezone'))->format('Y-m-d H:i:s').'  '.$line;

        Cache::forever(self::LOG, array_slice($lines, -self::LOG_LINES));
    }
}
