{{-- Read only: the table (fed by AJAX from AuditLogController@index). Behaviour: resources/js/pages/audit-logs.js. --}}
<x-app-layout :title="__('Audit Log')">
    <x-slot name="header">
        <h2 class="text-2xl font-bold tracking-tight text-slate-800 dark:text-slate-100">{{ __('Audit Log') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ __('Who did what, and when. Entries cannot be edited or deleted.') }}</p>
    </x-slot>

    <div class="mx-auto max-w-7xl px-6 pb-12 pt-2 lg:px-8">
        <div class="layer-card overflow-x-auto p-4 sm:p-6">
            <table id="audit-logs-table" data-endpoint="{{ route('audit-logs.index') }}" class="w-full">
                <thead>
                    <tr>
                        <th scope="col">{{ __('When') }}</th>
                        <th scope="col">{{ __('Who') }}</th>
                        <th scope="col">{{ __('Action') }}</th>
                        <th scope="col">{{ __('On') }}</th>
                        <th scope="col">{{ __('Changes') }}</th>
                        <th scope="col" class="hidden lg:table-cell">{{ __('IP') }}</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>

    @vite('resources/js/pages/audit-logs.js')
</x-app-layout>
