<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\SyncRun;
use App\Models\SyncSchedule;
use App\Models\User;
use App\Support\MergePoint;
use App\Support\ScheduledSyncs;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

class ScheduleController extends Controller implements HasMiddleware
{
    private const DAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    // Changing a schedule also needs the item's own permission, checked in update().
    public static function middleware(): array
    {
        return [
            // Switched off in System Configuration, the feature is not there at all.
            function (Request $request, Closure $next) {
                abort_unless(ScheduledSyncs::allowed(), 404);

                return $next($request);
            },
            new Middleware('permission:view schedules', only: ['index', 'log']),
            new Middleware('permission:edit schedules', only: ['update']),
        ];
    }

    // Display the page, and the table feed for its AJAX request.
    public function index(Request $request)
    {
        if ($request->ajax()) {
            return $this->feed($request);
        }

        return view('schedules.index', [
            'days' => self::DAYS,
            'schedulerAlive' => ScheduledSyncs::alive(),
            'testMode' => MergePoint::testMode(),
            // What the modal's "several at once" list offers.
            'schedulable' => array_filter(SyncRun::items(), fn (array $item) => $request->user()->can($item['permission'])),
        ]);
    }

    // The scheduler's own log and when it last checked in. The page polls this.
    public function log(): JsonResponse
    {
        return response()->json([
            'text' => implode("\n", ScheduledSyncs::logLines()),
            'checked' => ScheduledSyncs::lastChecked()?->format('H:i:s'),
            'alive' => ScheduledSyncs::alive(),
        ]);
    }

    // One set of days and a time for one item or many, all or nothing.
    public function update(Request $request): JsonResponse
    {
        $items = SyncRun::items();

        $validated = $request->validate([
            'items' => ['required', 'array'],
            'items.*' => ['string', 'distinct', Rule::in(array_keys($items))],
            'enabled' => ['boolean'],
            'days' => ['required', 'array'],
            'days.*' => ['integer', 'distinct', Rule::in(array_keys(self::DAYS))],
            'time' => ['required', 'date_format:H:i'],
        ]);

        // Scheduling a sync is running it, so nobody schedules what they may not run.
        foreach ($validated['items'] as $key) {
            if (! $request->user()->can($items[$key]['permission'])) {
                return $this->errorResponse('You do not have permission to run '.$items[$key]['label'].', so you cannot schedule it.', 403);
            }
        }

        // Catalogue order, so the staggered times do not depend on the order they were sent in.
        $keys = array_values(array_intersect(array_keys($items), $validated['items']));
        $gap = SyncRun::gapMinutes($keys);
        $first = Carbon::createFromFormat('H:i', $validated['time']);
        $last = $first->copy()->addMinutes((count($keys) - 1) * $gap);

        // Past midnight would mean the next weekday, not the chosen one.
        if (! $last->isSameDay($first)) {
            return $this->errorResponse("These start $gap minutes apart and would run past midnight. Choose an earlier time.");
        }

        $before = $this->describe($keys);

        DB::transaction(function () use ($request, $validated, $keys, $gap, $first) {
            foreach ($keys as $position => $key) {
                SyncSchedule::saveFor(
                    $key,
                    $request->boolean('enabled'),
                    array_map('intval', $validated['days']),
                    $first->copy()->addMinutes($position * $gap)->format('H:i'),
                    $request->user()->id,
                );
            }
        });

        AuditLog::record(
            'Changed schedules',
            implode(', ', array_map(fn (string $key) => $items[$key]['label'], $keys)),
            AuditLog::diff($before, $this->describe($keys)),
        );

        $one = count($keys) === 1;
        $what = $one ? 'Schedule' : count($keys).' schedules';
        $times = $gap ? ' Times: '.$first->format('H:i').' to '.$last->format('H:i').", $gap minutes apart." : '';

        // Saying which, because a saved schedule that is off looks set up and never runs.
        return $this->successResponse(($request->boolean('enabled')
            ? "$what saved and turned on."
            : "$what saved, but ".($one ? 'it is OFF, so it' : 'they are OFF, so they').' will not run.').$times);
    }

    // Each item's schedule in words, keyed by label, for the audit log.
    private function describe(array $keys): array
    {
        $items = SyncRun::items();
        $schedules = SyncSchedule::getAll();
        $described = [];

        foreach ($keys as $key) {
            if ($schedule = $schedules->get($key)) {
                $days = array_map(fn (string $day) => self::DAYS[(int) $day], explode(',', $schedule->days));
                $described[$items[$key]['label']] = ($schedule->enabled ? 'on' : 'off').', '.implode(' ', $days).' at '.$schedule->time;
            }
        }

        return $described;
    }

    // One row per item, scheduled or not.
    private function feed(Request $request): JsonResponse
    {
        $schedules = SyncSchedule::getAll();
        $user = $request->user();

        $rows = collect(SyncRun::items())->map(function (array $item, string $key) use ($schedules, $user) {
            $schedule = $schedules->get($key);
            $days = $schedule ? array_map('intval', explode(',', $schedule->days)) : [];
            $on = (bool) $schedule?->enabled;
            $action = '';

            if ($user->can('edit schedules') && $user->can($item['permission'])) {
                $action = '<button type="button" data-row-action="edit" data-item="'.e($key).'" data-name="'.e($item['label']).'"'
                    .' data-enabled="'.(int) (! $schedule || $on).'" data-days="'.e(json_encode($days)).'" data-time="'.e($schedule->time ?? '12:00').'"'
                    .' class="row-btn row-btn-edit">'.e(__('Edit')).'</button>';
            }

            return [
                'sync' => $item['label'],
                'state' => '<span class="rounded-full px-2.5 py-0.5 text-xs font-semibold '.($on
                    ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-200'
                    : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-200').'">'.e($on ? __('On') : __('Off')).'</span>',
                'days' => implode(', ', array_map(fn (int $day) => self::DAYS[$day], $days)),
                'time' => $schedule->time ?? '',
                'by' => $schedule ? (User::fullName($schedule->first_name, $schedule->last_name) ?: $schedule->email) : '',
                'action' => $action,
                // Not columns: what the Type and Schedule filters test.
                'page' => $item['page'],
                'on' => $on,
            ];
        })->values();

        return DataTables::collection($rows)
            ->skipPaging()
            // Only these two are built here; every other column is escaped by DataTables.
            ->rawColumns(['state', 'action'])
            ->toJson();
    }
}
