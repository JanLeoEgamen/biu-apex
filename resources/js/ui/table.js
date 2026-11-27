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

// One row of pills where exactly one is active. Used for the page size and for every filter, so
// they look and behave alike. `onPick(value)` runs when a pill is chosen.
function pillGroup({ label, ariaLabel, options, active, onPick }) {
    const group = document.createElement('div');

    group.className = 'pill-group';
    group.setAttribute('role', 'group');
    group.setAttribute('aria-label', ariaLabel ?? label);
    group.innerHTML = '<span>' + escapeHtml(label) + '</span>'
        + options.map((option) => '<button type="button" data-value="' + escapeHtml(option.value) + '">' + escapeHtml(option.label) + '</button>').join('');

    const mark = (value) => group.querySelectorAll('button').forEach((button) => {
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

    return group;
}

/*
 * `filters`: [{ id, label, options: [{ label, value }], test(row, value) }]. The first option's
 * value should be '' (everything); `test` gets the feed row and the chosen value and says whether
 * the row stays. They go through DataTables' fixed searches, so they combine with each other and
 * with the search box, and paging and the entry count follow.
 */
export function makeTable(element, options = {}, filters = []) {
    return new DataTable(element, {
        processing: true,
        autoWidth: false,
        pageLength: PAGE_SIZES[0],
        ajax: element.dataset.endpoint,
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

            if (filters.length && topRow) {
                const bar = document.createElement('div');

                bar.className = 'filter-bar';

                filters.forEach((filter) => {
                    let chosen = filter.options[0]?.value ?? '';

                    api.search.fixed(filter.id, (searchData, rowData) => chosen === '' || filter.test(rowData, chosen));

                    bar.append(pillGroup({
                        label: filter.label,
                        options: filter.options,
                        active: chosen,
                        onPick: (value) => { chosen = value; api.draw(); },
                    }));
                });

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
            this.api().rows({ page: 'current' }).nodes().each((row, index) => row.style.setProperty('--row', index));
        },
        ...options,
    });
}
