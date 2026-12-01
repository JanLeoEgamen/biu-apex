<?php

namespace App\Providers;

use App\Models\AuditLog;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // No Gate::before for Super Admin on purpose: that role simply holds every permission
        // (PermissionSeeder gives it each new one), so there is one way to be allowed, not two.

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
