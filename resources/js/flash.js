/**
 * Message of an action (App\Support\FlashMessages, <x-flash>): it stands on the page, mostly at the top. When that
 * place is out of sight, e.g. after saving further down, the same text also shows at the bottom of the screen.
 * Failures stay until closed.
 */
let box = null;
let timer = null;

const close = () => {
    clearTimeout(timer);
    box?.replaceChildren();
};

const inSight = (element) => {
    const { top, bottom, height } = element.getBoundingClientRect();

    return height > 0 && top >= 0 && bottom <= window.innerHeight;
};

const show = (text, failed) => {
    close();
    if (!box) {
        box = document.createElement('div');
        box.className = 'pointer-events-none fixed inset-x-0 z-40 flex justify-center px-4';
        // Above the bottom navigation and the fixed action bars
        box.style.bottom = 'calc(5.5rem + env(safe-area-inset-bottom))';
        box.setAttribute('role', 'status');
        document.body.append(box);
    }

    const note = document.createElement('div');
    note.className = `pointer-events-auto flex max-w-lg items-center gap-1 rounded-xl py-1 pl-4 pr-1 text-sm font-medium text-white shadow-lg ${failed ? 'bg-red-800' : 'bg-gray-900'}`;
    const message = document.createElement('p');
    message.className = 'py-2';
    message.textContent = text;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-xl';
    button.setAttribute('aria-label', 'Meldung schließen');
    button.textContent = '×';
    button.addEventListener('click', close);
    note.append(message, button);
    box.append(note);

    if (!failed) {
        timer = setTimeout(close, Math.min(12000, 4000 + text.length * 60));
    }
};

window.addEventListener('flash-set', ({ target, detail }) => {
    // Livewire puts the message into the page first
    setTimeout(() => {
        const places = target instanceof Element ? [...target.querySelectorAll('[data-flash]')] : [];
        if (places.some(inSight)) {
            close();
        } else {
            show(detail.text, detail.failed);
        }
    }, 100);
});
