/**
 * Plain forms (no Livewire), e.g. Zusagen/Absagen on the start page: mark the form while the browser waits
 * for the next page, so the button shows it (app.css, "Waiting") and a second tap sends nothing.
 * Livewire sets data-loading for its own requests.
 */
const waiting = new Set();

const release = () => {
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
    // A download answers without leaving the page
    setTimeout(release, 8000);
});

// Back to a page kept by the browser: nothing is on its way any more
window.addEventListener('pageshow', release);
