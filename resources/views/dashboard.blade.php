<x-app-layout :title="__('Dashboard')">
    <x-slot name="header">
        <h2 class="text-2xl font-bold tracking-tight text-slate-800 dark:text-slate-100">{{ __('Dashboard') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ __('Welcome, :name.', ['name' => auth()->user()->name]) }}</p>
    </x-slot>

    @php
        $tiles = [];

        if (isset($runs)) {
            $tiles[] = [__('Queued or running'), $inProgress, __('Right now')];
            $tiles[] = [__('Succeeded'), $todayCounts['success'] ?? 0, __('Today')];
            $tiles[] = [__('Failed'), $todayCounts['failed'] ?? 0, __('Today')];
        }

        if (isset($schedules)) {
            $tiles[] = [__('Schedules on'), $schedules['on'], match (true) {
                ! $schedules['allowed'] => __('Switched off in System Configuration'),
                ! $schedules['alive'] => __('The scheduler is not running'),
                default => __('The scheduler is running'),
            }];
        }
    @endphp

    <div class="mx-auto max-w-7xl space-y-6 px-6 pb-12 pt-2 lg:px-8">
        @if ($testMode ?? false)
            <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-200">
                {{ __('Test mode is on: runs are recorded but nothing is sent to MergePoint.') }}
            </div>
        @endif

        @if (! $tiles)
            <div class="layer-card p-6 text-sm text-slate-500">{{ __('There is nothing to show for your account yet. Ask an administrator for access.') }}</div>
        @else
            <dl class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($tiles as [$label, $value, $note])
                    <div class="layer-card p-5">
                        <dt class="text-sm font-semibold text-slate-500 dark:text-slate-400">{{ $label }}</dt>
                        <dd class="mt-2 text-3xl font-bold text-slate-800 dark:text-slate-100">{{ $value }}</dd>
                        <dd class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $note }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif

        @isset($runs)
            <div class="layer-card p-4 sm:p-6">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                    <h3 class="text-lg font-bold text-slate-800 dark:text-slate-100">{{ __('Recent runs') }}</h3>
                    <a href="{{ route('syncs.index') }}" data-nav class="btn-ghost">{{ __('Go to syncs') }}</a>
                </div>

                @if ($runs->isEmpty())
                    <p class="text-sm text-slate-500">{{ __('No runs yet.') }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="text-xs uppercase tracking-wider text-slate-500">
                                <tr>
                                    @foreach (['Sync', 'Status', 'By', 'When'] as $column)
                                        <th scope="col" class="px-3 py-2 font-semibold">{{ __($column) }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-600 dark:divide-slate-700 dark:text-slate-300">
                                @foreach ($runs as $run)
                                    <tr>
                                        <td class="px-3 py-2 font-semibold text-slate-800 dark:text-slate-100">{{ $items[$run->item]['label'] ?? $run->item }}</td>
                                        <td class="px-3 py-2"><span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $colours[$run->status] ?? '' }}">{{ ucfirst($run->status) }}</span></td>
                                        <td class="px-3 py-2">{{ (\App\Models\User::fullName($run->first_name, $run->last_name) ?: $run->email) }}{{ $run->scheduled ? ' (scheduled)' : '' }}</td>
                                        <td class="whitespace-nowrap px-3 py-2">{{ \Illuminate\Support\Carbon::parse($run->created_at)->setTimezone(config('mergepoint.timezone'))->format('Y-m-d H:i') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endisset
    </div>
</x-app-layout>
