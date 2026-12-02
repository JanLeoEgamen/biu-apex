{{-- The whole Users feature lives on this one page: the table (fed by AJAX from UserController@index),
     the Add/Edit modal and the delete confirmation. Behaviour: resources/js/pages/users.js. --}}
<x-app-layout :title="__('Users')">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="text-2xl font-bold tracking-tight text-slate-800 dark:text-slate-100">{{ __('Users') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ __('Who can sign in, and the roles that decide what they can do.') }}</p>
            </div>
            @can('create users')
                <button type="button" id="add-user" class="btn-primary">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                    {{ __('Invite user') }}
                </button>
            @endcan
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl px-4 pb-12 pt-2 sm:px-6 lg:px-8">
        <div class="layer-card p-4 sm:p-6">
            {{-- Rows come from this route's AJAX response; `data-endpoint` is read by pages/users.js. --}}
            <table id="users-table" data-endpoint="{{ route('users.index') }}" data-filter-roles="{{ json_encode($roleNames) }}" class="w-full">
                <thead>
                    <tr>
                        <th scope="col">{{ __('Name') }}</th>
                        <th scope="col" class="hidden sm:table-cell">{{ __('Email') }}</th>
                        <th scope="col">{{ __('Roles') }}</th>
                        <th scope="col" class="text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>

    {{-- Add / Edit: one modal, switched between the two by the page module. --}}
    <x-modal name="user-modal" maxWidth="lg">
        <form id="user-form" method="POST" action="" data-store-url="{{ route('users.store') }}" class="p-6" novalidate>
            @csrf
            <input type="hidden" name="_method" value="PUT" disabled>

            <h3 id="user-modal-title" data-create-title="{{ __('Invite user') }}" data-edit-title="{{ __('Edit user') }}"
                class="text-xl font-bold text-slate-800 dark:text-white">{{ __('Invite user') }}</h3>
            <p data-create-only class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ __('They get an email inviting them to sign in. Their name is filled in the first time they sign in with Google.') }}</p>

            <div class="mt-5 space-y-4">
                <div data-edit-only class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-input-label for="user-first-name" :value="__('First name')" />
                        <x-text-input id="user-first-name" name="first_name" type="text" class="mt-1 block w-full" autocomplete="off" />
                    </div>
                    <div>
                        <x-input-label for="user-last-name" :value="__('Last name')" />
                        <x-text-input id="user-last-name" name="last_name" type="text" class="mt-1 block w-full" autocomplete="off" />
                    </div>
                </div>

                <div>
                    <x-input-label for="user-email" :value="__('Email')" />
                    <x-text-input id="user-email" name="email" type="email" class="mt-1 block w-full" autocomplete="off" required />
                </div>

                <div data-edit-only class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-input-label for="user-password" :value="__('Password')" />
                        <x-text-input id="user-password" name="password" type="password" class="mt-1 block w-full" autocomplete="new-password" />
                        <p class="mt-1 text-xs text-slate-400">{{ __('Leave blank to keep the current one.') }}</p>
                    </div>
                    <div>
                        <x-input-label for="user-password-confirmation" :value="__('Confirm password')" />
                        <x-text-input id="user-password-confirmation" name="password_confirmation" type="password" class="mt-1 block w-full" autocomplete="new-password" />
                    </div>
                </div>

                {{-- A user always has at least one role. Only roles you may give are listed (AccessGuard); the server checks again. --}}
                <fieldset>
                    <legend class="text-sm font-medium text-slate-700 dark:text-slate-300">{{ __('Roles') }}</legend>
                    <p id="user-own-roles-note" class="mt-1 hidden text-xs text-amber-600">{{ __('You cannot change your own roles. Ask another administrator.') }}</p>
                    <div id="user-roles" class="mt-2 grid gap-2 sm:grid-cols-2">
                        @forelse ($grantableRoles as $role)
                            <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-700 transition duration-200 hover:border-indigo-200 hover:bg-indigo-50/60 has-[:checked]:border-indigo-300 has-[:checked]:bg-indigo-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700/60 dark:has-[:checked]:border-indigo-500 dark:has-[:checked]:bg-indigo-900/40">
                                <input type="checkbox" name="roles[]" value="{{ $role['id'] }}" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-300">
                                {{ $role['name'] }}
                            </label>
                        @empty
                            <p class="text-sm text-slate-500">{{ __('There is no role you may give. Ask a Super Admin.') }}</p>
                        @endforelse
                    </div>
                </fieldset>
            </div>

            <div id="user-form-errors" class="form-errors mt-4 hidden"></div>

            <div data-form-actions class="mt-6 flex justify-end gap-3">
                <button type="button" class="btn-ghost" x-on:click="show = false">{{ __('Cancel') }}</button>
                <button type="submit" id="user-save" class="btn-primary" data-loading-label="{{ __('Saving...') }}"
                        data-create-label="{{ __('Send invitation') }}" data-edit-label="{{ __('Save changes') }}">{{ __('Send invitation') }}</button>
            </div>

            <x-confirm-bar />
        </form>
    </x-modal>

    <x-delete-confirmation-modal :title="__('Delete user')" :message="__('This user will be removed and can no longer sign in.')" />

    @vite('resources/js/pages/users.js')
</x-app-layout>
