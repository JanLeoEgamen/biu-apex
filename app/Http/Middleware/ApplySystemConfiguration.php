<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Puts the saved system name and logo into config, so every `config('app.name')` follows them.
// A middleware and not a provider: artisan commands must run before the table exists.
class ApplySystemConfiguration
{
    public function handle(Request $request, Closure $next): Response
    {
        $settings = Setting::values();

        if ($name = $settings['name'] ?? null) {
            config(['app.name' => $name, 'mail.from.name' => $name]);
        }

        config(['app.logo' => $settings['logo'] ?? null]);

        return $next($request);
    }
}
