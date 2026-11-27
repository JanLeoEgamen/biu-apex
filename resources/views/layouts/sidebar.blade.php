{{-- The collapsible sidebar. Alpine state (`collapsed`, `mobile`) lives on the wrapper in layouts/app.blade.php. --}}

{{-- Phone backdrop --}}
<div x-show="mobile" x-transition.opacity.duration.300ms x-on:click="mobile = false"
     class="fixed inset-0 z-40 bg-slate-900/40 backdrop-blur-sm lg:hidden" style="display: none;"></div>

<aside class="fixed inset-y-0 left-0 z-50 flex w-64 -translate-x-full flex-col border-r border-white/70 bg-white/80 px-3 py-4 shadow-xl shadow-indigo-200/30 backdrop-blur-xl
              transition-[width,transform] duration-300 ease-out-soft lg:translate-x-0 lg:shadow-none dark:border-slate-700 dark:bg-slate-900/80"
       :class="[mobile ? 'translate-x-0' : '', collapsed ? 'lg:w-[4.75rem]' : 'lg:w-64']">

    {{-- Brand + collapse button --}}
    <div class="flex items-center gap-3 px-1.5">
        <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-3">
            <x-brand-mark class="h-10 w-10 shrink-0 text-base shadow-lg shadow-indigo-300/50" />
            <span class="truncate text-sm font-bold tracking-tight text-slate-800 transition-all duration-300 ease-out-soft dark:text-slate-100"
                  :class="collapsed ? 'lg:w-0 lg:opacity-0' : ''">{{ config('app.name') }}</span>
        </a>

        <button type="button" x-on:click="collapsed = ! collapsed"
                class="ms-auto hidden rounded-lg p-1.5 text-slate-400 transition duration-200 hover:bg-indigo-50 hover:text-indigo-600 active:scale-90 lg:block dark:hover:bg-slate-700"
                :class="collapsed ? 'lg:hidden' : ''" :aria-label="'{{ __('Collapse sidebar') }}'" title="{{ __('Collapse sidebar') }}">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M18.75 19.5l-7.5-7.5 7.5-7.5m-6 15L5.25 12l7.5-7.5"/></svg>
        </button>
    </div>

    {{-- When collapsed, the expand button sits under the brand so it is never hidden. --}}
    <button type="button" x-show="collapsed" x-on:click="collapsed = false" style="display: none;"
            class="mx-auto mt-3 hidden rounded-lg p-1.5 text-slate-400 transition duration-200 hover:bg-indigo-50 hover:text-indigo-600 active:scale-90 lg:block dark:hover:bg-slate-700"
            title="{{ __('Expand sidebar') }}" aria-label="{{ __('Expand sidebar') }}">
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M5.25 4.5l7.5 7.5-7.5 7.5m6-15l7.5 7.5-7.5 7.5"/></svg>
    </button>

    {{-- Navigation: each link is shown only to people who may open it. --}}
    <nav class="mt-6 flex-1 space-y-1 overflow-y-auto px-3">
        <x-side-link :href="route('dashboard')" :active="request()->routeIs('dashboard')" :label="__('Dashboard')"
                     icon="M2.25 12l8.954-8.955a1.126 1.126 0 011.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />

        @can('view users')
            <x-side-link :href="route('users.index')" :active="request()->routeIs('users.*')" :label="__('Users')"
                         icon="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
        @endcan

        @can('view roles')
            <x-side-link :href="route('roles.index')" :active="request()->routeIs('roles.*')" :label="__('Roles')"
                         icon="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
        @endcan
    </nav>

</aside>
