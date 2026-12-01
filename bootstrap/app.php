<?php

use App\Http\Middleware\ApplySystemConfiguration;
use App\Http\Middleware\ServerTiming;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // The controllers gate their methods with `permission:<name>` (see the HasMiddleware
        // interface), so the aliases are registered here: the package does not register them itself.
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);

        $middleware->web(append: ApplySystemConfiguration::class);

        // Signs out a session whose account password has changed since (a restored account gets a new
        // one). Needed because file sessions cannot be deleted by user the way the table rows can.
        $middleware->authenticateSessions();

        // Opt-in `Server-Timing` header (SERVER_TIMING=true): first, so it wraps everything else.
        $middleware->prependToGroup('web', ServerTiming::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
