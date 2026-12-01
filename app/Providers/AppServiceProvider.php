<?php

namespace App\Providers;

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
    }
}
