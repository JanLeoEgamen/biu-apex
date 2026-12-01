{{-- An on/off switch: a real checkbox (so it posts and works from the keyboard), drawn as a sliding pill. --}}
@props(['name', 'label', 'help', 'checked' => false, 'disabled' => false])

<label class="flex items-start gap-3">
    <input type="checkbox" name="{{ $name }}" value="1" role="switch" class="peer sr-only" @checked($checked) @disabled($disabled)>
    <span aria-hidden="true" class="relative mt-0.5 h-6 w-11 shrink-0 cursor-pointer rounded-full bg-slate-300 transition after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition peer-checked:bg-indigo-500 peer-checked:after:translate-x-5 peer-focus-visible:ring-4 peer-focus-visible:ring-indigo-200 peer-disabled:cursor-not-allowed peer-disabled:opacity-60 dark:bg-slate-600"></span>
    <span>
        <span class="block text-sm font-medium text-slate-700 dark:text-slate-200">{{ $label }}</span>
        <span class="block text-sm text-slate-500">{{ $help }}</span>
    </span>
</label>
