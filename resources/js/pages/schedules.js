/**
 * Schedules page (resources/views/schedules/index.blade.php).
 *
 * The same shape as pages/roles.js: an AJAX table, an Edit modal that asks before saving, a toast and a
 * table reload. The row's button carries the current values, so editing loads nothing.
 */
import { makeTable } from '../ui/table';
import { showToast } from '../ui/toast';
import { busy, confirmInline, coolingDown, emit, load, messages, send, showErrors } from '../ui/ajax';

const LOG_MS = 10000;

const start = () => {
    const tableElement = document.querySelector('#schedules-table');

    // The module stays loaded after you leave its page; there is nothing to wire elsewhere.
    if (!tableElement) {
        return;
    }

    const form = document.querySelector('#schedule-form');
    const errors = document.querySelector('#schedule-form-errors');
    const subject = document.querySelector('#schedule-subject');
    const saveButton = document.querySelector('#schedule-save');

    const table = makeTable(tableElement, {
        // The server's order is the catalogue order (farm, then White and Brown).
        order: [],
        // One page for every sync item.
        pageLength: 50,
        columns: [
            { data: 'sync' },
            { data: 'state' },
            { data: 'days' },
            { data: 'time', type: 'string' },
            { data: 'by', className: 'hidden sm:table-cell' },
            { data: 'action', orderable: false, searchable: false, className: 'whitespace-nowrap text-right' },
        ],
    });

    /* ---- scheduler log --------------------------------------------------- */

    const page = document.querySelector('#schedules-page');
    const log = page.querySelector('#scheduler-log');
    const checked = page.querySelector('#scheduler-checked');
    const down = page.querySelector('#scheduler-down');
    let logTimer;

    const refreshLog = async () => {
        const { ok, payload } = await load(log.dataset.endpoint);

        // The page was left while the request was out.
        if (!page.isConnected) {
            return;
        }

        if (ok) {
            const text = payload.text || log.dataset.empty;

            // Only when it changed, so a reader who scrolled up is not thrown back down.
            if (log.textContent !== text) {
                log.textContent = text;
                log.scrollTop = log.scrollHeight;
            }

            checked.textContent = payload.checked ? checked.dataset.label + ' ' + payload.checked : checked.dataset.never;
            down.classList.toggle('hidden', payload.alive);
        }

        logTimer = setTimeout(refreshLog, LOG_MS);
    };

    refreshLog();
    document.addEventListener('page-leave', () => clearTimeout(logTimer), { once: true });

    /* ---- editing --------------------------------------------------------- */

    tableElement.addEventListener('click', (event) => {
        const button = event.target.closest('[data-row-action]');

        if (!button || coolingDown(button)) {
            return;
        }

        form.reset();
        showErrors(errors, []);
        confirmInline(form, false);

        const days = JSON.parse(button.dataset.days).map(Number);

        // Not form.elements.item: that is the collection's own item() method, not this field.
        form.querySelector('input[name="item"]').value = button.dataset.item;
        form.elements.enabled.checked = button.dataset.enabled === '1';
        form.elements.time.value = button.dataset.time;
        form.querySelectorAll('input[name="days[]"]').forEach((box) => { box.checked = days.includes(Number(box.value)); });
        subject.textContent = button.dataset.name;

        emit('open-modal', 'schedule-modal');
    });

    let saving = false;

    form.querySelector('[data-confirm-no]').addEventListener('click', () => {
        if (!saving) {
            confirmInline(form, false);
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (saving) {
            return;
        }

        // Saved only by the bar's "Yes, save".
        const confirmed = event.submitter?.hasAttribute('data-confirm-yes');

        if (!confirmed) {
            showErrors(errors, []);
            confirmInline(form, true);

            return;
        }

        saving = true;

        const done = busy(event.submitter ?? saveButton);

        try {
            const { ok, payload } = await send(form);

            if (!ok) {
                showErrors(errors, messages(payload));
                confirmInline(form, false);

                return;
            }

            emit('close-modal', 'schedule-modal');
            showToast(payload.message);
            table.ajax.reload(null, false);
        } finally {
            saving = false;
            done();
        }
    });
};

// Once now, and again each time AJAX navigation (ui/navigate.js) brings this page back.
document.addEventListener('page-load', start);
start();
