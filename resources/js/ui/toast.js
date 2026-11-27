/*
 * Toast for the AJAX responses (a full page load has no flash message to show).
 * A soft card that glides in from the right, counts down while it waits (the countdown pauses
 * under the pointer), and slides away. The same message never stacks, and at most three are up.
 * The animation is in resources/css/app.css (.toast); people who ask for reduced motion get none.
 */
const VISIBLE_LIMIT = 3;
const LIFETIME_MS = { success: 5000, error: 8000 };
const LEAVE_MS = 300;

const ICONS = {
    success: '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
    error: '<path d="M7 7l10 10M17 7 7 17"/>',
};

const TONES = {
    success: { icon: 'bg-emerald-500', bar: 'bg-emerald-400' },
    error: { icon: 'bg-rose-500', bar: 'bg-rose-400' },
};

const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (c) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
}[c]));

export function showToast(message, type = 'success') {
    const stack = document.getElementById('toast-stack');

    if (!message || !stack) {
        return;
    }

    const tone = TONES[type] ?? TONES.success;
    const lifetime = LIFETIME_MS[type] ?? LIFETIME_MS.success;

    // The same message again: refresh the one that is already up instead of stacking a copy.
    const existing = [...stack.children].find((toast) => toast.dataset.message === message && !toast.classList.contains('is-leaving'));

    if (existing) {
        existing.restart?.();

        return;
    }

    while (stack.children.length >= VISIBLE_LIMIT) {
        stack.firstElementChild.remove();
    }

    const toast = document.createElement('div');

    toast.className = 'toast pointer-events-auto relative overflow-hidden rounded-2xl bg-white p-4 pr-10 shadow-xl shadow-indigo-200/40 ring-1 ring-slate-100 dark:bg-slate-800 dark:ring-slate-700';
    toast.dataset.message = message;
    toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
    toast.innerHTML = '<div class="flex items-start gap-3">'
        + '<span class="mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-full text-white ' + tone.icon + '">'
        + '<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">' + ICONS[type] + '</svg></span>'
        + '<p class="text-sm font-medium text-slate-700 dark:text-slate-100">' + escapeHtml(message) + '</p></div>'
        + '<button type="button" class="absolute right-2 top-2 rounded-full p-1 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 active:scale-90" aria-label="Close">'
        + '<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg></button>'
        + '<span class="absolute inset-x-0 bottom-0 h-1 origin-left ' + tone.bar + '"></span>';

    stack.append(toast);

    const bar = toast.lastElementChild;
    let timer = null;
    let remaining = lifetime;
    let startedAt = 0;

    const leave = () => {
        clearTimeout(timer);
        toast.classList.add('is-leaving');
        setTimeout(() => toast.remove(), LEAVE_MS);
    };

    const run = () => {
        startedAt = Date.now();
        bar.animate([{ transform: 'scaleX(1)' }, { transform: 'scaleX(0)' }], { duration: remaining, easing: 'linear', fill: 'forwards' });
        timer = setTimeout(leave, remaining);
    };

    const pause = () => {
        clearTimeout(timer);
        remaining -= Date.now() - startedAt;
        bar.getAnimations().forEach((animation) => animation.pause());
    };

    const resume = () => {
        startedAt = Date.now();
        bar.getAnimations().forEach((animation) => animation.play());
        timer = setTimeout(leave, Math.max(remaining, 600));
    };

    toast.restart = () => {
        clearTimeout(timer);
        remaining = lifetime;
        bar.getAnimations().forEach((animation) => animation.cancel());
        run();
    };

    toast.addEventListener('mouseenter', pause);
    toast.addEventListener('mouseleave', resume);
    toast.querySelector('button').addEventListener('click', leave);

    run();
}
