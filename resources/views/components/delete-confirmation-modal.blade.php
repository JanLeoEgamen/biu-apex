{{--
    The delete confirmation, shared by the AJAX pages. Inner ids are fixed ("delete-modal-*") because a page
    only ever has one; the page module (resources/js/pages/*.js) fills in the record's action URL and name,
    then submits the form over AJAX. Deletes ask first, always.

    <x-delete-confirmation-modal :message="__('Delete this user?')" />
--}}
@props([
    'title' => __('Confirm delete'),
    'message' => __('Are you sure you want to delete this record?'),
    'confirmLabel' => __('Delete'),
])

<x-modal name="delete-confirmation-modal" maxWidth="md">
    <div class="p-6">
        <div class="flex items-start gap-4">
            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-rose-50 text-rose-500 ring-8 ring-rose-50/60">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>
            </span>
            <div class="min-w-0 flex-1">
                <h3 class="text-lg font-semibold text-slate-900 dark:text-white">{{ $title }}</h3>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-300">{{ $message }}</p>
                <p id="delete-modal-subject" class="mt-2 truncate text-sm font-semibold text-slate-800 dark:text-white"></p>
            </div>
        </div>

        <div id="delete-modal-errors" class="form-errors mt-4 hidden"></div>

        <div class="mt-6 flex justify-end gap-3">
            <button type="button" class="btn-ghost" x-on:click="show = false">{{ __('Cancel') }}</button>
            <form id="delete-modal-form" method="POST" action="">
                @csrf
                <input type="hidden" name="_method" value="DELETE">
                <button type="submit" id="delete-modal-button" data-loading-label="{{ __('Deleting...') }}" class="btn-danger">{{ $confirmLabel }}</button>
            </form>
        </div>
    </div>
</x-modal>
