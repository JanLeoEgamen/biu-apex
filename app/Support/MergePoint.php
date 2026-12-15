<?php

namespace App\Support;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;

// The MergePoint API calls the team's Apps Script made. Every method throws on failure, and tells
// `$log` each step (never the token, the secret or a sheet id). `$beforeSend` runs right before a
// request leaves and may throw to stop it.
class MergePoint
{
    private const TOKEN_KEY = 'mergepoint.token';

    // MergePoint allows only a few requests a minute, so a 429 is waited out and tried again.
    private const RATE_LIMIT_ATTEMPTS = 4;

    // System Configuration's switch. Read from the database each time, so a running queue worker follows
    // it without a restart. Until someone saves it, MERGEPOINT_TEST_MODE (default true) decides.
    public static function testMode(): bool
    {
        $saved = Setting::fresh()['test_mode'] ?? null;

        return $saved === null ? (bool) config('mergepoint.test_mode') : $saved === '1';
    }

    // One farm's sheet tab into `/ingest/epp` or `/ingest/farm_planning`: both take the same fields.
    public static function syncSheet(string $path, string $sheetId, string $tab, string $farm, int $year, int $month, Closure $log, Closure $beforeSend): array
    {
        return self::call($log, $beforeSend, 'get', $path, [
            'googlesheet_id' => $sheetId,
            'sheetname' => $tab,
            'farm' => $farm,
            'year' => (string) $year,
            'month' => sprintf('%02d', $month),
            'mode' => 'sync',
            'connection' => config('mergepoint.connection'),
        ]);
    }

    // No farm, period or connection: the API takes only the sheet and its tab.
    public static function syncDailyFarm(string $sheetId, string $tab, Closure $log, Closure $beforeSend): array
    {
        return self::call($log, $beforeSend, 'get', '/ingest/dailyFarmOperations', [
            'googlesheet_id' => $sheetId,
            'sheetname' => $tab,
            'mode' => 'sync',
        ]);
    }

    // Not per farm and no sheet: only the period.
    public static function syncEggPurchase(int $year, int $month, Closure $log, Closure $beforeSend): array
    {
        return self::call($log, $beforeSend, 'get', '/ingest/egg_purchase', [
            'year' => (string) $year,
            'month' => sprintf('%02d', $month),
            'mode' => 'sync',
        ]);
    }

    // `$date` is Y-m-d.
    public static function updateDtrSts(string $date, Closure $log, Closure $beforeSend): array
    {
        return self::call($log, $beforeSend, 'post', '/mergepoint/dtr_sts/update', ['date' => $date]);
    }

    // The summaries of one month: `/refresh_reporting_summaries?year=2026&month=12`.
    public static function refreshReportingSummaries(int $year, int $month, Closure $log, Closure $beforeSend): array
    {
        return self::call($log, $beforeSend, 'post', '/refresh_reporting_summaries', [
            'year' => (string) $year,
            'month' => sprintf('%02d', $month),
        ]);
    }

    private static function call(Closure $log, Closure $beforeSend, string $method, string $path, array $query = []): array
    {
        $url = config('mergepoint.base_url').$path;
        $send = fn () => self::waitingOutRateLimit($log, function () use ($log, $beforeSend, $method, $path, $url, $query) {
            $token = self::token($log);
            $beforeSend();
            $log(strtoupper($method).' '.$path.' sent, waiting for MergePoint (it can no longer be stopped)...');

            $response = Http::withToken($token)
                ->timeout(300)
                ->send(strtoupper($method), $url, $query ? ['query' => $query] : []);
            $log('Response HTTP '.$response->status());

            return $response;
        });

        $response = $send();

        // The cached token was refused (expired or revoked): nothing ran, so get a new one and go again.
        if ($response->status() === 401) {
            $log('The saved token was refused, getting a new one');
            Cache::forget(self::TOKEN_KEY);
            $response = $send();
        }

        $result = $response->json();

        if (! $response->successful()) {
            throw new RuntimeException('HTTP '.$response->status().': '.($result['error'] ?? $response->body()));
        }

        if (($result['status'] ?? null) === 'error') {
            throw new RuntimeException($result['error'] ?? 'Unknown API error');
        }

        if (str_starts_with($path, '/ingest/') &&! is_array($result)) {
            throw new RuntimeException('The API response is not valid JSON.');
        }

        return is_array($result) ? $result : [];
    }

    // One token serves every run until shortly before it expires (24 hours). Encrypted, because the
    // cache is stored on disk or in a database table.
    private static function token(Closure $log): string
    {
        if ($cached = Cache::get(self::TOKEN_KEY)) {
            $log('Using the saved token');

            return decrypt($cached);
        }

        $credentials = [
            'client_id' => config('mergepoint.client_id'),
            'client_secret' => config('mergepoint.client_secret'),
        ];

        if (! $credentials['client_id'] || ! $credentials['client_secret']) {
            throw new RuntimeException('Missing MERGEPOINT_CLIENT_ID or MERGEPOINT_CLIENT_SECRET.');
        }

        // Retried only when no reply arrives, as the script did (5s, 10s, 15s).
        $log('Requesting a new token');

        $response = self::waitingOutRateLimit($log, fn (): Response => retry(
            [5000, 10000, 15000],
            fn () => self::tokenRequest()->post(config('mergepoint.base_url').'/token', $credentials),
            when: function ($exception) use ($log) {
                $log('No reply to the token request');

                return $exception instanceof ConnectionException;
            },
        ));
        $log('Token response HTTP '.$response->status());

        if (! $response->successful() || ! $response->json('access_token')) {
            // The body is not echoed: this message is shown to everyone who can see the history.
            throw new RuntimeException('MergePoint token request failed. HTTP '.$response->status());
        }

        Cache::put(self::TOKEN_KEY, encrypt($response->json('access_token')), now()->addHours(23));

        return $response->json('access_token');
    }

    private static function tokenRequest(): PendingRequest
    {
        return Http::asForm()->timeout(30);
    }

    // A 429 was turned away before doing anything, so sending it again is safe.
    private static function waitingOutRateLimit(Closure $log, callable $request): Response
    {
        for ($attempt = 1; ; $attempt++) {
            $response = $request();

            if ($response->status() !== 429 || $attempt === self::RATE_LIMIT_ATTEMPTS) {
                return $response;
            }

            // The server's Retry-After if it sends one (never more than a minute), else 20s.
            $seconds = min((int) $response->header('Retry-After') ?: 20, 60);
            $log('Too many requests (429), waiting '.$seconds.'s');
            Sleep::for($seconds)->seconds();
        }
    }
}
