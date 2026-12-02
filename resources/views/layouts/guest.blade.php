<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Dark mode: apply the saved choice (or the system's, if none) before the page paints, so it never flashes light. -->
        <script>
            if (localStorage.getItem('theme') === 'dark' || (! localStorage.getItem('theme') && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark');
            }
        </script>
        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=poppins:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <div class="relative isolate overflow-hidden min-h-screen flex flex-col sm:justify-center items-center px-6 pt-20 pb-8 sm:py-20 app-canvas">
            <x-merge-streams />
            {{-- The toggle's own `relative` beats `absolute`, so a wrapper places it. --}}
            <div class="absolute right-4 top-4"><x-theme-toggle /></div>

            <div>
                <a href="/" class="flex items-center gap-3">
                    <x-brand-mark class="h-14 w-14 shrink-0 text-2xl" />
                    <span class="text-lg font-bold text-gray-900 sm:text-2xl dark:text-gray-100">{{ config('app.name') }}</span>
                </a>
            </div>

            <div class="w-full sm:max-w-md mt-10 px-6 py-6 layer-card animate-pop-in">
                {{ $slot }}
            </div>
        </div>
    </body>
</html>
