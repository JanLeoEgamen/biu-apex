<?php

namespace App\Models;

use App\Jobs\RunSync;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// One run of a sync: who asked for it, what for, and how it ended. Also the catalogue of what can be run.
class SyncRun
{
    protected const TABLE = 'sync_runs';

    public const REFRESH = 'refresh-summaries';

    public const EGG_PURCHASE = 'egg-purchase';

    public const DTR_STS = 'dtr-sts';

    // The pages an item can be run from; each shows only its own items' log and history.
    public const PAGES = ['epp', 'planning', 'daily', 'updates'];

    public const UNFINISHED = ['queued', 'running', 'stopping'];

    // The pages whose runs replace a month, which can be picked there.
    public const MONTHLY_PAGES = ['epp', 'planning'];

    // Items outside those pages that also take a picked month: the summaries are refreshed for it.
    public const MONTHLY_ITEMS = [self::REFRESH];

    // Longer than a live run ever goes without logging (the 300s sync call): past it the worker is gone.
    private const SILENT_MINUTES = 11;

    // The scripts' wait between farms.
    private const GAP_MINUTES = 3;

    // Everything that can be run, keyed by the value stored in `item`.
    public static function items(): array
    {
        $items = [];

        foreach (array_keys(config('mergepoint.farms')) as $farm) {
            foreach (config('mergepoint.tabs') as $colour => $tab) {
                if (in_array($colour, config("mergepoint.missing_tabs.$farm", []), true)) {
                    continue;
                }

                $items["$farm-$colour"] = [
                    'label' => strtoupper($farm).' '.ucfirst($colour),
                    'permission' => "run-$colour $farm",
                    'farm' => $farm,
                    'tab' => $tab,
                    'page' => 'epp',
                ];
            }
        }

        foreach (array_keys(config('mergepoint.farms')) as $farm) {
            $items["$farm-planning"] = [
                'label' => strtoupper($farm).' Planning',
                'permission' => "run-planning $farm",
                'farm' => $farm,
                'tab' => config('mergepoint.planning_tab'),
                'page' => 'planning',
            ];
        }

        foreach (config('mergepoint.daily_jobs') as $key => $job) {
            $items["$key-daily"] = [
                'label' => $job['label'].' Daily',
                'permission' => 'run-daily '.$job['farm'],
                'farm' => $job['farm'],
                'tab' => $job['tab'],
                'sheet' => $job['sheet'],
                'page' => 'daily',
            ];
        }

        $items[self::EGG_PURCHASE] = [
            'label' => 'Egg purchase',
            'permission' => 'run egg purchase',
            'farm' => null,
            'tab' => null,
            'page' => 'epp',
        ];

        $items[self::DTR_STS] = [
            'label' => 'DTR STS update',
            'permission' => 'run dtr sts',
            'farm' => null,
            'tab' => null,
            'page' => 'updates',
        ];

        // Last, so at the same scheduled time the summaries are refreshed after the data is in.
        $items[self::REFRESH] = [
            'label' => 'Refresh reporting summaries',
            'permission' => 'run reporting summaries',
            'farm' => null,
            'tab' => null,
            'page' => 'updates',
        ];

        return $items;
    }

    // Minutes between each of these syncs: none for a single farm (its Both button), else the gap.
    public static function gapMinutes(array $keys): int
    {
        // A daily job (it has a sheet) counts by itself: MPLF has two. Anything else counts by farm.
        $units = array_filter(array_map(function (string $key) {
            $item = self::items()[$key];

            return isset($item['sheet']) ? $key : $item['farm'];
        }, $keys));

        return count(array_unique($units)) > 1 ? self::GAP_MINUTES : 0;
    }

    // The newest runs (or just one) with the name of who asked, for the history table and the log.
    // `$page`: only the runs of that page's items (see PAGES).
    public static function latest(int $limit = 200, ?int $runId = null, ?string $page = null): Collection
    {
        $onPage = array_keys(array_filter(self::items(), fn (array $item) => $item['page'] === $page));

        return DB::table(self::TABLE)
            ->when($runId, fn ($query) => $query->where(self::TABLE.'.id', $runId))
            ->when($page, fn ($query) => $query->whereIn('item', $onPage))
            ->join('users', 'users.id', '=', self::TABLE.'.user_id')
            ->select([self::TABLE.'.*', 'users.first_name', 'users.last_name', 'users.email'])
            ->orderByDesc(self::TABLE.'.id')
            ->limit($limit)
            ->get();
    }

    // The newest run of each of these items (an item never run is absent), keyed by item.
    public static function latestPerItem(array $items): Collection
    {
        $newest = DB::table(self::TABLE)->whereIn('item', $items)->groupBy('item')->selectRaw('max(id)');

        return DB::table(self::TABLE)
            ->whereIn(self::TABLE.'.id', $newest)
            ->join('users', 'users.id', '=', self::TABLE.'.user_id')
            ->select([self::TABLE.'.*', 'users.first_name', 'users.last_name', 'users.email'])
            ->get()
            ->keyBy('item');
    }

    // How many runs of each status were queued since `$since`, as status => count.
    public static function countByStatusSince(CarbonInterface $since): Collection
    {
        return DB::table(self::TABLE)
            ->where('created_at', '>=', $since)
            ->groupBy('status')
            ->selectRaw('status, count(*) as total')
            ->pluck('total', 'status');
    }

    public static function findById(int $runId): ?object
    {
        return DB::table(self::TABLE)->where('id', $runId)->first();
    }

    // Which of these items already have a run waiting or running?
    // Dead runs are closed first, so opening a sync page or running again clears them.
    public static function unfinishedAmong(array $items): array
    {
        // One read of the few unfinished runs: the update is only sent when one of them is dead.
        $open = DB::table(self::TABLE)->whereIn('status', self::UNFINISHED)->get(['item', 'status', 'created_at', 'updated_at']);
        $silentSince = now()->subMinutes(self::SILENT_MINUTES);
        $dead = fn (object $run) => $run->status !== 'queued' && Carbon::parse($run->updated_at)->lt($silentSince);

        if ($open->contains($dead)) {
            self::closeDead();
        }

        return $open->reject($dead)
            ->filter(fn (object $run) => in_array($run->item, $items, true) && Carbon::parse($run->created_at)->gt(now()->subHours(2)))
            ->pluck('item')
            ->all();
    }

    // Record and queue a run of each item, all or nothing: false when one is already queued or running.
    // The lock makes that check and the insert one step, so two clicks cannot both pass.
    public static function queue(array $items, int $userId, bool $scheduled = false, ?string $date = null, ?string $period = null): bool
    {
        $runIds = Cache::lock('sync-queue', 10)->block(5, function () use ($items, $userId, $scheduled, $date, $period) {
            if (self::unfinishedAmong($items)) {
                return null;
            }

            return array_map(fn (string $item) => self::createRun($item, $userId, $scheduled, $date, $period), $items);
        });

        $gap = self::gapMinutes($items);

        foreach ($runIds ?? [] as $position => $runId) {
            $startsAt = now(config('mergepoint.timezone'))->addMinutes($position * $gap);

            if ($position && $gap) {
                self::addLog($runId, 'Waiting its turn, starts at about '.$startsAt->format('H:i').'.', fromWorker: false);
            }

            RunSync::dispatch($runId)->delay($startsAt);
        }

        return $runIds !== null;
    }

    // A scheduled run that did not happen still shows in the history, with the reason.
    public static function recordSkipped(string $item, int $userId, string $reason): void
    {
        $runId = self::createRun($item, $userId, true);

        self::addLog($runId, $reason);
        self::finish($runId, ['status' => 'cancelled', 'message' => $reason]);
    }

    // `$date` (Y-m-d) matters only to DTR STS. Without one (a scheduled run) it is for yesterday.
    // `$period` (Y-m) matters only to the MONTHLY_PAGES items and MONTHLY_ITEMS; everything else is for the current month.
    public static function createRun(string $item, int $userId, bool $scheduled = false, ?string $date = null, ?string $period = null): int
    {
        $today = now(config('mergepoint.timezone'));
        $picked = in_array(self::items()[$item]['page'], self::MONTHLY_PAGES, true) || in_array($item, self::MONTHLY_ITEMS, true);
        $month = $period && $picked ? Carbon::createFromFormat('!Y-m', $period) : $today;
        $now = now();

        return (int) DB::table(self::TABLE)->insertGetId([
            'item' => $item,
            'user_id' => $userId,
            'scheduled' => $scheduled,
            'year' => $month->year,
            'month' => $month->month,
            'sync_date' => $item === self::DTR_STS ? ($date ?? $today->copy()->subDay()->toDateString()) : null,
            'status' => 'queued',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    // Starts a run only if it is still queued: not cancelled, and not already delivered once.
    public static function markRunning(int $runId): bool
    {
        return DB::table(self::TABLE)
            ->where('id', $runId)
            ->where('status', 'queued')
            ->update(['status' => 'running', 'started_at' => now(), 'updated_at' => now()]) === 1;
    }

    // A queued run ends here. A running one is asked to stop, which the job can only do before it has
    // sent the request. Returns 'cancelled', 'stopping', or null when the run had already finished.
    public static function cancel(int $runId): ?string
    {
        $run = fn () => DB::table(self::TABLE)->where('id', $runId);
        $cancelled = ['status' => 'cancelled', 'finished_at' => now(), 'updated_at' => now()];

        if ($run()->where('status', 'queued')->update([...$cancelled, 'message' => 'Cancelled before it started.'])) {
            return 'cancelled';
        }

        if (self::closeDead($runId)) {
            return 'cancelled';
        }

        // updated_at is left alone, or pressing Stop again would keep a dead run looking alive.
        $run()->where('status', 'running')->update(['status' => 'stopping']);

        return self::stopRequested($runId) ? 'stopping' : null;
    }

    // A silent worker is a dead one: close its run (or every such run) so the item can be run again.
    private static function closeDead(?int $runId = null): int
    {
        return DB::table(self::TABLE)
            ->when($runId, fn ($query) => $query->where('id', $runId))
            ->whereIn('status', ['running', 'stopping'])
            ->where('updated_at', '<', now()->subMinutes(self::SILENT_MINUTES))
            ->update([
                'status' => 'cancelled',
                'message' => 'Closed: the worker stopped responding. Check the data before running again.',
                'finished_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public static function stopRequested(int $runId): bool
    {
        return DB::table(self::TABLE)->where('id', $runId)->where('status', 'stopping')->exists();
    }

    // Append one timestamped line to the run's log. Never pass a token, secret or sheet id.
    // Only the worker's lines count as a sign of life (updated_at, see cancel).
    public static function addLog(int $runId, string $line, bool $fromWorker = true): void
    {
        DB::update(
            'update '.self::TABLE." set log = concat(coalesce(log, ''), ?), updated_at = if(?, ?, updated_at) where id = ?",
            [now(config('mergepoint.timezone'))->format('H:i:s').'  '.Str::limit(Str::squish($line), 500)."\n", (int) $fromWorker, now(), $runId],
        );
    }

    // $result: status, and optionally rows_inserted, rows_deleted, message.
    public static function finish(int $runId, array $result): void
    {
        self::updateRun($runId, [...$result, 'finished_at' => now()]);
    }

    protected static function updateRun(int $runId, array $values): void
    {
        DB::table(self::TABLE)->where('id', $runId)->update([...$values, 'updated_at' => now()]);
    }
}
