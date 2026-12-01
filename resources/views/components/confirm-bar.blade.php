{{--
    The inline "are you sure" of a form that is already in a modal (a second modal on top would hide what is
    being saved). It takes the place of the `data-form-actions` row; resources/js/ui/ajax.js `confirmInline` swaps them.
--}}
<div data-confirm-bar role="group" aria-label="{{ __('Save these changes?') }}"
     class="mt-6 flex hidden flex-wrap items-center justify-end gap-3 rounded-xl bg-amber-50 p-3 dark:bg-amber-900/30">
    <p class="me-auto text-sm font-medium text-amber-800 dark:text-amber-200">{{ __('Save these changes?') }}</p>
    <button type="button" data-confirm-no class="btn-ghost">{{ __('Keep editing') }}</button>
    <button type="submit" data-confirm-yes data-loading-label="{{ __('Saving...') }}" class="btn-primary">{{ __('Yes, save') }}</button>
</div>
