<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $attributes->has('title') ? $attributes->get('title').' · ' : '' }}{{ config('app.name', 'Laravel') }}</title>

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
    <body class="font-sans antialiased">
        {{-- `collapsed` (desktop: icons only) is remembered in localStorage; `mobile` is the slide-in drawer on phones. --}}
        <div x-data="{ collapsed: localStorage.getItem('sidebar-collapsed') === '1', mobile: false }"
             x-init="$watch('collapsed', value => localStorage.setItem('sidebar-collapsed', value ? '1' : '0'))"
             x-on:keydown.escape.window="mobile = false"
             x-on:page-load.document="mobile = false"
             class="app-canvas min-h-screen">

            @include('layouts.sidebar')

            <div class="min-h-screen transition-[padding] duration-300 ease-out-soft"
                 :class="collapsed ? 'lg:pl-[4.75rem]' : 'lg:pl-64'">

                {{-- Top bar. Left (phones only): the menu button and brand, because the sidebar is a drawer there.
                     Right: the account menu, on every screen size. --}}
                <div class="sticky top-0 z-30 flex items-center gap-3 border-b border-white/60 bg-white/60 px-4 py-3 backdrop-blur-md sm:px-6 lg:px-8 dark:border-slate-700 dark:bg-slate-900/60">
                    <button type="button" x-on:click="mobile = true" class="rounded-xl p-2 text-slate-600 transition hover:bg-indigo-50 active:scale-95 lg:hidden dark:text-slate-300 dark:hover:bg-slate-700" aria-label="{{ __('Open menu') }}">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/></svg>
                    </button>
                    <div class="flex min-w-0 items-center gap-2 lg:hidden">
                        <x-brand-mark class="h-8 w-8 shrink-0 text-sm" />
                        <span class="line-clamp-2 text-sm font-semibold leading-tight text-slate-800 dark:text-slate-100">{{ config('app.name') }}</span>
                    </div>

                    <x-theme-toggle class="ms-auto" />

                    {{-- Account menu --}}
                    <div class="relative" x-data="{ open: false }" x-on:keydown.escape.window="open = false" x-on:click.outside="open = false">
                        <button type="button" x-on:click="open = ! open" aria-haspopup="menu" :aria-expanded="open"
                                class="flex items-center gap-3 rounded-2xl py-1.5 pl-1.5 pr-3 transition duration-200 ease-out-soft hover:bg-white/80 active:scale-[.98] focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-100 dark:hover:bg-slate-800">
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-gradient-to-br from-indigo-400 to-violet-500 text-sm font-bold text-white shadow-md shadow-indigo-300/50">
                                {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(Auth::user()->name, 0, 1)) }}
                            </span>
                            <span class="hidden text-left sm:block">
                                <span class="block max-w-[16rem] truncate text-sm font-semibold leading-tight text-slate-800 dark:text-slate-100">{{ Auth::user()->name }}</span>
                                <span class="block max-w-[16rem] truncate text-xs leading-tight text-slate-500">{{ Auth::user()->email }}</span>
                            </span>
                            <svg class="h-4 w-4 shrink-0 text-slate-400 transition-transform duration-200" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>

                        <div x-show="open" style="display: none;" role="menu"
                             x-transition:enter="transition ease-out-soft duration-200"
                             x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
                             x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                             x-transition:leave="transition ease-in duration-150"
                             x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                             x-transition:leave-end="opacity-0 scale-95 -translate-y-1"
                             class="absolute right-0 mt-2 w-64 origin-top-right rounded-2xl bg-white p-2 shadow-xl shadow-indigo-200/40 ring-1 ring-slate-100 dark:bg-slate-800 dark:shadow-black/40 dark:ring-slate-700">
                            <div class="border-b border-slate-100 px-3 pb-2 pt-1 dark:border-slate-700">
                                <div class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ Auth::user()->name }}</div>
                                <div class="truncate text-xs text-slate-500">{{ Auth::user()->email }}</div>
                            </div>

                            <a href="{{ route('profile.edit') }}" role="menuitem" id="account-profile-link" data-nav data-nav-swap x-on:click="open = false"
                               class="mt-1 flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition duration-200 ease-out-soft hover:bg-indigo-50 hover:text-indigo-700 dark:hover:bg-slate-700 dark:hover:text-white {{ request()->routeIs('profile.*') ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-200' : 'text-slate-600 dark:text-slate-300' }}">
                                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M17.982 18.725A7.488 7.488 0 0012 15.75a7.488 7.488 0 00-5.982 2.975m11.963 0a9 9 0 10-11.963 0m11.963 0A8.966 8.966 0 0112 21a8.966 8.966 0 01-5.982-2.275M15 9.75a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                {{ __('Profile') }}
                            </a>

                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" role="menuitem"
                                        class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm font-medium text-slate-600 transition duration-200 ease-out-soft hover:bg-rose-50 hover:text-rose-600 dark:text-slate-300 dark:hover:bg-rose-900/40 dark:hover:text-rose-200">
                                    <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75"/></svg>
                                    {{ __('Log out') }}
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                {{-- What AJAX navigation replaces (resources/js/ui/navigate.js). --}}
                <div id="page" data-nav-swap tabindex="-1" class="focus:outline-none">
                <!-- Page Heading -->
                @isset($header)
                    <header class="animate-fade-in">
                        <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                            {{ $header }}
                        </div>
                    </header>
                @endisset

                <!-- Page Content -->
                <main class="animate-fade-up">
                    {{ $slot }}
                </main>
                </div>
            </div>
        </div>

        <x-confirm-modal />

        {{-- Toasts for the AJAX pages are drawn into this stack by resources/js/ui/toast.js. --}}
        <div id="toast-stack" class="pointer-events-none fixed right-4 top-4 z-[100] flex w-80 max-w-[calc(100vw-2rem)] flex-col gap-3" aria-live="polite"></div>
    </body>
</html>
