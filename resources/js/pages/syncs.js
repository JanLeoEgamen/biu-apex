/**
 * EPP Sync, Farm Planning, Daily Farm and Data Updates pages (resources/views/syncs/index.blade.php).
 *
 * A run button opens the confirmation, which posts the chosen items. The live log is polled (fast
 * while something runs, slowly otherwise, so a teammate's run shows up too) and the history table
 * reloads every few seconds while a run is still queued or running. A row's Log button opens that
 * run's log in a modal, updated while it runs; Stop cancels it.
 */
import { makeTable } from '../ui/table';
import { showToast } from '../ui/toast';
import { busy, coolingDown, emit, load, messages, send, showErrors } from '../ui/ajax';

const REFRESH_MS = 5000;
const LOG_BUSY_MS = 1500;
const LOG_IDLE_MS = 10000;

const start = () => {
    const page = document.querySelector('#syncs-page');

    // The module stays loaded after you leave its page; there is nothing to wire elsewhere.
    if (!page) {
        return;
    }

    const tableElement = page.querySelector('#syncs-table');
    const form = document.querySelector('#run-form');
    const inputs = document.querySelector('#run-inputs');
    const subject = document.querySelector('#run-subject');
    const errors = document.querySelector('#run-errors');
    const runButton = document.querySelector('#run-button');

    /* ---- history --------------------------------------------------------- */

    const all = { label: 'All', value: '' };
    const filters = [
        {
            id: 'sync',
            label: 'Sync',
            options: [all, ...JSON.parse(tableElement.dataset.filterSyncs).map((name) => ({ label: name, value: name }))],
            test: (row, value) => row.sync === value,
        },
        {
            id: 'status',
            label: 'Status',
            options: [all, ...['Queued', 'Running', 'Stopping', 'Success', 'Failed', 'Test', 'Cancelled']
                .map((name) => ({ label: name, value: name.toLowerCase() }))],
            test: (row, value) => row.status === value,
        },
        {
            id: 'trigger',
            label: 'Started',
            options: [all, { label: 'By hand', value: 'manual' }, { label: 'By schedule', value: 'scheduled' }],
            test: (row, value) => Boolean(Number(row.scheduled)) === (value === 'scheduled'),
        },
    ];

    const table = makeTable(tableElement, {
        // The server already sends the newest run first.
        order: [],
        // It refreshes itself every few seconds; a "Processing" box each time would blink.
        processing: false,
        columns: [
            { data: 'sync' },
            { data: 'state' },
            { data: 'period', className: 'hidden sm:table-cell' },
            { data: 'by', className: 'hidden sm:table-cell' },
            { data: 'queued', type: 'string', className: 'hidden sm:table-cell' },
            { data: 'details' },
            { data: 'action', orderable: false, searchable: false, className: 'whitespace-nowrap text-right' },
        ],
    }, filters);

    // Only the first draw animates: replaying the row fade on every refresh reads as flicker.
    const reload = () => {
        tableElement.classList.add('is-refreshing');
        table.ajax.reload(null, false);
    };

    let timer;

    table.on('xhr', (event, settings, json) => {
        clearTimeout(timer);

        if (json?.data?.some((row) => row.unfinished)) {
            timer = setTimeout(reload, REFRESH_MS);
        }
    });

    document.addEventListener('page-leave', () => clearTimeout(timer), { once: true });

    /* ---- live log -------------------------------------------------------- */

    const log = page.querySelector('#sync-log');
    let logTimer;

    // Put new text in a log box, following the newest line unless the reader has scrolled up.
    const paint = (box, text) => {
        const following = box.scrollHeight - box.scrollTop - box.clientHeight < 30;

        if (box.textContent !== text) {
            box.textContent = text;

            if (following) {
                box.scrollTop = box.scrollHeight;
            }
        }
    };

    // The same lines as a table. A plain one on purpose: DataTables would redraw and animate every 1.5s.
    const logTable = page.querySelector('#sync-log-table');
    const logBody = logTable.querySelector('tbody');
    const viewButtons = page.querySelectorAll('#log-view button');
    let shownRows = '';

    const paintTable = (rows) => {
        const key = JSON.stringify(rows);

        // Redrawn only when something changed, so a reader's place and selection stay.
        if (key === shownRows) {
            return;
        }

        shownRows = key;

        const following = logTable.scrollHeight - logTable.scrollTop - logTable.clientHeight < 30;

        // textContent, never innerHTML: messages hold whatever MergePoint answered.
        logBody.replaceChildren(...(rows.length ? rows : [{ message: log.dataset.empty }]).map((row, index) => {
            const line = document.createElement('tr');
            // A started, unfinished run shows a spinner on its newest line only.
            const working = ['running', 'stopping'].includes(row.status) && rows[index + 1]?.run !== row.run;

            if (row.status === 'success') {
                line.className = 'bg-emerald-50 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-200';
            } else if (row.status === 'failed') {
                line.className = 'bg-rose-50 text-rose-800 dark:bg-rose-900/30 dark:text-rose-200';
            }

            ['time', 'sync', 'by', 'status', 'message'].forEach((field) => {
                const cell = document.createElement('td');

                cell.className = field === 'message' ? 'min-w-[14rem] px-3 py-1.5 align-top' : 'whitespace-nowrap px-3 py-1.5 align-top';
                cell.textContent = row[field] ?? '';

                if (field === 'status' && working) {
                    const spinner = document.createElement('span');

                    spinner.className = 'mr-1.5 inline-block h-3 w-3 animate-spin rounded-full border-2 border-indigo-500 border-t-transparent align-middle';
                    spinner.setAttribute('aria-hidden', 'true');
                    cell.prepend(spinner);
                }

                line.append(cell);
            });

            return line;
        }));

        if (following) {
            logTable.scrollTop = logTable.scrollHeight;
        }
    };

    // Text or table, remembered in the browser.
    const setView = (view) => {
        const box = view === 'table' ? logTable : log;

        log.classList.toggle('hidden', view === 'table');
        logTable.classList.toggle('hidden', view !== 'table');
        viewButtons.forEach((button) => {
            const on = button.dataset.value === view;

            button.classList.toggle('is-active', on);
            button.setAttribute('aria-pressed', String(on));
        });
        // A hidden box cannot scroll, so jump to the newest line when it appears.
        box.scrollTop = box.scrollHeight;
        localStorage.setItem('log-view', view);
    };

    viewButtons.forEach((button) => button.addEventListener('click', () => setView(button.dataset.value)));
    setView(localStorage.getItem('log-view') === 'table' ? 'table' : 'text');

    /* ---- the cards' last run --------------------------------------------- */

    const STATUS_TEXT = {
        success: 'text-emerald-600 dark:text-emerald-400',
        failed: 'text-rose-600 dark:text-rose-400',
        running: 'text-indigo-600 dark:text-indigo-300',
    };
    const periodLabel = document.querySelector('#run-period');
    // The server's current month, and the one picked in the month box ('' = current).
    let currentPeriod = periodLabel?.textContent;
    let pickedPeriod = '';
    let shownState;

    // A toast for each run that has ended since the last poll (none for what had ended on arrival).
    const ENDED = { success: 'finished', test: 'finished (test mode, nothing sent)', failed: 'failed', cancelled: 'was cancelled' };
    let ended;

    const announce = (last) => {
        const now = Object.values(last).filter((run) => ENDED[run.status]);

        now.filter((run) => ended && !ended.has(run.id)).forEach((run) => {
            showToast(run.label + ' ' + ENDED[run.status] + '.', ['success', 'test'].includes(run.status) ? 'success' : 'error');
        });
        ended = new Set([...(ended ?? []), ...now.map((run) => run.id)]);
    };

    const paintCards = ({ busy: busyItems, last, period }) => {
        // The server refuses a request holding any busy item, so "Both" and "Run all" lock too.
        page.querySelectorAll('[data-run]').forEach((button) => {
            button.disabled = JSON.parse(button.dataset.run).some((item) => busyItems.includes(item));
        });

        page.querySelectorAll('[data-last]').forEach((line) => {
            const run = last[line.dataset.last];
            const name = line.dataset.name ?? 'Last run';

            line.textContent = name + ': ' + (run ? [run.status, run.when, run.by].join(' · ') : 'never run');
            line.className = (line.dataset.name ? '' : 'mt-1 ') + 'text-xs ' + (STATUS_TEXT[run?.status] ?? 'text-slate-500 dark:text-slate-400');
        });

        if (periodLabel && period) {
            currentPeriod = period;
            periodLabel.textContent = pickedPeriod || period;
        }

        // A teammate's or a scheduled run: the history has no timer of its own running then.
        announce(last);

        const state = JSON.stringify([busyItems, last]);

        if (shownState && state !== shownState) {
            reload();
        }

        shownState = state;
    };

    const refreshLog = async () => {
        const { ok, payload } = await load(log.dataset.endpoint);

        // The page was left while the request was out.
        if (!page.isConnected) {
            return;
        }

        if (ok) {
            paint(log, payload.text || log.dataset.empty);
            paintTable(payload.rows);
            paintCards(payload);
        }

        // Cleared here, not before the request, so two overlapping calls leave one timer.
        clearTimeout(logTimer);
        logTimer = setTimeout(refreshLog, payload.unfinished ? LOG_BUSY_MS : LOG_IDLE_MS);
    };

    refreshLog();
    document.addEventListener('page-leave', () => clearTimeout(logTimer), { once: true });

    /* ---- one run's log, in a modal ---------------------------------------- */

    const runLog = document.querySelector('#run-log');
    const runLogTitle = document.querySelector('#run-log-title');
    let runLogTimer;
    let openRun = null;

    const refreshRunLog = async () => {
        const wanted = openRun;
        // The endpoint already carries a query (?page=).
        const url = new URL(log.dataset.endpoint);

        url.searchParams.set('run', wanted);

        const { ok, payload } = await load(url.toString());

        // Left the page, closed the modal, or opened another run while the request was out.
        if (!page.isConnected || wanted !== openRun || !runLog.getClientRects().length) {
            return;
        }

        if (ok) {
            paint(runLog, payload.text);
        }

        // A finished run's log no longer changes.
        clearTimeout(runLogTimer);

        if (!ok || payload.unfinished) {
            runLogTimer = setTimeout(refreshRunLog, LOG_BUSY_MS);
        }
    };

    const showRunLog = (runId, name) => {
        clearTimeout(runLogTimer);
        openRun = runId;
        runLogTitle.textContent = runLogTitle.dataset.title + ': ' + name;
        runLog.textContent = '';
        emit('open-modal', 'log-modal');
        refreshRunLog();
    };

    document.addEventListener('page-leave', () => clearTimeout(runLogTimer), { once: true });

    /* ---- one row: its log, or stop it ------------------------------------ */

    const stopForm = document.querySelector('#stop-form');

    tableElement.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-row-action]');

        if (!button || button.disabled || coolingDown(button)) {
            return;
        }

        if (button.dataset.rowAction === 'log') {
            showRunLog(button.dataset.runId, button.dataset.name);

            return;
        }

        stopForm.action = button.dataset.cancelUrl;

        const done = busy(button);

        try {
            const { ok, payload } = await send(stopForm);

            showToast(messages(payload)[0] ?? 'Could not stop the run.', ok ? 'success' : 'error');
            reload();
            refreshLog();
        } finally {
            done();
        }
    });

    /* ---- running --------------------------------------------------------- */

    page.addEventListener('click', (event) => {
        const button = event.target.closest('[data-run]');

        if (!button || coolingDown(button)) {
            return;
        }

        const hidden = (name, value) => {
            const input = document.createElement('input');

            input.type = 'hidden';
            input.name = name;
            input.value = value;

            return input;
        };
        // Only a sync that takes a date (DTR STS) names a date box.
        const date = button.dataset.dateFrom ? page.querySelector(button.dataset.dateFrom).value : null;

        // EPP Sync and Farm Planning have one month box for the whole page; on Data Updates only the
        // summaries refresh names its own (data-month-from), so a DTR STS run never sends a month.
        const month = page.querySelector(button.dataset.monthFrom ?? '#run-month')?.value ?? '';
        // A browser without a month picker leaves free text: show it as typed, the server refuses it.
        pickedPeriod = /^\d{4}-(0[1-9]|1[0-2])$/.test(month)
            ? new Date(month + '-01T00:00').toLocaleString('en-US', { month: 'long', year: 'numeric' })
            : month;

        inputs.replaceChildren(
            ...JSON.parse(button.dataset.run).map((script) => hidden('scripts[]', script)),
            ...(date === null ? [] : [hidden('date', date)]),
            ...(month ? [hidden('period', month)] : []),
        );
        const when = date || pickedPeriod;
        subject.textContent = button.dataset.label + (when ? ' for ' + when : '');

        if (periodLabel) {
            periodLabel.textContent = pickedPeriod || currentPeriod;
        }

        // Only the pages that replace a month's sheet rows have a current month to compare with.
        const warning = periodLabel && pickedPeriod && pickedPeriod !== currentPeriod
            ? 'Not the current month: check that the sheets hold the data for ' + pickedPeriod + '.'
            : '';
        document.querySelector('#run-note').textContent = [warning, button.dataset.note].filter(Boolean).join(' ');
        showErrors(errors, []);
        emit('open-modal', 'run-modal');
    });

    let sending = false;

    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (sending) {
            return;
        }

        sending = true;

        const done = busy(runButton);

        try {
            const { ok, payload } = await send(form);

            if (!ok) {
                showErrors(errors, messages(payload));

                return;
            }

            emit('close-modal', 'run-modal');
            showToast(payload.message);
            reload();
            refreshLog();
        } finally {
            sending = false;
            done();
        }
    });
};

// Once now, and again each time AJAX navigation (ui/navigate.js) brings this page back.
document.addEventListener('page-load', start);
start();
