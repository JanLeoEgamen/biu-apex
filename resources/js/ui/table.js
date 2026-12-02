/*
 * The one DataTable every CRUD page builds on (datatables.net; the server feed is Yajra's
 * DataTables::collection in the controller). The rows are all in the browser, so paging,
 * sorting, search and filters cost no request. Rows fade up one after another each time the table
 * draws (the --row delay is read by the table rules in resources/css/app.css).
 *
 * Layout: filters and search on top; "Show 10 25 50 100", the entry count and the paging below.
 */
import DataTable from 'datatables.net-dt';
import 'datatables.net-dt/css/dataTables.dataTables.css';

const PAGE_SIZES = [10, 25, 50, 100];

const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (character) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
}[character]));

const choiceButtons = (options) => options
    .map((option) => '<button type="button" data-value="' + escapeHtml(option.value) + '">' + escapeHtml(option.label) + '</button>')
    .join('');

// Keeps exactly one `button[data-value]` in `group` active; `onPick(value)` runs when one is chosen.
function choose(group, active, onPick) {
    const mark = (value) => group.querySelectorAll('button[data-value]').forEach((button) => {
        const on = button.dataset.value === String(value);

        button.classList.toggle('is-active', on);
        button.setAttribute('aria-pressed', String(on));
    });

    group.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-value]');

        if (button) {
            mark(button.dataset.value);
            onPick(button.dataset.value);
        }
    });

    mark(active);
}

// One row of pills: the rows-per-page control.
function pillGroup({ label, ariaLabel, options, active, onPick }) {
    const group = document.createElement('div');

    group.className = 'pill-group';
    group.setAttribute('role', 'group');
    group.setAttribute('aria-label', ariaLabel ?? label);
    group.innerHTML = '<span>' + escapeHtml(label) + '</span>' + choiceButtons(options);
    choose(group, active, onPick);

    return group;
}

// A themed dropdown (not a <select>, whose list CSS cannot style): every table filter.
// Alpine initialises it when it is inserted into the page.
function filterDropdown({ label, options, active, onPick }) {
    const box = document.createElement('div');
    const labelOf = (value) => options.find((option) => String(option.value) === String(value))?.label ?? '';

    box.className = 'filter-dropdown';
    box.setAttribute('x-data', '{ open: false }');
    box.setAttribute('@click.outside', 'open = false');
    box.setAttribute('@keydown.escape', 'open = false; $refs.toggle.focus()');
    box.setAttribute('@focusout', '$el.contains($event.relatedTarget) || (open = false)');
    box.innerHTML = '<button type="button" class="filter-toggle" x-ref="toggle" @click="open = !open" :aria-expanded="open">'
        + '<span>' + escapeHtml(label) + '</span><strong></strong>'
        + '<svg class="h-4 w-4 transition" :class="open && \'rotate-180\'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>'
        + '</button>'
        // Choosing closes the list and hands focus back to the toggle.
        + '<div class="filter-menu" role="group" aria-label="' + escapeHtml(label) + '" x-show="open" x-transition style="display: none" @click="open = false; $refs.toggle.focus()">'
        + choiceButtons(options)
        + '</div>';

    const current = box.querySelector('strong');

    current.textContent = labelOf(active);
    choose(box, active, (value) => {
        current.textContent = labelOf(value);
        onPick(value);
    });

    return box;
}

/*
 * The table feed. DataTables' own loader throws away a body whenever the status is 4xx, but the
 * production host (Apache, probably ModSecurity) stamps `406` on a feed Laravel built correctly
 * (docs/known-issues.md). So the body decides: a feed that parses and carries `data` is used
 * whatever the status. Returns an XHR-shaped object: DataTables keeps it as `jqXHR` and calls abort().
 * shortcut: a real 4xx that still carries a `data` array would be shown as rows, upgrade by
 * fixing the host rule and going back to `ajax: element.dataset.endpoint`.
 */
// DataTables' request object, flattened the way jQuery did: columns[0][data]=..., search[value]=...
function flatten(value, key = '', pairs = []) {
    if (value !== null && typeof value === 'object') {
        Object.entries(value).forEach(([name, inner]) => flatten(inner, key ? key + '[' + name + ']' : name, pairs));
    } else {
        pairs.push([key, value ?? '']);
    }

    return pairs;
}

function feed(url) {
    // A server side table (the audit log) asks for its page, order and search through `data`.
    return (data, callback) => {
        const controller = new AbortController();
        const xhr = { status: 0, abort: () => controller.abort() };
        const separator = url.includes('?') ? '&' : '?';
        const query = new URLSearchParams([...flatten(data), ['_', Date.now()]]);

        fetch(url + separator + query, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            credentials: 'same-origin',
            signal: controller.signal,
        }).then(async (response) => {
            xhr.status = response.status;

            // Signed out meanwhile: go to the sign-in page.
            if (response.status === 401) {
                location.reload();

                return;
            }

            const json = await response.json().catch(() => null);

            callback(Array.isArray(json?.data)
                ? json
                : { data: [], error: 'Could not load the table (HTTP ' + response.status + ').' });
        }).catch((error) => {
            // Our own abort (reload(), leaving the page) stays silent; a dropped connection is reported.
            if (error.name !== 'AbortError') {
                callback({ data: [], error: 'Could not load the table.' });
            }
        });

        return xhr;
    };
}

/*
 * `filters`: [{ id, label, options: [{ label, value }], test(row, value) }]. The first option's
 * value should be '' (everything); `test` gets the feed row and the chosen value and says whether
 * the row stays. They go through DataTables' fixed searches, so they combine with each other and
 * with the search box, and paging and the entry count follow.
 */
export function makeTable(element, options = {}, filters = []) {
    const table = new DataTable(element, {
        processing: true,
        autoWidth: false,
        pageLength: PAGE_SIZES[0],
        ajax: feed(element.dataset.endpoint),
        // The native page-length select is replaced by the pills built below (its popup cannot be themed).
        layout: { topStart: null },
        language: {
            search: '',
            searchPlaceholder: 'Search…',
            info: 'Showing _START_ to _END_ of _TOTAL_',
            infoEmpty: 'No rows to show',
            infoFiltered: '(filtered from _MAX_)',
            emptyTable: 'Nothing here yet',
            zeroRecords: 'No rows match the search or filters',
        },
        initComplete() {
            const api = this.api();
            const rows = api.table().container().querySelectorAll('.dt-layout-row');
            const topRow = rows[0];
            const bottomRow = rows[rows.length - 1];

            if (topRow) {
                const bar = document.createElement('div');
                // Card view is the same rows restyled (app.css), so one saved choice covers every table.
                const setView = (view) => api.table().container().classList.toggle('is-cards', view === 'cards');
                const phone = window.matchMedia('(max-width: 639px)').matches;
                const view = localStorage.getItem('table-view') ?? (phone ? 'cards' : 'table');

                bar.className = 'filter-bar';
                setView(view);

                filters.forEach((filter) => {
                    let chosen = filter.options[0]?.value ?? '';

                    api.search.fixed(filter.id, (searchData, rowData) => chosen === '' || filter.test(rowData, chosen));

                    bar.append(filterDropdown({
                        label: filter.label,
                        options: filter.options,
                        active: chosen,
                        onPick: (value) => { chosen = value; api.draw(); },
                    }));
                });

                // Beside the card's title when the table names a place for it, else after the filters.
                (document.querySelector(element.dataset.viewSlot || null) ?? bar).append(pillGroup({
                    label: 'View',
                    options: [{ label: 'Table', value: 'table' }, { label: 'Cards', value: 'cards' }],
                    active: view,
                    onPick: (value) => { localStorage.setItem('table-view', value); setView(value); },
                }));

                topRow.prepend(bar);
            }

            // "Show": below the table, with the entry count and the paging.
            bottomRow?.prepend(pillGroup({
                label: 'Show',
                ariaLabel: 'Rows per page',
                options: PAGE_SIZES.map((size) => ({ label: String(size), value: String(size) })),
                active: String(api.page.len()),
                onPick: (value) => { api.page.len(Number(value)).draw(); },
            }));
        },
        drawCallback() {
            const headers = this.api().columns().header().toArray().map((header) => header.textContent.trim());

            this.api().rows({ page: 'current' }).nodes().each((row, index) => {
                row.style.setProperty('--row', index);
                // Card view has no header row above each value, so every cell carries its own label.
                [...row.cells].forEach((cell, column) => { cell.dataset.label = headers[column]; });
            });
        },
        ...options,
    });

    // AJAX navigation removes the page without a reload; destroy() also aborts a request in flight.
    document.addEventListener('page-leave', () => table.destroy(), { once: true });

    return table;
}
