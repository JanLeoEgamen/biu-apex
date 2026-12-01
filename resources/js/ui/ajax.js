/*
 * The small helpers every AJAX page module shares (resources/js/pages/*.js): sending a form,
 * reading the server's answer, and the few DOM chores around it. Same behaviour as Cucina's
 * page modules, written once here instead of copied into each page.
 */

// The page's modals are Alpine components (resources/views/components/modal.blade.php) that
// listen for these window events.
export const emit = (event, detail) => window.dispatchEvent(new CustomEvent(event, { detail }));

export const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
}[character]));

// What the server said went wrong, as a list of lines. A 422 carries `errors` (one list per
// field); every other refusal carries one `message` (the shape of Controller::errorResponse).
export const messages = (payload) => {
    if (payload && payload.errors) {
        const list = Object.values(payload.errors).flat().filter(Boolean);

        if (list.length) {
            return list;
        }
    }

    return payload && typeof payload.message === 'string' ? [payload.message] : [];
};

// Fill (or clear) the red box of a modal.
export const showErrors = (element, list) => {
    if (!element) {
        return;
    }

    const items = (list ?? []).filter((message) => typeof message === 'string' && message !== '');

    element.innerHTML = items.map((message) => '<div>' + escapeHtml(message) + '</div>').join('');
    element.classList.toggle('hidden', items.length === 0);
};

const HEADERS = { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' };

const FAILED = { message: 'The request could not be sent. Check your connection.' };

// Send a form. It always goes as POST: the forms carry `_method` for PUT / DELETE.
export const send = async (form) => {
    try {
        const response = await fetch(form.action, { method: 'POST', headers: HEADERS, body: new FormData(form) });
        const payload = await response.json().catch(() => ({}));

        return { ok: response.ok, payload };
    } catch (error) {
        console.warn('The request could not be sent.', error);

        return { ok: false, payload: FAILED };
    }
};

// Read one record (the edit modal's data).
export const load = async (url) => {
    try {
        const response = await fetch(url, { headers: HEADERS });

        // Signed out meanwhile: reloading lands on the sign-in page.
        if (response.status === 401) {
            location.reload();
        }
        const payload = await response.json().catch(() => ({}));

        return { ok: response.ok, payload };
    } catch (error) {
        console.warn('The request could not be sent.', error);

        return { ok: false, payload: FAILED };
    }
};

// Block a button and show its loading label for as long as a request runs.
export const busy = (button) => {
    const label = button.textContent;

    button.disabled = true;
    button.textContent = button.dataset.loadingLabel ?? label;

    return () => {
        button.disabled = false;
        button.textContent = label;
    };
};

// Swap a modal form's buttons for its inline "Save these changes?" bar (<x-confirm-bar>), and back.
export const confirmInline = (form, asking) => {
    const bar = form.querySelector('[data-confirm-bar]');
    const actions = form.querySelector('[data-form-actions]');

    bar.classList.toggle('hidden', !asking);
    actions.classList.toggle('hidden', asking);

    // The safe choice takes the focus, so a repeated Enter does not save.
    (asking ? bar.querySelector('[data-confirm-no]') : actions.querySelector('[type="submit"]')).focus();
};

// One click = one action: a button ignores further clicks for this long, so hammering Edit or
// Delete cannot fire a burst of requests or modal opens.
const CLICK_COOLDOWN_MS = 600;

export const coolingDown = (button) => {
    const now = Date.now();

    if (now < Number(button.dataset.readyAt ?? 0)) {
        return true;
    }

    button.dataset.readyAt = String(now + CLICK_COOLDOWN_MS);

    return false;
};
