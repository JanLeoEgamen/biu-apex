{{-- The uploaded logo, or else the default emblem: three data nodes merging into one core. Pass size classes (h-*, w-*). --}}
@if (config('app.logo'))
    <img src="{{ asset('storage/'.config('app.logo')) }}" alt="" {{ $attributes->merge(['class' => 'rounded-xl object-contain !shadow-none']) }}>
@else
    <span {{ $attributes->merge(['class' => 'grid place-items-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-500 text-white ring-1 ring-inset ring-white/30']) }}>
        <svg class="h-[82%] w-[82%]" viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            {{-- Hexagon frame --}}
            <path d="M24 3.5 41.75 13.75v20.5L24 44.5 6.25 34.25v-20.5Z" stroke-width="1.2" opacity=".45" />
            {{-- Streams --}}
            <path d="M13 15c10 0 9 9 18 9M13 24h18M13 33c10 0 9-9 18-9" stroke-width="2.4" />
            <g fill="currentColor" stroke="none">
                <circle cx="13" cy="15" r="2.6" />
                <circle cx="13" cy="24" r="2.6" />
                <circle cx="13" cy="33" r="2.6" />
                <circle class="text-cyan-200" cx="32.5" cy="24" r="4.2" />
            </g>
            <circle class="text-cyan-200" cx="32.5" cy="24" r="7" stroke-width="1" opacity=".7" />
        </svg>
    </span>
@endif
