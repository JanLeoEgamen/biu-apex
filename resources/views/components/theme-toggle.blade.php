{{-- Light / dark switch. The `.dark` class on <html> is what the whole theme follows (tailwind `darkMode: 'class'`);
     the choice is kept in localStorage under "theme" and applied before first paint by the script in the layouts' <head>.
     Pass classes for placement, e.g. <x-theme-toggle class="ms-auto" />. --}}
<button type="button"
        x-data="{ dark: document.documentElement.classList.contains('dark') }"
        x-on:click="dark = ! dark; document.documentElement.classList.toggle('dark', dark); localStorage.setItem('theme', dark ? 'dark' : 'light')"
        :aria-label="dark ? '{{ __('Switch to light mode') }}' : '{{ __('Switch to dark mode') }}'"
        :title="dark ? '{{ __('Switch to light mode') }}' : '{{ __('Switch to dark mode') }}'"
        {{ $attributes->class('relative grid h-10 w-10 shrink-0 place-items-center overflow-hidden rounded-2xl text-slate-500 transition duration-200 ease-out-soft hover:bg-white/80 hover:text-indigo-600 active:scale-90 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-100 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-amber-300') }}>
    {{-- Moon: shown in light mode (click for dark). --}}
    <svg class="absolute h-5 w-5 transition duration-300 ease-out-soft" :class="dark ? 'rotate-90 scale-50 opacity-0' : 'rotate-0 scale-100 opacity-100'"
         fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z" />
    </svg>
    {{-- Sun: shown in dark mode (click for light). --}}
    <svg class="absolute h-5 w-5 transition duration-300 ease-out-soft" :class="dark ? 'rotate-0 scale-100 opacity-100' : '-rotate-90 scale-50 opacity-0'"
         fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z" />
    </svg>
</button>
