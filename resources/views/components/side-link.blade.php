{{-- A sidebar link: an icon (the "d" of a 24px outline svg path) and a label that folds away when the sidebar is collapsed. --}}
@props(['href', 'active' => false, 'label', 'icon'])

<a href="{{ $href }}" data-nav {{ $attributes->class(['side-link', 'is-active' => $active]) }}
   :class="collapsed ? 'lg:gap-0 lg:px-2' : ''" :title="collapsed ? '{{ $label }}' : null"@if ($active) aria-current="page" @endif>
    <svg class="h-6 w-6 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}" />
    </svg>
    {{-- Wraps instead of cutting a long label ("MergePoint Data Updates"); when collapsed it is one clipped line. --}}
    <span class="min-w-0 leading-tight transition-all duration-300 ease-out-soft" :class="collapsed ? 'lg:w-0 lg:overflow-hidden lg:whitespace-nowrap lg:opacity-0' : ''">{{ $label }}</span>
</a>
