{{-- Data streams from both sides merging at the centre of the parent; the right half mirrors the left.
     The parent must be `relative`, and it (or an ancestor above any background) `isolate`. --}}
<svg class="pointer-events-none absolute left-1/2 top-1/2 -z-10 h-[400px] w-[1200px] max-w-none -translate-x-1/2 -translate-y-1/2 [mask-image:linear-gradient(90deg,transparent,#000_25%,#000_75%,transparent)]"
     viewBox="0 0 1200 400" fill="none" stroke-linecap="round" aria-hidden="true">
    @foreach (['', 'matrix(-1 0 0 1 1200 0)'] as $side => $mirror)
        <g @if ($mirror) transform="{{ $mirror }}" @endif>
            @foreach ([20, 90, 160, 230, 280] as $stream => $y)
                <path class="stroke-indigo-200 dark:stroke-slate-700" stroke-width="1.5" d="M0 {{ $y }}C300 {{ $y }} 350 200 600 200" />
                <path class="merge-pulse {{ $stream % 2 ? 'stroke-violet-500' : 'stroke-indigo-500' }}" stroke-width="4" pathLength="100"
                      style="animation-delay: -{{ $stream * 1.3 + $side * 0.6 }}s" d="M0 {{ $y }}C300 {{ $y }} 350 200 600 200" />
            @endforeach
        </g>
    @endforeach
</svg>
