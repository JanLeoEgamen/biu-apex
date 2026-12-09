<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\SyncRun;
use App\Support\MergePoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

class SyncController extends Controller implements HasMiddleware
{
    public const STATUS_COLOURS = [
        'queued' => 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-200',
        'running' => 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/50 dark:text-indigo-200',
        'success' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-200',
        'failed' => 'bg-rose-100 text-rose-700 dark:bg-rose-900/50 dark:text-rose-200',
        'test' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/50 dark:text-amber-200',
        'stopping' => 'bg-orange-100 text-orange-700 dark:bg-orange-900/50 dark:text-orange-200',
        'cancelled' => 'bg-slate-200 text-slate-600 dark:bg-slate-600 dark:text-slate-200',
    ];

    // Seeing any of the pages needs `view syncs`; each item also has its own permission, checked in
    // store() and cancel().
    public static function middleware(): array
    {
        return [
            new Middleware('permission:view syncs', only: ['index', 'farmPlanning', 'dailyFarm', 'dataUpdates','log','store', 'cancel']),
        ];
    }

    // EPP Sync.
    public function index(Request $request)
    {
        return $this->page($request, 'epp');
    }

    public function farmPlanning(Request $request)
    {
        return $this->page($request, 'planning');
    }

    public function dailyFarm(Request $request)
    {
        return $this->page($request, 'daily');
    }

    public function dataUpdates(Request $request)
    {
        return $this->page($request, 'updates');
    }

    // Display one of the sync pages, and its history feed for the AJAX request.
    private function page(Request $request, string $page)
    {
        if ($request->ajax()) {
            return $this->history($page);
        }

        // Only this page's items, and only what this person may run.
        $items = collect(SyncRun::items())->filter(fn (array $item) => $item['page'] === $page
            && $request->user()->can($item['permission']));
        $today = now(config('mergepoint.timezone'));

        return view('syncs.index', [
            'page' => $page,
            'farms' => $items->where('page', 'epp')->whereNotNull('farm')->groupBy('farm', preserveKeys: true),
            // One card and Run button each.
            'cards' => $items->whereIn('page', ['planning', 'daily']),
            'canRefresh' => $items->has(SyncRun::REFRESH),
            'canBuyEggs' => $items->has(SyncRun::EGG_PURCHASE),
            'canUpdateDtr' => $items->has(SyncRun::DTR_STS),
            'today' => $today->toDateString(),
            'yesterday' => $today->copy()->subDay()->toDateString(),
            'testMode' => MergePoint::testMode(),
            'period' => self::period($page),
            // The history's Sync filter: every item of the page, since the history shows them all.
            'syncNames' => array_values(array_column(
                array_filter(SyncRun::items(), fn (array $item) => $item['page'] === $page), 'label',
            )),
        ]);
    }

    // The month a run from this page replaces, or null where a run has no month.
    private static function period(string $page): ?string
    {
        return in_array($page, SyncRun::MONTHLY_PAGES, true) ? now(config('mergepoint.timezone'))->format('F Y') : null;
    }

    // What the cards show: each item's last run, which items cannot be queued now, and the month
    // (so a page left open over a month end does not name the old one).
    private function cardStatus(string $page): array
    {
        $onPage = array_filter(SyncRun::items(), fn (array $item) => $item['page'] === $page);
        $items = array_keys($onPage);

        return [
            'period' => self::period($page),
            'busy' => array_values(SyncRun::unfinishedAmong($items)),
            'last' => SyncRun::latestPerItem($items)->map(fn (object $run) => [
                'id' => (int) $run->id,
                'label' => $onPage[$run->item]['label'],
                'status' => $run->status,
                'when' => Carbon::parse($run->created_at)->setTimezone(config('mergepoint.timezone'))->format('M j H:i'),
                'by' => (User::fullName($run->first_name, $run->last_name) ?: $run->email).($run->scheduled ? ' (scheduled)' : ''),
            ]),
        ];
    }

    // The live log: one run (`?run=`), else the last 10 of a page (`?page=`, default `epp`), oldest
    // first. The page polls this, and shows it as plain text (`text`) or as a table with one row per line (`rows`).
    public function log(Request $request): JsonResponse
    {
        $request->validate(['run' => ['nullable', 'integer'], 'page' => ['nullable', Rule::in(SyncRun::PAGES)]]);

        $items = SyncRun::items();
        $runs = ($request->filled('run')
            ? SyncRun::latest(1, $request->integer('run'))
            : SyncRun::latest(10, page: $request->input('page', 'epp'))->reverse()
        )->map(function (object $run) use ($items) {
            $run->label = $items[$run->item]['label'] ?? $run->item;
            $run->by = (User::fullName($run->first_name, $run->last_name) ?: $run->email).($run->scheduled ? ' (scheduled)' : '');
            $run->log ??= $run->status === 'queued' ? "Waiting for the queue worker...\n" : '';

            return $run;
        });

        return response()->json([
            'text' => $runs->map(fn (object $run) => "=== {$run->label} | {$run->by} | {$run->status} ===\n{$run->log}")->implode("\n"),
            'rows' => $runs->flatMap(fn (object $run) => array_map(
                // A line is "H:i:s  message"; the waiting note has no time.
                fn (string $line) => [
                    'run' => (int) $run->id,
                    'time' => preg_match('/^\d\d:\d\d:\d\d  /', $line) ? substr($line, 0, 8) : '',
                    'sync' => $run->label,
                    'by' => $run->by,
                    'status' => $run->status,
                    'message' => preg_replace('/^\d\d:\d\d:\d\d  /', '', $line),
                ],
                array_values(array_filter(explode("\n", $run->log))),
            ))->values(),
            'unfinished' => $runs->contains(fn (object $run) => in_array($run->status, SyncRun::UNFINISHED, true)),
            ...($request->filled('run') ? [] : $this->cardStatus($request->input('page') ?? 'epp')),
        ]);
    }

    // Queue one or more syncs. All or nothing: one item you may not run refuses the whole request.
    public function store(Request $request): JsonResponse
    {
        $items = SyncRun::items();

        $validated = $request->validate([
            'scripts' => ['required', 'array'],
            'scripts.*' => ['string', 'distinct', Rule::in(array_keys($items))],
            'date' => [
                Rule::requiredIf(in_array(SyncRun::DTR_STS, (array) $request->input('scripts'), true)),
                'nullable', 'date_format:Y-m-d', 'before_or_equal:'.now(config('mergepoint.timezone'))->toDateString(),
            ],
            // The month an EPP or planning run replaces; absent means the current one.
            'period' => ['nullable', 'date_format:Y-m', 'after_or_equal:2000-01', 'before_or_equal:'.now(config('mergepoint.timezone'))->format('Y-m')],
        ]);
        $scripts = $validated['scripts'];

        foreach ($scripts as $script) {
            if (! $request->user()->can($items[$script]['permission'])) {
                return $this->errorResponse('You do not have permission to run '.$items[$script]['label'].'.', 403);
            }
        }

        if (! SyncRun::queue($scripts, $request->user()->id, date: $validated['date'] ?? null, period: $validated['period'] ?? null)) {
            return $this->errorResponse('This sync is already queued or running. Wait for it to finish.');
        }

        AuditLog::record(
            'Queued a sync',
            implode(', ', array_map(fn (string $script) => $items[$script]['label'], $scripts)),
            collect(['date' => $validated['date'] ?? null, 'month' => $validated['period'] ?? null])
                ->filter()->map(fn (string $value) => [null, $value])->all(),
        );

        $gap = SyncRun::gapMinutes($scripts);

        return $this->successResponse($gap
            ? "Syncs queued, starting $gap minutes apart. Follow them in the history below."
            : 'Sync queued. Follow it in the history below.');
    }

    // Cancel a waiting run, or ask a running one to stop. Whoever may run the item may stop it.
    public function cancel(Request $request, $id): JsonResponse
    {
        $run = SyncRun::findById((int) $id);

        if (! $run) {
            return $this->errorResponse('Run not found.', 404);
        }

        $item = SyncRun::items()[$run->item] ?? null;

        if (! $item || ! $request->user()->can($item['permission'])) {
            return $this->errorResponse('You do not have permission to stop this sync.', 403);
        }

        $outcome = SyncRun::cancel($run->id);

        if (! $outcome) {
            return $this->errorResponse('This run has already finished.');
        }

        SyncRun::addLog($run->id, ($outcome === 'cancelled' ? 'Cancelled' : 'Stop requested').' by '.$request->user()->name, fromWorker: false);

        AuditLog::record($outcome === 'cancelled' ? 'Cancelled a sync' : 'Stopped a sync', $item['label']);

        return $this->successResponse($outcome === 'cancelled'
            ? 'Run cancelled.'
            : 'Stop requested. A request already sent to MergePoint cannot be taken back.');
    }

    private function history(string $page): JsonResponse
    {
        $items = SyncRun::items();
        $timezone = config('mergepoint.timezone');

        return DataTables::collection(SyncRun::latest(page: $page))
            ->skipPaging()
            ->addColumn('queued', fn (object $run) => Carbon::parse($run->created_at)->setTimezone($timezone)->format('Y-m-d H:i'))
            ->addColumn('sync', fn (object $run) => $items[$run->item]['label'] ?? $run->item)
            ->addColumn('by', fn (object $run) => (User::fullName($run->first_name, $run->last_name) ?: $run->email).($run->scheduled ? ' (scheduled)' : ''))
            ->addColumn('period', fn (object $run) => $run->sync_date
                ?? ($run->item === SyncRun::REFRESH || ($items[$run->item]['page'] ?? null) === 'daily' ? '' : sprintf('%d-%02d', $run->year, $run->month)))
            ->addColumn('state', fn (object $run) => '<span class="rounded-full px-2.5 py-0.5 text-xs font-semibold '
                .(self::STATUS_COLOURS[$run->status] ?? '').'">'.e(ucfirst($run->status)).'</span>')
            ->addColumn('details', fn (object $run) => $run->message
                ?? ($run->rows_inserted === null ? '' : $run->rows_inserted.' inserted, '.(int) $run->rows_deleted.' replaced'))
            ->addColumn('action', function (object $run) use ($items) {
                $item = $items[$run->item] ?? null;
                $buttons = '<button type="button" data-row-action="log" data-run-id="'.(int) $run->id.'"'
                    .' data-name="'.e($item['label'] ?? $run->item).'" class="row-btn row-btn-edit">'.e(__('Log')).'</button>';

                // Stop only on an unfinished run of something you may run.
                if ($item && in_array($run->status, SyncRun::UNFINISHED, true) && auth()->user()->can($item['permission'])) {
                    $buttons .= ' <button type="button" data-row-action="stop" data-cancel-url="'.e(route('syncs.cancel', $run->id)).'"'
                        .' data-loading-label="'.e(__('Stopping...')).'" class="row-btn row-btn-delete">'.e(__('Stop')).'</button>';
                }

                return $buttons;
            })
            // The page keeps refreshing while any row says so.
            ->addColumn('unfinished', fn (object $run) => in_array($run->status, SyncRun::UNFINISHED, true))
            ->only(['queued', 'sync', 'by', 'period', 'state', 'details', 'unfinished', 'action', 'status', 'scheduled'])
            // Only these two are built here; every other column is escaped by DataTables.
            ->rawColumns(['state', 'action'])
            ->toJson();
    }
}
