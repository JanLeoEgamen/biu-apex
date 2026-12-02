<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ config('app.name') }}</title>

        <!-- Dark mode: apply the saved choice (or the system's, if none) before the page paints, so it never flashes light. -->
        <script>
            if (localStorage.getItem('theme') === 'dark' || (! localStorage.getItem('theme') && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark');
            }
        </script>
        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=poppins:400,500,600,700&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        {{-- `isolate` keeps the -z-10 stream drawing above this background. --}}
        <div class="app-canvas isolate flex min-h-screen flex-col overflow-hidden">
            <header class="mx-auto flex w-full max-w-5xl items-center justify-between gap-4 px-6 py-4">
                <span class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ config('app.name') }}</span>
                <x-theme-toggle />
            </header>

            <main class="mx-auto flex w-full max-w-5xl flex-1 flex-col items-center justify-center px-6 py-10 text-center">
                <div class="relative">
                    <x-merge-streams />

                    <span class="absolute -inset-4 -z-10 animate-pulse rounded-full bg-indigo-400/40 blur-2xl" aria-hidden="true"></span>
                    <x-brand-mark class="h-24 w-24 animate-pop-in text-4xl shadow-xl shadow-indigo-500/30" />
                </div>

                <h1 class="mt-10 animate-fade-up text-3xl font-bold text-slate-900 dark:text-white sm:text-5xl">
                    {{ __('Your data,') }}
                    <span class="bg-gradient-to-r from-indigo-500 to-violet-500 bg-clip-text text-transparent">{{ __('exchanged in one click') }}</span>
                </h1>
                <p class="mt-4 max-w-xl animate-fade-up text-slate-600 [animation-delay:80ms] dark:text-slate-300">
                    {{ __('Send farm data into MergePoint and follow every run from one place.') }}
                </p>

                <div class="mt-8 animate-fade-up [animation-delay:160ms]">
                    @auth
                        <a href="{{ route('dashboard') }}" class="btn-primary px-8 py-3">{{ __('Go to dashboard') }}</a>
                    @else
                        <a href="{{ route('login') }}" class="btn-primary px-8 py-3">{{ __('Log in') }}</a>                    @endauth
                </div>

                <ul class="mt-14 grid w-full animate-fade-up gap-5 text-left [animation-delay:240ms] sm:grid-cols-3">
                    @foreach ([
                        [__('Sync'), __('Push sheet tabs into MergePoint without leaving the app.')],
                        [__('Track'), __('See what is queued, running, done or failed.')],
                        [__('Control'), __('Roles decide who can run what.')],
                    ] as [$title, $text])
                        <li class="layer-tile p-5">
                            <h2 class="font-semibold text-indigo-600 dark:text-indigo-300">{{ $title }}</h2>
                            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $text }}</p>
                        </li>
                    @endforeach
                </ul>
            </main>

            <footer class="py-4 text-center text-xs text-slate-500 dark:text-slate-400">
                &copy; {{ date('Y') }} {{ config('app.name') }}
            </footer>
        </div>
    </body>
</html>
