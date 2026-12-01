{{-- The "are you sure" for plain (not AJAX) forms marked `data-confirm="question"`. Behaviour: resources/js/ui/confirm.js. --}}
<x-modal name="confirm-modal" maxWidth="md" focusable>
    <div class="p-6">
        <h3 id="confirm-modal-message" class="text-lg font-semibold text-slate-900 dark:text-white"></h3>

        <div class="mt-6 flex justify-end gap-3">
            <button type="button" class="btn-ghost" x-on:click="show = false">{{ __('Cancel') }}</button>
            <button type="button" id="confirm-modal-yes" class="btn-primary" x-on:click="show = false">{{ __('Yes, save') }}</button>
        </div>
    </div>
</x-modal>
