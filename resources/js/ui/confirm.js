/*
 * Asks before a plain form marked `data-confirm="question"` is submitted, in the layout's confirm modal
 * (resources/views/components/confirm-modal.blade.php). Loaded once by app.js, so it also covers pages
 * brought in by AJAX navigation. The AJAX modals confirm inline instead (ui/ajax.js).
 */
import { emit } from './ajax';

let waiting;

document.addEventListener('submit', (event) => {
    const form = event.target.closest('form[data-confirm]');

    if (!form) {
        return;
    }

    event.preventDefault();
    waiting = form;
    document.querySelector('#confirm-modal-message').textContent = form.dataset.confirm;
    emit('open-modal', 'confirm-modal');
});

document.addEventListener('click', (event) => {
    if (event.target.closest('#confirm-modal-yes')) {
        // submit() fires no `submit` event, so this does not ask again.
        waiting?.submit();
        waiting = null;
    }
});

// Browser Back with the question open: the form it was about is gone.
document.addEventListener('page-leave', () => emit('close-modal', 'confirm-modal'));
