/**
 * Roles page (resources/views/roles/index.blade.php).
 *
 * The same shape as pages/users.js: an AJAX table, one modal for Add and Edit, a shared delete
 * confirmation, JSON answers, a toast, and a table reload. The role form holds the grouped
 * permission picker; boxes you may not give (AccessGuard) are rendered disabled by the server and
 * are never touched here.
 */
import { makeTable } from '../ui/table';
import { showToast } from '../ui/toast';
import { busy, confirmInline, coolingDown, emit, load, messages, send, showErrors } from '../ui/ajax';

const start = () => {
    const tableElement = document.querySelector('#roles-table');

    // The module stays loaded after you leave its page; there is nothing to wire elsewhere.
    if (!tableElement) {
        return;
    }

    const addButton = document.querySelector('#add-role');
    const form = document.querySelector('#role-form');
    const formErrors = document.querySelector('#role-form-errors');
    const title = document.querySelector('#role-modal-title');
    const saveButton = document.querySelector('#role-save');
    const deleteForm = document.querySelector('#delete-modal-form');
    const deleteErrors = document.querySelector('#delete-modal-errors');
    const deleteButton = document.querySelector('#delete-modal-button');
    const deleteSubject = document.querySelector('#delete-modal-subject');

    if (!form || !deleteForm) {
        console.warn('The roles page is incomplete; nothing was wired.');

        return;
    }

    const method = form.querySelector('input[name="_method"]');

    /* ---- table ----------------------------------------------------------- */

    // Two filters, applied in the browser to the feed rows: what kind of role, and whether anyone has it.
    const filters = [
        {
            id: 'type',
            label: 'Type',
            options: [{ label: 'All', value: '' }, { label: 'Protected', value: 'protected' }, { label: 'Custom', value: 'custom' }],
            test: (row, value) => Boolean(row.is_protected) === (value === 'protected'),
        },
        {
            id: 'usage',
            label: 'Usage',
            options: [{ label: 'All', value: '' }, { label: 'In use', value: 'used' }, { label: 'Unused', value: 'unused' }],
            test: (row, value) => (Number(row.users_count) > 0) === (value === 'used'),
        },
    ];

    const table = makeTable(tableElement, {
        order: [[0, 'asc']],
        columns: [
            // The server renders the name with its "protected" tag; sorting and search use the plain text.
            { data: 'role', render: (value, type) => (type === 'display' ? value : String(value).replace(/<[^>]*>/g, '')) },
            { data: 'permissions_count', className: 'hidden sm:table-cell' },
            { data: 'users_count', className: 'hidden sm:table-cell' },
            { data: 'action', orderable: false, searchable: false, className: 'whitespace-nowrap text-right' },
        ],
    }, filters);

    const reload = () => table.ajax.reload(null, false);

    /* ---- the form modal -------------------------------------------------- */

    const boxes = () => form.querySelectorAll('input[type="checkbox"][name="permissions[]"]');

    // Each "select all" box mirrors its group: ticked, empty, or a dash for some. Locked boxes never move.
    const free = (group) => [...group.querySelectorAll('input[name="permissions[]"]:not(:disabled)')];

    const refreshPicker = () => {
        form.querySelectorAll('[data-select-all]').forEach((all) => {
            const inside = free(all.closest('[data-group]'));
            const ticked = inside.filter((box) => box.checked).length;

            all.disabled = inside.length === 0;
            all.checked = ticked > 0 && ticked === inside.length;
            all.indeterminate = ticked > 0 && ticked < inside.length;
        });

        form.querySelectorAll('[data-group-count]').forEach((count) => {
            const inside = [...count.closest('[data-group]').querySelectorAll('input[name="permissions[]"]')];

            count.textContent = `${inside.filter((box) => box.checked).length} / ${inside.length}`;
        });

        form.querySelector('[data-selected-count]').textContent = [...boxes()].filter((box) => box.checked).length;
    };

    form.addEventListener('change', (event) => {
        if (event.target.matches('[data-select-all]')) {
            free(event.target.closest('[data-group]')).forEach((box) => { box.checked = event.target.checked; });
        }

        refreshPicker();
    });

    const open = (mode, record = null, updateUrl = null) => {
        form.reset();
        showErrors(formErrors, []);
        confirmInline(form, false);

        const editing = mode === 'edit';

        form.action = editing ? updateUrl : form.dataset.storeUrl;
        method.disabled = !editing;
        title.textContent = editing ? title.dataset.editTitle : title.dataset.createTitle;
        saveButton.textContent = editing ? saveButton.dataset.editLabel : saveButton.dataset.createLabel;

        const granted = (record?.permissions ?? []).map(Number);

        boxes().forEach((box) => { box.checked = granted.includes(Number(box.value)); });
        refreshPicker();

        if (editing) {
            form.elements.name.value = record.name ?? '';
        }

        emit('open-modal', 'role-modal');
    };

    addButton?.addEventListener('click', () => open('create'));

    tableElement.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-row-action]');

        if (!button || button.disabled || coolingDown(button)) {
            return;
        }

        if (button.dataset.rowAction === 'edit') {
            const done = busy(button);

            try {
                const { ok, payload } = await load(button.dataset.editUrl);

                if (!ok) {
                    showToast(messages(payload)[0] ?? 'Unable to load this role.', 'error');

                    return;
                }

                open('edit', payload, button.dataset.updateUrl);
            } finally {
                done();
            }

            return;
        }

        if (button.dataset.rowAction === 'delete') {
            deleteForm.action = button.dataset.deleteUrl;
            deleteSubject.textContent = button.dataset.name ?? '';
            showErrors(deleteErrors, []);
            emit('open-modal', 'delete-confirmation-modal');
        }
    });

    /* ---- saving ---------------------------------------------------------- */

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

        // An edit is saved only by the bar's "Yes, save"; creating needs no confirmation.
        const confirmed = event.submitter?.hasAttribute('data-confirm-yes');

        if (!method.disabled && !confirmed) {
            showErrors(formErrors, []);
            confirmInline(form, true);

            return;
        }

        saving = true;
        showErrors(formErrors, []);

        const done = busy(confirmed ? event.submitter : saveButton);

        try {
            const { ok, payload } = await send(form);

            if (!ok) {
                showErrors(formErrors, messages(payload));
                confirmInline(form, false);

                return;
            }

            emit('close-modal', 'role-modal');
            showToast(payload.message);
            reload();
        } finally {
            saving = false;
            done();
        }
    });

    /* ---- deleting -------------------------------------------------------- */

    let deleting = false;

    deleteForm.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (deleting) {
            return;
        }

        deleting = true;

        const done = busy(deleteButton);

        try {
            const { ok, payload } = await send(deleteForm);

            if (!ok) {
                showErrors(deleteErrors, messages(payload));

                return;
            }

            emit('close-modal', 'delete-confirmation-modal');
            showToast(payload.message);
            reload();
        } finally {
            deleting = false;
            done();
        }
    });
};

// Once now, and again each time AJAX navigation (ui/navigate.js) brings this page back.
document.addEventListener('page-load', start);
start();
