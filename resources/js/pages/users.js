/**
 * Users page (resources/views/users/index.blade.php).
 *
 * Same shape as Cucina's pages/users.js: the table is fed by UserController@index over AJAX,
 * Add and Edit open ONE modal (the form's action and `_method` are switched for the mode), Delete
 * asks first in the shared confirmation modal, and every write is a fetch that answers JSON
 * ({ status, message } or a 422 with `errors`). After a write the toast says what happened and
 * the table reloads in place: the page itself never reloads.
 */
import { makeTable } from '../ui/table';
import { showToast } from '../ui/toast';
import { busy, confirmInline, coolingDown, emit, escapeHtml, load, messages, send, showErrors } from '../ui/ajax';

const start = () => {
    const tableElement = document.querySelector('#users-table');

    // The module stays loaded after you leave its page; there is nothing to wire elsewhere.
    if (!tableElement) {
        return;
    }

    const addButton = document.querySelector('#add-user');
    const form = document.querySelector('#user-form');
    const formErrors = document.querySelector('#user-form-errors');
    const title = document.querySelector('#user-modal-title');
    const saveButton = document.querySelector('#user-save');
    const rolesBox = document.querySelector('#user-roles');
    const ownNote = document.querySelector('#user-own-roles-note');
    const deleteForm = document.querySelector('#delete-modal-form');
    const deleteErrors = document.querySelector('#delete-modal-errors');
    const deleteButton = document.querySelector('#delete-modal-button');
    const deleteSubject = document.querySelector('#delete-modal-subject');

    if (!form || !deleteForm) {
        console.warn('The users page is incomplete; nothing was wired.');

        return;
    }

    const method = form.querySelector('input[name="_method"]');

    /* ---- table ----------------------------------------------------------- */

    // Filter by role: one pill per role (the view lists them all, not just the ones in use) plus "All".
    const roleNames = JSON.parse(tableElement.dataset.filterRoles ?? '[]');

    const filters = [{
        id: 'role',
        label: 'Role',
        options: [{ label: 'All', value: '' }, ...roleNames.map((name) => ({ label: name, value: name }))],
        test: (row, value) => (row.role_names ?? []).includes(value),
    }, {
        id: 'status',
        label: 'Status',
        options: [{ label: 'All', value: '' }, { label: 'Active', value: 'active' }, { label: 'Invited', value: 'invited' }],
        test: (row, value) => Boolean(row.invited) === (value === 'invited'),
    }];

    const table = makeTable(tableElement, {
        order: [[0, 'asc']],
        columns: [
            {
                data: 'name',
                render: (value, type, row) => (type === 'display'
                    ? '<span class="font-medium text-slate-800 dark:text-slate-100">' + escapeHtml(value) + '</span>'
                        + (row.invited ? ' <span class="layer-tag">Invited</span>' : '')
                    : value),
            },
            { data: 'email', className: 'hidden sm:table-cell' },
            // Rendered by the server (chips); sorting markup would mean nothing.
            { data: 'roles', orderable: false },
            { data: 'action', orderable: false, searchable: false, className: 'whitespace-nowrap text-right' },
        ],
    }, filters);

    const reload = () => table.ajax.reload(null, false);

    /* ---- the form modal -------------------------------------------------- */

    const boxes = () => form.querySelectorAll('input[type="checkbox"][name="roles[]"]');

    // Put the form in create or edit mode. A blank password means "keep the stored one" on the server.
    const open = (mode, record = null, updateUrl = null) => {
        form.reset();
        showErrors(formErrors, []);
        confirmInline(form, false);

        const editing = mode === 'edit';

        form.action = editing ? updateUrl : form.dataset.storeUrl;
        method.disabled = !editing;
        // Inviting asks for the email and roles only.
        form.querySelectorAll('[data-edit-only]').forEach((element) => element.classList.toggle('hidden', !editing));
        form.querySelector('[data-create-only]').classList.toggle('hidden', editing);
        title.textContent = editing ? title.dataset.editTitle : title.dataset.createTitle;
        saveButton.textContent = editing ? saveButton.dataset.editLabel : saveButton.dataset.createLabel;

        const picked = (record?.roles ?? []).map(Number);

        boxes().forEach((box) => { box.checked = picked.includes(Number(box.value)); });

        // Your own roles never change (the server refuses it); the boxes are locked to say so.
        // They stay enabled underneath so the current ones are still submitted.
        const own = Boolean(record?.is_own);

        rolesBox.classList.toggle('pointer-events-none', own);
        rolesBox.classList.toggle('opacity-60', own);
        ownNote.classList.toggle('hidden', !own);

        if (editing) {
            form.elements.first_name.value = record.first_name ?? '';
            form.elements.last_name.value = record.last_name ?? '';
            form.elements.email.value = record.email ?? '';
        }

        emit('open-modal', 'user-modal');
    };

    addButton?.addEventListener('click', () => open('create'));

    // Rows are injected by DataTables, so the row actions are handled by delegation.
    tableElement.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-row-action]');

        if (!button || button.disabled || coolingDown(button)) {
            return;
        }

        if (button.dataset.rowAction === 'edit') {
            // Labelled and blocked while the record is fetched, so a click cannot queue behind the one running.
            const done = busy(button);

            try {
                const { ok, payload } = await load(button.dataset.editUrl);

                if (!ok) {
                    showToast(messages(payload)[0] ?? 'Unable to load this user.', 'error');

                    return;
                }

                open('edit', payload, button.dataset.updateUrl);
            } finally {
                done();
            }

            return;
        }

        if (button.dataset.rowAction === 'invite') {
            // The row is not a form: one is built to carry the CSRF token.
            const request = document.createElement('form');

            request.action = button.dataset.inviteUrl;
            request.append(form.querySelector('input[name="_token"]').cloneNode());

            const done = busy(button);

            try {
                const { ok, payload } = await send(request);

                showToast(ok ? payload.message : messages(payload)[0] ?? 'Unable to send the invitation.', ok ? 'success' : 'error');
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

        // A second submit while the request is in flight would save twice.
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
                // The modal stays open with the input and the errors.
                showErrors(formErrors, messages(payload));
                confirmInline(form, false);

                return;
            }

            emit('close-modal', 'user-modal');
            showToast(payload.message);
            reload();
        } finally {
            saving = false;
            done();
        }
    });

    /* ---- deleting (a soft delete on the server, then the row leaves the table) ---- */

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
