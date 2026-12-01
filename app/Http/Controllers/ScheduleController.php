<?php

namespace App\Http\Controllers;

use App\Models\SyncRun;
use App\Models\SyncSchedule;
use App\Models\User;
use App\Support\MergePoint;
use App\Support\ScheduledSyncs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

class ScheduleController extends Controller implements HasMiddleware
{
    private const DAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    // Changing a schedule also needs the item's own permission, checked in update().
    public static function middleware(): array
    {
        return [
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
            'allowed' => ScheduledSyncs::allowed(),
            'schedulerAlive' => ScheduledSyncs::alive(),
            'testMode' => MergePoint::testMode(),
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

    public function update(Request $request): JsonResponse
    {
        $items = SyncRun::items();

        $validated = $request->validate([
            'item' => ['required', 'string', Rule::in(array_keys($items))],
            'enabled' => ['boolean'],
            'days' => ['required', 'array'],
            'days.*' => ['integer', 'distinct', Rule::in(array_keys(self::DAYS))],
            'time' => ['required', 'date_format:H:i'],
        ]);

        // Scheduling a sync is running it, so nobody schedules what they may not run.
        if (! $request->user()->can($items[$validated['item']]['permission'])) {
            return $this->errorResponse('You do not have permission to run this sync, so you cannot schedule it.', 403);
        }

        SyncSchedule::saveFor(
            $validated['item'],
            $request->boolean('enabled'),
            array_map('intval', $validated['days']),
            $validated['time'],
            $request->user()->id,
        );

        // Saying which, because a saved schedule that is off looks set up and never runs.
        return $this->successResponse($request->boolean('enabled')
            ? 'Schedule saved and turned on.'
            : 'Schedule saved, but it is OFF, so it will not run.');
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
            ];
        })->values();

        return DataTables::collection($rows)
            ->skipPaging()
            // Only these two are built here; every other column is escaped by DataTables.
            ->rawColumns(['state', 'action'])
            ->toJson();
    }
}
