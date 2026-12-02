{{-- The system's name and logo. A plain form on purpose: the full reload redraws the brand everywhere. --}}
<x-app-layout :title="__('System Configuration')">
    <x-slot name="header">
        <h2 class="text-2xl font-bold tracking-tight text-slate-800 dark:text-slate-100">{{ __('System Configuration') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ __('The name and logo everyone sees, and how syncs run.') }}</p>
    </x-slot>

    <div class="mx-auto max-w-7xl px-4 pb-12 pt-2 sm:px-6 lg:px-8">
        <div class="layer-card p-4 sm:p-6">
            <form method="post" action="{{ route('system-configuration.update') }}" enctype="multipart/form-data" data-confirm="{{ __('Save these changes?') }}" class="max-w-xl space-y-6">
                @csrf
                @method('put')

                @php($readOnly = auth()->user()->cannot('edit system configuration'))

                <div>
                    <x-input-label for="name" :value="__('System name')" />
                    <x-text-input id="name" name="name" type="text" maxlength="60" class="mt-1 block w-full" :value="old('name', config('app.name'))" :disabled="$readOnly" required />
                    <x-input-error class="mt-2" :messages="$errors->get('name')" />
                </div>

                <div>
                    <x-input-label for="logo" :value="__('Logo')" />
                    <div class="mt-2 flex items-center gap-4">
                        <x-brand-mark class="h-16 w-16 shrink-0 text-2xl" />
                        @can('edit system configuration')
                            <input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp"
                                   class="block w-full min-w-0 text-sm text-slate-600 file:mr-3 file:rounded-xl file:border-0 file:bg-indigo-50 file:px-4 file:py-2 file:font-semibold file:text-indigo-700 dark:text-slate-300 dark:file:bg-slate-700 dark:file:text-slate-100">
                        @endcan
                    </div>
                    <p class="mt-2 text-sm text-slate-500">{{ __('PNG, JPG or WebP, up to 1 MB. A square image looks best.') }}</p>
                    <x-input-error class="mt-2" :messages="$errors->get('logo')" />

                    @if (config('app.logo') && ! $readOnly)
                        <label class="mt-3 flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
                            <input type="checkbox" name="remove_logo" value="1" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                            {{ __('Remove the logo') }}
                        </label>
                    @endif
                </div>

                <div class="space-y-5 border-t border-slate-100 pt-6 dark:border-slate-700">
                    <h3 class="text-sm font-semibold uppercase tracking-wider text-slate-400">{{ __('Syncs') }}</h3>

                    {{-- The hidden 0 is sent when the switch is off, so "off" is told apart from "not on the form". --}}
                    <input type="hidden" name="test_mode" value="0" @disabled($readOnly)>
                    <x-toggle name="test_mode" :label="__('Test mode')" :disabled="$readOnly"
                              :checked="session()->hasOldInput() ? old('test_mode') : $testMode"
                              :help="__('On: nothing is sent to MergePoint. Off: every sync changes the live farm data.')" />

                    <x-toggle name="scheduled_syncs" :label="__('Allow scheduled syncs')" :disabled="$readOnly"
                              :checked="session()->hasOldInput() ? old('scheduled_syncs') : $scheduledSyncs"
                              :help="__('Off: nothing runs by itself, whatever the Schedules page says.')" />
                </div>

                @can('edit system configuration')
                    <div class="flex items-center gap-4">
                        <x-primary-button>{{ __('Save') }}</x-primary-button>

                        @if (session('status') === 'system-configuration-updated')
                            <p class="text-sm text-emerald-600 dark:text-emerald-400" role="status">{{ __('Saved.') }}</p>
                        @endif
                    </div>
                @endcan
            </form>
        </div>
    </div>
</x-app-layout>
