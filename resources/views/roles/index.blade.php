{{-- The whole Roles feature lives on this one page: the table (fed by AJAX from RoleController@index),
     the Add/Edit modal with the grouped permission picker, and the delete confirmation.
     Behaviour: resources/js/pages/roles.js. --}}
<x-app-layout :title="__('Roles')">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="text-2xl font-bold tracking-tight text-slate-800 dark:text-slate-100">{{ __('Roles') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ __('A role is a bundle of permissions. Give people roles on the Users page.') }}</p>
            </div>
            @can('create roles')
                <button type="button" id="add-role" class="btn-primary">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                    {{ __('New role') }}
                </button>
            @endcan
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl px-4 pb-12 pt-2 sm:px-6 lg:px-8">
        <div class="layer-card p-4 sm:p-6">
            <table id="roles-table" data-endpoint="{{ route('roles.index') }}" class="w-full">
                <thead>
                    <tr>
                        <th scope="col">{{ __('Role') }}</th>
                        <th scope="col" class="hidden sm:table-cell">{{ __('Permissions') }}</th>
                        <th scope="col" class="hidden sm:table-cell">{{ __('Users') }}</th>
                        <th scope="col" class="text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>

    {{-- Add / Edit: one modal. $permissionGroups is Role::permissionGroups() (section > resource row > one box
         per action); $lockedPermissionIds are the ones you may not give, drawn disabled. The server checks again. --}}
    <x-modal name="role-modal" maxWidth="2xl">
        <form id="role-form" method="POST" action="" data-store-url="{{ route('roles.store') }}" class="p-6" novalidate>
            @csrf
            <input type="hidden" name="_method" value="PUT" disabled>

            <h3 id="role-modal-title" data-create-title="{{ __('New role') }}" data-edit-title="{{ __('Edit role') }}"
                class="text-xl font-bold text-slate-800 dark:text-white">{{ __('New role') }}</h3>

            <div class="mt-5">
                <x-input-label for="role-name" :value="__('Role name')" />
                <x-text-input id="role-name" name="name" type="text" class="mt-1 block w-full" autocomplete="off" required />
            </div>

            {{-- A `data-select-all` box ticks every box inside its own `data-group` (a section, or one row). --}}
            <div class="mt-5 flex items-baseline justify-between gap-3">
                <p class="text-sm font-medium text-slate-700 dark:text-slate-300">{{ __('Permissions') }}</p>
                <p class="text-xs text-slate-500 dark:text-slate-400" aria-live="polite">
                    <span data-selected-count>0</span> {{ __('selected') }}
                </p>
            </div>
            @if ($lockedPermissionIds)
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ __('Greyed boxes are locked: you can only give permissions you have yourself.') }}</p>
            @endif

            <div class="mt-2 max-h-[calc(100vh-23rem)] min-h-[12rem] space-y-3 overflow-y-auto pr-2">
                @foreach ($permissionGroups as $group)
                    <section data-group class="rounded-2xl border border-slate-200 dark:border-slate-700">
                        <div class="sticky top-0 z-10 flex items-center justify-between gap-3 rounded-t-2xl border-b border-slate-200 bg-indigo-50 px-4 py-2.5 dark:border-slate-700 dark:bg-slate-900">
                            <h4 class="text-sm font-semibold text-slate-800 dark:text-slate-100">
                                <label class="flex cursor-pointer items-center gap-3">
                                    <input type="checkbox" data-select-all class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-300 disabled:opacity-40">
                                    {{ __($group['label']) }}
                                </label>
                            </h4>
                            <span data-group-count class="rounded-full bg-white px-2.5 py-0.5 text-xs font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400"></span>
                        </div>
                        {{-- The rows hang off a line under the section's own box. --}}
                        <div class="my-2 ml-6 mr-2 border-l-2 border-slate-100 pl-3 dark:border-slate-700">
                            @foreach ($group['resources'] as $row)
                                <div data-group role="group" aria-label="{{ $row['label'] }}" class="flex flex-col gap-2 rounded-lg px-2 py-1.5 hover:bg-slate-50 sm:flex-row sm:items-center sm:gap-4 dark:hover:bg-slate-700/30">
                                    {{-- A row with one box needs no "select all"; the gap keeps the names aligned. --}}
                                    @if (count($row['permissions']) > 1)
                                        <label class="flex shrink-0 cursor-pointer items-center gap-3 text-sm text-slate-600 sm:w-36 dark:text-slate-300">
                                            <input type="checkbox" data-select-all class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-300 disabled:opacity-40">
                                            {{ $row['label'] }}
                                        </label>
                                    @else
                                        <span class="shrink-0 pl-7 text-sm text-slate-600 sm:w-36 dark:text-slate-300">{{ $row['label'] }}</span>
                                    @endif
                                    <div class="flex flex-wrap gap-2">
                                        @foreach ($row['permissions'] as $permission)
                                            @php($isLocked = in_array($permission['id'], $lockedPermissionIds, true))
                                            <label class="flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm transition duration-200
                                                          {{ $isLocked ? 'cursor-not-allowed border-slate-100 text-slate-300 dark:border-slate-700 dark:text-slate-600' : 'cursor-pointer border-slate-200 text-slate-600 hover:border-indigo-200 hover:bg-indigo-50/60 has-[:checked]:border-indigo-300 has-[:checked]:bg-indigo-50 has-[:checked]:text-indigo-700 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700/60 dark:has-[:checked]:border-indigo-500 dark:has-[:checked]:bg-indigo-900/40 dark:has-[:checked]:text-indigo-200' }}"
                                                   @if ($isLocked) title="{{ __('You can only give permissions you have yourself.') }}" @endif>
                                                <input type="checkbox" name="permissions[]" value="{{ $permission['id'] }}" @disabled($isLocked)
                                                       class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-300">
                                                {{ $permission['action'] }}
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            </div>

            <div id="role-form-errors" class="form-errors mt-4 hidden"></div>

            <div data-form-actions class="mt-6 flex justify-end gap-3">
                <button type="button" class="btn-ghost" x-on:click="show = false">{{ __('Cancel') }}</button>
                <button type="submit" id="role-save" class="btn-primary" data-loading-label="{{ __('Saving...') }}"
                        data-create-label="{{ __('Create role') }}" data-edit-label="{{ __('Save changes') }}">{{ __('Create role') }}</button>
            </div>

            <x-confirm-bar />
        </form>
    </x-modal>

    <x-delete-confirmation-modal :title="__('Delete role')" :message="__('This role will be removed. It cannot be deleted while a user still has it.')" />

    @vite('resources/js/pages/roles.js')
</x-app-layout>
