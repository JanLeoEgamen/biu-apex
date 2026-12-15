{{-- Every sync page ($page: epp, planning, daily, updates): a button per sync you may run, one
     confirmation modal and the page's own log and history. Behaviour: resources/js/pages/syncs.js. --}}
@php
    [$title, $subtitle] = [
        'epp' => [__('EPP Sync'), __('Send the EPP sheets to MergePoint. A sync replaces the chosen month\'s rows.')],
        'planning' => [__('Farm Planning'), __('Send the farm planning sheets to MergePoint. A sync replaces the chosen month\'s rows.')],
        'daily' => [__('Daily Farm'), __('Send the daily farm operations sheets to MergePoint.')],
        'updates' => [__('MergePoint Data Updates'),__('Update the DTR STS data and refresh the reporting summaries in MergePoint.')],
    ][$page];
@endphp
<x-app-layout :title="$title">
    <x-slot name="header">
        <h2 class="text-2xl font-bold tracking-tight text-slate-800 dark:text-slate-100">{{ $title }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ $subtitle }}</p>
    </x-slot>

    <div id="syncs-page" class="mx-auto max-w-7xl space-y-6 px-4 pb-12 pt-6 sm:px-6 lg:px-8">
        @if ($testMode)
            <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-200">
                {{ __('Test mode is on: runs are recorded but nothing is sent to MergePoint.') }}
            </div>
        @endif

        {{-- Wide screens: what you can run on the left, what happened on the right. --}}
        <div class="grid gap-5 xl:grid-cols-[22rem_minmax(0,1fr)] xl:items-start">
            <div class="space-y-5">
                @if ($farms->isEmpty() && $cards->isEmpty() &&! $canRefresh && ! $canBuyEggs && ! $canUpdateDtr)
                    <div class="layer-card p-5 text-sm text-slate-500">{{ __('You have not been given any sync to run yet. Ask an administrator.') }}</div>
                @endif

                @if ($period && ($farms->isNotEmpty() || $cards->isNotEmpty() || $canBuyEggs))
                    <div class="layer-card p-4">
                        <label for="run-month" class="text-sm font-bold text-slate-800 dark:text-slate-100">{{ __('Month to sync') }}</label>
                        <x-text-input type="month" id="run-month" min="2000-01" :max="substr($today, 0, 7)" aria-describedby="run-month-help" class="mt-2 w-full text-sm dark:[color-scheme:dark]" />
                        <p id="run-month-help" class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ __('Leave blank for this month.') }}</p>
                    </div>
                @endif

                @php($hasAll = $farms->count() > 1 || $cards->count() > 1)
                @if ($hasAll || $canBuyEggs || $canUpdateDtr || $canRefresh)
                    <div class="layer-card divide-y divide-slate-100 px-4 py-1 dark:divide-slate-700">
                        @if ($hasAll)
                            @php($all = $farms->collapse()->merge($cards))
                            @php($gap = \App\Models\SyncRun::gapMinutes($all->keys()->all()))
                            <section class="flex items-center justify-between gap-3 py-3">
                                <div>
                                    <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100">{{ __('All farms') }}</h3>
                                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ __(':count syncs', ['count' => $all->count()]) }}</p>
                                </div>
                                <button type="button" class="btn-primary shrink-0" data-run="{{ json_encode($all->keys()) }}" data-label="{{ $all->pluck('label')->join(', ') }}"
                                    data-note="{{ $gap ? __('They start :gap minutes apart, the last one :total minutes from now.', ['gap' => $gap, 'total' => $gap * ($all->count() - 1)]) : '' }}">
                                    {{ __('Run all') }}
                                </button>
                            </section>
                        @endif

                        @if ($canBuyEggs)
                            <section class="flex items-center justify-between gap-3 py-3">
                                <div class="min-w-0">
                                    <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100">{{ __('Egg purchase') }}</h3>
                                    <p data-last="{{ \App\Models\SyncRun::EGG_PURCHASE }}" class="mt-1 text-xs"></p>
                                </div>
                                <button type="button" class="btn-primary shrink-0" data-run="{{ json_encode([\App\Models\SyncRun::EGG_PURCHASE]) }}" data-label="{{ __('Egg purchase') }}">
                                    {{ __('Sync') }}
                                </button>
                            </section>
                        @endif

                        @if ($canUpdateDtr)
                            <section class="py-3">
                                <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100">{{ __('MergePoint DTR STS') }}</h3>
                                <div class="mt-2 flex items-center justify-between gap-2">
                                    <x-text-input type="date" id="dtr-date" :value="$yesterday" :max="$today" aria-label="{{ __('DTR STS date') }}" class="text-sm dark:[color-scheme:dark]" />
                                    <button type="button" class="btn-primary shrink-0" data-run="{{ json_encode([\App\Models\SyncRun::DTR_STS]) }}" data-label="{{ __('DTR STS update') }}" data-date-from="#dtr-date">
                                        {{ __('Run') }}
                                    </button>
                                </div>
                                <p data-last="{{ \App\Models\SyncRun::DTR_STS }}" class="mt-1 text-xs"></p>
                            </section>
                        @endif

                        @if ($canRefresh)
                            <section class="py-3">
                                <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100">{{ __('Reporting summaries') }}</h3>
                                <div class="mt-2 flex items-center justify-between gap-2">
                                    <x-text-input type="month" id="refresh-month" min="2000-01" :max="substr($today, 0, 7)" aria-label="{{ __('Month to refresh') }}" aria-describedby="refresh-month-help" class="text-sm dark:[color-scheme:dark]" />
                                    <button type="button" class="btn-primary shrink-0" data-run="{{ json_encode([\App\Models\SyncRun::REFRESH]) }}" data-label="{{ __('Refresh reporting summaries') }}" data-month-from="#refresh-month">
                                        {{ __('Refresh') }}
                                    </button>
                                </div>
                                <p id="refresh-month-help" class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ __('Leave the month blank for this month.') }}</p>
                                <p data-last="{{ \App\Models\SyncRun::REFRESH }}" class="mt-1 text-xs"></p>
                            </section>
                        @endif
                    </div>
                @endif

                @if ($farms->isNotEmpty() || $cards->isNotEmpty())
                    <div class="layer-card divide-y divide-slate-100 px-4 py-1 dark:divide-slate-700">
                        @foreach ($farms as $farm => $items)
                            <section class="py-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100">{{ strtoupper($farm) }}</h3>
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($items as $key => $item)
                                            <button type="button" class="btn-ghost px-2.5 py-1.5" data-run="{{ json_encode([$key]) }}" data-label="{{ $item['label'] }}">
                                                {{ \Illuminate\Support\Str::after($item['label'], ' ') }}
                                            </button>
                                        @endforeach
                                        @if ($items->count() > 1)
                                            <button type="button" class="btn-primary px-2.5 py-1.5" data-run="{{ json_encode($items->keys()) }}" data-label="{{ $items->pluck('label')->join(', ') }}">
                                                {{ __('Both') }}
                                            </button>
                                        @endif
                                    </div>
                                </div>
                                {{-- Filled by the module from the log feed. --}}
                                <div class="mt-1">
                                    @foreach ($items as $key => $item)
                                        <p data-last="{{ $key }}" data-name="{{ \Illuminate\Support\Str::after($item['label'], ' ') }}" class="text-xs"></p>
                                    @endforeach
                                </div>
                            </section>
                        @endforeach

                        @foreach ($cards as $key => $item)
                            <section class="flex items-center justify-between gap-3 py-3">
                                <div class="min-w-0">
                                    <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100">{{ \Illuminate\Support\Str::beforeLast($item['label'], ' ') }}</h3>
                                    <p data-last="{{ $key }}" class="mt-1 text-xs"></p>
                                </div>
                                <button type="button" class="btn-primary shrink-0 px-3 py-1.5" data-run="{{ json_encode([$key]) }}" data-label="{{ $item['label'] }}">
                                    {{ __('Run') }}
                                </button>
                            </section>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="min-w-0 space-y-5">
            <div class="layer-card p-4 sm:p-6">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                    <h3 class="text-lg font-bold text-slate-800 dark:text-slate-100">{{ __('Live log') }}</h3>
                    <div id="log-view" class="pill-group" role="group" aria-label="{{ __('Log view') }}">
                        <span>{{ __('View') }}</span>
                        <button type="button" data-value="text">{{ __('Text') }}</button>
                        <button type="button" data-value="table">{{ __('Table') }}</button>
                    </div>
                </div>
                <pre id="sync-log" data-endpoint="{{ route('syncs.log', ['page' => $page]) }}" data-empty="{{ __('No runs yet.') }}" tabindex="0" aria-label="{{ __('Live log') }}"
                     class="h-72 overflow-auto whitespace-pre-wrap rounded-2xl bg-slate-900 p-4 font-mono text-xs leading-relaxed text-slate-200"></pre>
                <div id="sync-log-table" tabindex="0" class="hidden h-72 overflow-auto rounded-2xl border border-slate-100 dark:border-slate-700">
                    <table class="w-full text-left text-xs">
                        <thead class="sticky top-0 bg-slate-50 uppercase tracking-wider text-slate-500 dark:bg-slate-900">
                            <tr>
                                @foreach (['Time', 'Sync', 'By', 'Status', 'Message'] as $column)
                                    <th scope="col" class="px-3 py-2 font-semibold">{{ __($column) }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-600 dark:divide-slate-700 dark:text-slate-300"></tbody>
                    </table>
                </div>
            </div>

            <div class="layer-card p-4 sm:p-6">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                    <h3 class="text-lg font-bold text-slate-800 dark:text-slate-100">{{ __('History') }}</h3>
                    <div id="syncs-table-view"></div>
                </div>
                <table id="syncs-table" data-view-slot="#syncs-table-view" data-endpoint="{{ route(['epp' => 'syncs.index', 'planning' => 'syncs.farm-planning', 'daily' => 'syncs.daily-farm','updates' => 'syncs.data-updates'][$page]) }}" data-filter-syncs="{{ json_encode($syncNames) }}" class="w-full">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Sync') }}</th>
                            <th scope="col">{{ __('Status') }}</th>
                            <th scope="col" class="hidden sm:table-cell">{{ __('Period') }}</th>
                            <th scope="col" class="hidden sm:table-cell">{{ __('By') }}</th>
                            <th scope="col" class="hidden sm:table-cell">{{ __('When') }}</th>
                            <th scope="col">{{ __('Details') }}</th>
                            <th scope="col" class="text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
            </div>
        </div>
    </div>

    {{-- Stop needs no confirmation: it only ever prevents something. The module sets the action. --}}
    <form id="stop-form" method="POST" action="" class="hidden">@csrf</form>

    {{-- One run's log, opened by a history row's Log button. --}}
    <x-modal name="log-modal" maxWidth="2xl" focusable>
        <div class="p-6">
            <h3 id="run-log-title" data-title="{{ __('Log') }}" class="text-lg font-semibold text-slate-900 dark:text-white"></h3>
            <pre id="run-log" tabindex="0" aria-label="{{ __('Run log') }}"
                 class="mt-4 h-80 overflow-auto whitespace-pre-wrap rounded-2xl bg-slate-900 p-4 font-mono text-xs leading-relaxed text-slate-200"></pre>
            <div class="mt-6 flex justify-end">
                <button type="button" class="btn-ghost" x-on:click="show = false">{{ __('Close') }}</button>
            </div>
        </div>
    </x-modal>

    <x-modal name="run-modal" maxWidth="md" focusable>
        <form id="run-form" method="POST" action="{{ route('syncs.store') }}" class="p-6">
            @csrf
            <div id="run-inputs"></div>

            <h3 class="text-lg font-semibold text-slate-900 dark:text-white">{{ __('Run this sync?') }}</h3>
            <p id="run-subject" class="mt-2 text-sm font-semibold text-slate-800 dark:text-white"></p>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-300">
                @if ($testMode)
                    {{ __('Test mode: nothing will be sent.') }}
                @elseif ($period)
                    {{ __('This replaces the live farm data for') }} <strong id="run-period">{{ $period }}</strong>.
                @else
                    {{ __('This changes the live farm data.') }}
                @endif
            </p>

            <p id="run-note" class="mt-1 text-sm text-slate-500 dark:text-slate-300"></p>

            <div id="run-errors" class="form-errors mt-4 hidden"></div>

            <div class="mt-6 flex justify-end gap-3">
                <button type="button" class="btn-ghost" x-on:click="show = false">{{ __('Cancel') }}</button>
                <button type="submit" id="run-button" class="btn-primary" data-loading-label="{{ __('Queueing...') }}">{{ __('Run') }}</button>
            </div>
        </form>
    </x-modal>

    @vite('resources/js/pages/syncs.js')
</x-app-layout>
