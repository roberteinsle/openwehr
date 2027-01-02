/**
 * Plain forms (no Livewire), e.g. Zusagen/Absagen on the start page: mark the form while the browser waits
 * for the next page, so the button shows it (app.css, "Waiting") and a second tap sends nothing.
 * Livewire sets data-loading for its own requests.
 */
const waiting = new Set();

/** The next page is on its way: a bar at the top, because the app on the home screen has no browser bar to show it */
export const leaving = () => {
    document.documentElement.dataset.leaving = '';
    // A download answers without leaving the page
    setTimeout(release, 8000);
};

const release = () => {
    delete document.documentElement.dataset.leaving;
    waiting.forEach((form) => form.removeAttribute('data-loading'));
    waiting.clear();
};

// On window, so handlers on the form have already had their say (wire:submit, confirmations, Alpine)
window.addEventListener('submit', (event) => {
    const form = event.target;

    if (event.defaultPrevented || form.target === '_blank' || form.method === 'dialog') {
        return;
    }

    form.dataset.loading = 'native';
    waiting.add(form);
    leaving();
});

window.addEventListener('click', (event) => {
    const link = event.target instanceof Element ? event.target.closest('a[href]') : null;

    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey
        || (link.target && link.target !== '_self') || link.hasAttribute('download') || link.origin !== location.origin
        || (link.hash && link.pathname === location.pathname && link.search === location.search)) {
        return;
    }

    leaving();
});

// Back to a page kept by the browser: nothing is on its way any more
window.addEventListener('pageshow', release);
