{{-- The whole Schedules feature on one page: one row per sync (fed by AJAX from ScheduleController@index)
     and the Edit modal. The master switch lives in System Configuration. Behaviour: resources/js/pages/schedules.js. --}}
<x-app-layout :title="__('Schedules')">
    <x-slot name="header">
        <h2 class="text-2xl font-bold tracking-tight text-slate-800 dark:text-slate-100">{{ __('Schedules') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ __('Run a sync by itself on chosen days. Times are :zone time.', ['zone' => config('mergepoint.timezone')]) }}</p>
    </x-slot>

    <div id="schedules-page" class="mx-auto max-w-7xl space-y-6 px-4 pb-12 pt-2 sm:px-6 lg:px-8">
        @php($warning = 'rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-200')

        {{-- Always drawn, shown or hidden by the module as the scheduler stops and starts. --}}
        <div id="scheduler-down" data-alive="{{ (int) $schedulerAlive }}" @class([$warning, 'hidden' => $schedulerAlive])>
            {{ __('The scheduler is not running on the server, so nothing below will run.') }}
        </div>
        @if ($testMode)
            <div class="{{ $warning }}">{{ __('Test mode is on: runs are recorded but nothing is sent to MergePoint.') }}</div>
        @endif

        <div class="layer-card p-4 sm:p-6">
            @if (auth()->user()->can('edit schedules') && $schedulable)
                <div class="mb-3 flex justify-end">
                    <button type="button" id="schedule-many" class="btn-primary" data-name="{{ __('several syncs') }}">{{ __('Schedule several') }}</button>
                </div>
            @endif
            <table id="schedules-table" data-endpoint="{{ route('schedules.index') }}" class="w-full">
                <thead>
                    <tr>
                        <th scope="col">{{ __('Sync') }}</th>
                        <th scope="col">{{ __('Schedule') }}</th>
                        <th scope="col">{{ __('Days') }}</th>
                        <th scope="col">{{ __('Time') }}</th>
                        <th scope="col" class="hidden sm:table-cell">{{ __('Set by') }}</th>
                        <th scope="col" class="text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>

        <div class="layer-card p-4 sm:p-6">
            <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                <h3 class="text-lg font-bold text-slate-800 dark:text-slate-100">{{ __('Scheduler log') }}</h3>
                <p id="scheduler-checked" class="text-sm text-slate-500" data-label="{{ __('Last checked') }}" data-never="{{ __('The scheduler has never checked in.') }}"></p>
            </div>
            <pre id="scheduler-log" data-endpoint="{{ route('schedules.log') }}" data-empty="{{ __('Nothing has come due yet.') }}" tabindex="0" aria-label="{{ __('Scheduler log') }}"
                 class="h-56 overflow-auto whitespace-pre-wrap rounded-2xl bg-slate-900 p-4 font-mono text-xs leading-relaxed text-slate-200"></pre>
        </div>
    </div>

    <x-modal name="schedule-modal" maxWidth="md">
        <form id="schedule-form" method="POST" action="{{ route('schedules.update') }}" class="p-6" novalidate>
            @csrf
            @method('PUT')
            <h3 class="text-xl font-bold text-slate-800 dark:text-white">{{ __('Schedule') }}: <span id="schedule-subject"></span></h3>

            {{-- Hidden when editing one row: only that row's box is then ticked. --}}
            <fieldset id="schedule-items" class="mt-5 hidden">
                <legend class="text-sm font-medium text-slate-700 dark:text-slate-300">{{ __('Syncs') }}</legend>
                <div class="mt-2 grid max-h-48 gap-2 sm:grid-cols-2 overflow-y-auto rounded-2xl border border-slate-200 p-3 dark:border-slate-600">
                    @foreach ($schedulable as $key => $item)
                        <label class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
                            <input type="checkbox" name="items[]" value="{{ $key }}" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-300">
                            {{ $item['label'] }}
                        </label>
                    @endforeach
                </div>
                <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">{{ __('This replaces any schedule these already have. With more than one farm or daily job, they start 3 minutes apart from the time below, in list order.') }}</p>
            </fieldset>

            <label class="mt-5 flex items-center gap-2 text-sm font-medium text-slate-700 dark:text-slate-300">
                <input type="checkbox" name="enabled" value="1" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-300">
                {{ __('Turn this schedule on (unticked: saved, but never runs)') }}
            </label>

            <fieldset class="mt-5">
                <legend class="text-sm font-medium text-slate-700 dark:text-slate-300">{{ __('Days') }}</legend>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($days as $number => $day)
                        <label class="flex cursor-pointer items-center gap-1.5 rounded-full border border-slate-200 px-3 py-1 text-sm text-slate-600 transition has-[:checked]:border-indigo-300 has-[:checked]:bg-indigo-50 has-[:checked]:text-indigo-700 dark:border-slate-600 dark:text-slate-300 dark:has-[:checked]:border-indigo-500 dark:has-[:checked]:bg-indigo-900/40 dark:has-[:checked]:text-indigo-200">
                            <input type="checkbox" name="days[]" value="{{ $number }}" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-300">
                            {{ __($day) }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="mt-5">
                <x-input-label for="schedule-time" :value="__('Time')" />
                <x-text-input id="schedule-time" name="time" type="time" class="mt-1 block w-40" required />
            </div>

            <div id="schedule-form-errors" class="form-errors mt-4 hidden"></div>

            <div data-form-actions class="mt-6 flex justify-end gap-3">
                <button type="button" class="btn-ghost" x-on:click="show = false">{{ __('Cancel') }}</button>
                <button type="submit" id="schedule-save" class="btn-primary" data-loading-label="{{ __('Saving...') }}">{{ __('Save changes') }}</button>
            </div>

            <x-confirm-bar />
        </form>
    </x-modal>

    @vite('resources/js/pages/schedules.js')
</x-app-layout>
