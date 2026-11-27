<?php

namespace App\Jobs;

use App\Models\SyncRun;
use App\Support\MergePoint;
use App\Support\ScheduledSyncs;
use App\Support\SyncStopped;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

// Runs one queued sync and records how it ended.
class RunSync implements ShouldQueue
{
    use Queueable;

    // Never retried by the queue: a sync deletes the period's rows and inserts them again.
    public int $tries = 1;

    // Must stay under queue.connections.database.retry_after, or a second worker picks the job up.
    public int $timeout = 600;

    public function __construct(public readonly int $runId) {}

    public function handle(): void
    {
        // A cancelled run, or a job delivered twice, does nothing.
        if (! SyncRun::markRunning($this->runId)) {
            return;
        }

        try {
            $result = $this->perform(SyncRun::findById($this->runId));

            if (SyncRun::stopRequested($this->runId)) {
                $this->log('Stop came too late: the run had already gone through.');
            }

            SyncRun::finish($this->runId, $result);
        } catch (SyncStopped) {
            $this->log('STOPPED before the request was sent. Nothing changed in MergePoint.');
            SyncRun::finish($this->runId, ['status' => 'cancelled', 'message' => 'Stopped before the request was sent to MergePoint.']);
        } catch (ConnectionException $exception) {
            // The exception text holds the full URL (sheet id included): it goes to the log only.
            report($exception);
            $this->recordFailure('Could not reach MergePoint (no reply or timed out). Check the data before running again.');
        } catch (Throwable $exception) {
            report($exception);
            $this->recordFailure($exception->getMessage());
        }
    }

    // The queue gave up on the job (for example it timed out).
    public function failed(?Throwable $exception): void
    {
        $this->recordFailure('The run stopped unexpectedly. Check the data before running again.');
    }

    private function log(string $line): void
    {
        SyncRun::addLog($this->runId, $line);
    }

    private function haltIfStopped(): void
    {
        if (SyncRun::stopRequested($this->runId)) {
            throw new SyncStopped;
        }
    }

    private function recordFailure(string $message): void
    {
        $this->log('ERROR '.$message);
        SyncRun::finish($this->runId, ['status' => 'failed', 'message' => Str::limit($message, 500)]);
    }

    private function perform(object $run): array
    {
        $item = SyncRun::items()[$run->item] ?? throw new RuntimeException('Unknown sync: '.$run->item);

        $this->log('START '.$item['label'].match (true) {
            $run->item === SyncRun::DTR_STS => ' date='.$run->sync_date,
            $run->item === SyncRun::REFRESH, $item['page'] === 'daily' => '',
            default => sprintf(' year=%d month=%02d', $run->year, $run->month),
        });

        // Switching scheduled syncs off also stops the ones already waiting in the queue.
        if ($run->scheduled && ! ScheduledSyncs::allowed()) {
            $this->log('Not run: scheduled syncs are switched off.');

            return ['status' => 'cancelled', 'message' => 'Not run: scheduled syncs are switched off.'];
        }

        if (MergePoint::testMode()) {
            $this->log('Test mode: nothing was sent to MergePoint.');

            return ['status' => 'test', 'message' => 'Test mode: nothing was sent to MergePoint.'];
        }

        if ($run->item === SyncRun::REFRESH) {
            MergePoint::refreshReportingSummaries($this->log(...), $this->haltIfStopped(...));
            $this->log('SUCCESS');

            return ['status' => 'success'];
        }

        $result = match ($run->item) {
            SyncRun::EGG_PURCHASE => MergePoint::syncEggPurchase($run->year, $run->month, $this->log(...), $this->haltIfStopped(...)),
            SyncRun::DTR_STS => MergePoint::updateDtrSts($run->sync_date, $this->log(...), $this->haltIfStopped(...)),
            default => $this->syncFarm($item, $run),
        };
        $this->log('SUCCESS rows_inserted='.($result['rows_inserted'] ?? '?').' rows_deleted='.($result['rows_deleted_for_sync_period'] ?? '?'));

        return [
            'status' => 'success',
            'rows_inserted' => $result['rows_inserted'] ?? null,
            'rows_deleted' => $result['rows_deleted_for_sync_period'] ?? null,
        ];
    }

    private function syncFarm(array $item, object $run): array
    {
        if ($item['page'] === 'daily') {
            $sheetId = config('mergepoint.daily_sheets.'.$item['sheet'])
                ?: throw new RuntimeException('Missing Google Sheet ID: '.$item['sheet']);

            return MergePoint::syncDailyFarm($sheetId, $item['tab'], $this->log(...), $this->haltIfStopped(...));
        }

        [$path,$sheets, $prefix] = $item['page'] === 'planning'
            ? ['/ingest/farm_planning', 'planning_sheets', 'FARM_PLANNING_']
            : ['/ingest/epp', 'farms', 'EPP_'];

        $sheetId = config("mergepoint.$sheets.".$item['farm'])
            ?: throw new RuntimeException('Missing Google Sheet ID: '.$prefix.strtoupper($item['farm']).'_GOOGLE_SHEET_ID');

        return MergePoint::syncSheet($path, $sheetId, $item['tab'], strtoupper($item['farm']), $run->year, $run->month, $this->log(...), $this->haltIfStopped(...));
    }
}
