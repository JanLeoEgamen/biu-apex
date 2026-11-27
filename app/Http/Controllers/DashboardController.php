<?php

namespace App\Http\Controllers;

use App\Models\SyncRun;
use App\Models\SyncSchedule;
use App\Support\MergePoint;
use App\Support\ScheduledSyncs;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    // Open to every signed-in user, so each block is read only for someone who may open its own page.
    public function index(Request $request)
    {
        $data = [];

        if ($request->user()->can('view syncs')) {
            // "Today" is the farms' day; created_at is stored in the app's timezone.
            $today = now(config('mergepoint.timezone'))->startOfDay()->setTimezone(config('app.timezone'));
            $items = SyncRun::items();

            $data = [
                'testMode' => MergePoint::testMode(),
                'items' => $items,
                'inProgress' => count(SyncRun::unfinishedAmong(array_keys($items))),
                'todayCounts' => SyncRun::countByStatusSince($today),
                'runs' => SyncRun::latest(8),
                'colours' => SyncController::STATUS_COLOURS,
            ];
        }

        if ($request->user()->can('view schedules')) {
            $data['schedules'] = [
                'on' => SyncSchedule::getAll()->where('enabled', true)->count(),
                'allowed' => ScheduledSyncs::allowed(),
                'alive' => ScheduledSyncs::alive(),
            ];
        }

        return view('dashboard', $data);
    }
}
