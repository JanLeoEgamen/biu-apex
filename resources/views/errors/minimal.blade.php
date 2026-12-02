{{-- Overrides Laravel's `errors::minimal`, so its built-in 401-503 pages use this too.
     Standalone on purpose: an unmatched URL has no session (no `csrf_token()` or `auth()`) and a 500 may have no database. --}}
@php
    try {
        $settings = \App\Models\Setting::values();
    } catch (\Throwable) {
        $settings = [];
    }
    config(['app.logo' => $settings['logo'] ?? null]);
    $name = $settings['name'] ?? config('app.name');

    $hint = match (trim($__env->yieldContent('code'))) {
        '401' => __('Sign in to see this page.'),
        '403' => __('Your account does not have access to this. Ask an administrator if you need it.'),
        '404' => __('The page may have moved, or the address has a typo.'),
        '419' => __('The page sat open too long. Go back, reload it and try again.'),
        '429' => __('Too many tries in a short time. Wait a minute, then try again.'),
        '503' => __('We are doing maintenance. Please check back shortly.'),
        default => (int) $__env->yieldContent('code') >= 500
            ? __('Something went wrong on our side. Try again in a moment.')
            : __('The request could not be completed.'),
    };
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>@yield('title') · {{ $name }}</title>
        <script>
            if (localStorage.getItem('theme') === 'dark' || (! localStorage.getItem('theme') && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark');
            }
        </script>
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=poppins:400,500,600,700&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div class="app-canvas relative isolate flex min-h-screen flex-col items-center justify-center overflow-hidden px-6 py-20">
            <x-merge-streams />
            <div class="absolute right-4 top-4"><x-theme-toggle /></div>

            <a href="{{ url('/') }}" class="flex items-center gap-3">
                <x-brand-mark class="h-14 w-14 shrink-0 text-2xl" />
                <span class="text-lg font-bold text-gray-900 sm:text-2xl dark:text-gray-100">{{ $name }}</span>
            </a>

            <main class="layer-card animate-pop-in mt-10 w-full max-w-md px-6 py-8 text-center">
                <p class="bg-gradient-to-br from-indigo-500 to-violet-500 bg-clip-text text-7xl font-bold text-transparent">@yield('code')</p>
                <h1 class="mt-2 text-xl font-semibold text-slate-900 dark:text-slate-100">@yield('message')</h1>
                <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">{{ $hint }}</p>
                <div class="mt-6 flex flex-wrap justify-center gap-3">
                    <button type="button" onclick="history.back()" class="btn-ghost">{{ __('Go back') }}</button>
                    <a href="{{ url('/') }}" class="btn-primary">{{ __('Go home') }}</a>
                </div>
            </main>
        </div>
    </body>
</html>
