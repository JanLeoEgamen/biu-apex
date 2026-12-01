/*
 * AJAX page switching: a link marked `data-nav` fetches the next page and swaps only the elements
 * marked `data-nav-swap`, so the browser never reloads. Anything unexpected (signed out, an error
 * page, no network) falls back to a normal page load.
 *
 * Page modules hear `page-leave` (clean up) and `page-load` (wire the new page).
 */
let pending;

async function visit(url, push = true) {
    pending?.abort();
    pending = new AbortController();

    try {
        // No X-Requested-With on purpose: /users and /roles answer AJAX requests with table JSON.
        const response = await fetch(url, { headers: { Accept: 'text/html' }, signal: pending.signal });
        const next = new DOMParser().parseFromString(await response.text(), 'text/html');

        if (!response.ok || !next.getElementById('page')) {
            throw new Error('Not an app page');
        }

        document.dispatchEvent(new CustomEvent('page-leave'));

        if (push) {
            history.pushState({}, '', response.url);
        }

        document.title = next.title;
        // A modal left open (browser Back) would otherwise keep the page from scrolling.
        document.body.classList.remove('overflow-y-hidden');
        document.querySelectorAll('[data-nav-swap]').forEach((element) => element.replaceWith(next.getElementById(element.id)));

        // A parsed script never runs; a new element does (once per URL, then `page-load` takes over).
        document.querySelectorAll('#page script[src]').forEach((parsed) => {
            const script = document.createElement('script');

            script.type = 'module';
            script.src = parsed.src;
            parsed.replaceWith(script);
        });

        document.dispatchEvent(new CustomEvent('page-load'));

        if (push) {
            window.scrollTo(0, 0);
        }

        document.getElementById('page').focus({ preventScroll: true });
    } catch (error) {
        if (error.name !== 'AbortError') {
            push ? location.assign(url) : location.reload();
        }
    }
}

document.addEventListener('click', (event) => {
    const link = event.target.closest('a[data-nav]');

    // Ctrl/middle click and the like keep their browser meaning (new tab, new window).
    if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
        return;
    }

    event.preventDefault();
    visit(link.href);
});

// Back and Forward.
window.addEventListener('popstate', () => {
    if (document.getElementById('page')) {
        visit(location.href, false);
    }
});
