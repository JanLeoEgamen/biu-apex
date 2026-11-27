{{-- Rounded gradient tile with the app's first letter; pass size classes (h-*, w-*, text-*). --}}
<span {{ $attributes->merge(['class' => 'grid place-items-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-500 font-bold text-white']) }}>{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(config('app.name'), 0, 1)) }}</span>
