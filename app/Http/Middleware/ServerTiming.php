<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

// Opt-in answer to "why is this request slow?" (SERVER_TIMING=true), ported from Cucina. Adds a
// `Server-Timing` header that DevTools shows under Network -> the request -> Timing:
//
//   boot  = starting the framework, before the request reached the app
//   total = PHP time from the start of the script to the finished response
//   db    = time inside SQL statements, with how many ran
//   php   = how PHP serves the website (cli-server, apache2handler, fpm-fcgi...) and whether OPcache is on
//
// "Waiting for server response" minus `total` is time spent before PHP started: the request waited
// in line, or the web server is slow. Each label repeats its value in ms, because DevTools prints
// a duration of 1000 or more in seconds. Only people who can read the audit log get the header.
class ServerTiming
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('app.server_timing')) {
            return $next($request);
        }

        $started = defined('LARAVEL_START') ? LARAVEL_START : (float) $request->server('REQUEST_TIME_FLOAT', microtime(true));
        $boot = (microtime(true) - $started) * 1000;
        $queries = 0;
        $db = 0.0;

        DB::listen(function ($query) use (&$queries, &$db) {
            $queries++;
            $db += $query->time;
        });

        $response = $next($request);

        $ready = microtime(true);
        $total = ($ready - $started) * 1000;

        if ($request->user()?->can('view audit logs')) {
            $response->headers->set('Server-Timing', sprintf(
                'boot;dur=%1$.0f;desc="boot %1$.0f ms", total;dur=%2$.0f;desc="total %2$.0f ms", db;dur=%3$.0f;desc="db %3$.0f ms, %4$d queries", php;desc="%5$s, opcache %6$s"',
                $boot, $total, $db, $queries, PHP_SAPI, $this->opcacheOn() ? 'on' : 'OFF',
            ));
        }

        // Work done after the response cannot be in a header, so a slow one is logged.
        app()->terminating(function () use ($ready, $request, $total) {
            $after = (microtime(true) - $ready) * 1000;

            if ($after > 200) {
                Log::warning(sprintf('Slow after-response work: %.0f ms after a %.0f ms request (%s /%s)', $after, $total, $request->method(), $request->path()));
            }
        });

        return $response;
    }

    // Is OPcache on for web requests (the command line cannot tell)?
    private function opcacheOn(): bool
    {
        return function_exists('opcache_get_status') && (bool) (@opcache_get_status(false)['opcache_enabled'] ?? false);
    }
}
