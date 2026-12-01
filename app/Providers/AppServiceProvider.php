<?php

namespace App\Providers;

use App\Auth\CachedUserProvider;
use App\Models\AuditLog;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->sendConnectionSetupOnce();
    }

    // With DB_PERSISTENT a PHP worker keeps its MySQL connection between web requests, but Laravel
    // would still send `use db` and `SET NAMES ..., sql_mode` on each: two more round trips. Here the
    // same settings go once, as the init command of the real connection. Web only: the console opens
    // a fresh connection per command, and migrations want the normal charset.
    private function sendConnectionSetupOnce(): void
    {
        $config = config('database.connections.mysql');

        if ($this->app->runningInConsole() || empty($config['options'][\PDO::ATTR_PERSISTENT])) {
            return;
        }

        $init = sprintf(
            "SET NAMES '%s' COLLATE '%s', SESSION sql_mode='ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'",
            $config['charset'],
            $config['collation'],
        );

        config([
            'database.connections.mysql.options' => $config['options'] + [\PDO::MYSQL_ATTR_INIT_COMMAND => $init],
            'database.connections.mysql.charset' => null,
            'database.connections.mysql.collation' => null,
            'database.connections.mysql.strict' => null,
            'database.connections.mysql.use_db_after_connecting' => false,
        ]);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // No Gate::before for Super Admin on purpose: that role simply holds every permission
        // (PermissionSeeder gives it each new one), so there is one way to be allowed, not two.

        // The signed-in user comes from the cache until a write changes who they are or what they may do.
        Auth::provider('cached-eloquent', fn ($app, array $config) => new CachedUserProvider($app['hash'], $config['model']));
        CachedUserProvider::watch();

        // The audit log's sign-in entries. A failed attempt keeps only the address typed, and is
        // not put in the account owner's name: nobody proved they are that person.
        Event::listen(function (Login $event) {
            AuditLog::record('Signed in', actor: $event->user);
        });
        Event::listen(function (Logout $event) {
            if ($event->user) {
                AuditLog::record('Signed out', actor: $event->user);
            }
        });
        Event::listen(function (Failed $event) {
            AuditLog::record('Failed to sign in', (string) ($event->credentials['email'] ?? ''));
        });
        Event::listen(function (Lockout $event) {
            AuditLog::record('Locked out after too many attempts', (string) $event->request->input('email'));
        });
        Event::listen(function (PasswordReset $event) {
            AuditLog::record('Reset their password', actor: $event->user);
        });
    }
}
