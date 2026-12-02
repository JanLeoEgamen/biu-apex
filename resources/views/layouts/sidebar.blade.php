{{-- The collapsible sidebar. Alpine state (`collapsed`, `mobile`) lives on the wrapper in layouts/app.blade.php. --}}

{{-- Phone backdrop --}}
<div x-show="mobile" x-transition.opacity.duration.300ms x-on:click="mobile = false"
     class="fixed inset-0 z-40 bg-slate-900/40 backdrop-blur-sm lg:hidden" style="display: none;"></div>

<aside class="fixed inset-y-0 left-0 z-50 flex w-64 -translate-x-full flex-col border-r border-white/70 bg-white/80 px-3 py-4 shadow-xl shadow-indigo-200/30 backdrop-blur-xl
              transition-[width,transform] duration-300 ease-out-soft lg:translate-x-0 lg:shadow-none dark:border-slate-700 dark:bg-slate-900/80"
       :class="[mobile ? 'translate-x-0' : '', collapsed ? 'lg:w-[4.75rem]' : 'lg:w-64']">

    {{-- Brand --}}
    <div class="flex items-center px-1.5">
        <a href="{{ route('dashboard') }}" data-nav class="flex min-w-0 items-center gap-3">
            <x-brand-mark class="h-10 w-10 shrink-0 text-base shadow-lg shadow-indigo-300/50" />
            <span class="line-clamp-2 text-sm font-bold leading-tight tracking-tight text-slate-800 transition-all duration-300 ease-out-soft dark:text-slate-100"
                  :class="collapsed ? 'lg:w-0 lg:opacity-0' : ''">{{ config('app.name') }}</span>
        </a>
    </div>

    {{-- Collapse / expand: one button on the sidebar's edge, so it stays put in both states. --}}
    <button type="button" x-on:click="collapsed = ! collapsed"
            class="absolute -right-4 top-5 hidden h-8 w-8 place-items-center rounded-full border border-slate-200 bg-white text-slate-400 shadow-sm transition duration-200 hover:text-indigo-600 active:scale-90 lg:grid dark:border-slate-700 dark:bg-slate-800 dark:hover:text-white"
            :aria-label="collapsed ? '{{ __('Expand sidebar') }}' : '{{ __('Collapse sidebar') }}'"
            :title="collapsed ? '{{ __('Expand sidebar') }}' : '{{ __('Collapse sidebar') }}'">
        <svg class="h-5 w-5 transition-transform duration-300" :class="collapsed ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/></svg>
    </button>

    {{-- Navigation: each link is shown only to people who may open it. --}}
    <nav id="sidebar-nav" data-nav-swap class="mt-6 flex-1 space-y-1 overflow-y-auto px-3" :class="collapsed ? 'lg:px-1.5' : ''">
        <x-side-link :href="route('dashboard')" :active="request()->routeIs('dashboard')" :label="__('Dashboard')"
                     icon="M2.25 12l8.954-8.955a1.126 1.126 0 011.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />

        @can('view syncs')
            <x-side-link :href="route('syncs.index')" :active="request()->routeIs('syncs.index')" :label="__('EPP Sync')"
                         icon="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
            <x-side-link :href="route('syncs.farm-planning')" :active="request()->routeIs('syncs.farm-planning')" :label="__('Farm Planning')"
                         icon="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
            <x-side-link :href="route('syncs.daily-farm')" :active="request()->routeIs('syncs.daily-farm')" :label="__('Daily Farm')"
                         icon="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z" />
            <x-side-link :href="route('syncs.data-updates')" :active="request()->routeIs('syncs.data-updates')" :label="__('MergePoint Data Updates')"
                         icon="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375m16.5 5.625c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125" />
        @endcan

        @can('view schedules')
            @if (\App\Support\ScheduledSyncs::allowed())
                <x-side-link :href="route('schedules.index')" :active="request()->routeIs('schedules.*')" :label="__('Schedules')"
                             icon="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
            @endif
        @endcan

        @can('view users')
            <x-side-link :href="route('users.index')" :active="request()->routeIs('users.*')" :label="__('Users')"
                         icon="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
        @endcan

        @can('view roles')
            <x-side-link :href="route('roles.index')" :active="request()->routeIs('roles.*')" :label="__('Roles')"
                         icon="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
        @endcan

        @can('view audit logs')
            <x-side-link :href="route('audit-logs.index')" :active="request()->routeIs('audit-logs.*')" :label="__('Audit Log')"
                         icon="M12 7.5h1.5m-1.5 3h1.5m-7.5 3h7.5m-7.5 3h7.5m3-9h3.375c.621 0 1.125.504 1.125 1.125V18a2.25 2.25 0 01-2.25 2.25M16.5 7.5V18a2.25 2.25 0 002.25 2.25M16.5 7.5V4.875c0-.621-.504-1.125-1.125-1.125H4.125C3.504 3.75 3 4.254 3 4.875V18a2.25 2.25 0 002.25 2.25h13.5M6 7.5h3v3H6v-3z" />
        @endcan

        @can('view system configuration')
            <x-side-link :href="route('system-configuration.index')" :active="request()->routeIs('system-configuration.*')" :label="__('System Configuration')"
                         icon="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75" />
        @endcan
    </nav>

</aside>
