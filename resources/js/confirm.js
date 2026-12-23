import './confirm.css';

/**
 * The confirmation window of the app and the admin panel, instead of the browser's confirm().
 *
 * Views keep Livewire's attribute, with "\n" between the question and what gets lost, and name the action:
 *
 *   <button wire:click="delete" wire:confirm="Termin löschen?\nDie Rückmeldungen gehen verloren."
 *           data-confirm-button="Termin löschen" data-confirm-danger>
 *
 * A native <dialog> brings the focus trap, the role and the top layer (above slide-overs and maps).
 * Without this script Livewire falls back to confirm().
 */
export function askConfirm({ title, text = '', button = 'Fortfahren', cancel = 'Abbrechen', danger = false }) {
    return new Promise((resolve) => {
        const opener = document.activeElement;
        const dialog = document.createElement('dialog');
        dialog.className = 'ow-confirm';
        dialog.setAttribute('role', 'alertdialog');
        dialog.setAttribute('aria-labelledby', 'ow-confirm-title');
        dialog.innerHTML = `
            <div class="ow-confirm-head">
                <h2 id="ow-confirm-title"></h2>
                <button type="button" class="ow-confirm-close" aria-label="Schließen">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <p id="ow-confirm-text"></p>
            <div class="ow-confirm-buttons">
                <button type="button" class="ow-confirm-cancel"></button>
                <button type="button" class="ow-confirm-action"></button>
            </div>`;

        // Always as text: titles carry names that members typed
        dialog.querySelector('h2').textContent = title;
        const paragraph = dialog.querySelector('p');
        if (text) {
            paragraph.textContent = text;
            dialog.setAttribute('aria-describedby', 'ow-confirm-text');
        } else {
            paragraph.remove();
        }

        const cancelButton = dialog.querySelector('.ow-confirm-cancel');
        const actionButton = dialog.querySelector('.ow-confirm-action');
        cancelButton.textContent = cancel;
        actionButton.textContent = button;
        actionButton.classList.toggle('is-danger', danger);

        let confirmed = false;
        actionButton.addEventListener('click', () => {
            confirmed = true;
            dialog.close();
        });
        cancelButton.addEventListener('click', () => dialog.close());
        dialog.querySelector('.ow-confirm-close').addEventListener('click', () => dialog.close());
        // A tap beside it is a "no", nothing is lost by that
        dialog.addEventListener('click', (event) => event.target === dialog && isOutside(dialog, event) && dialog.close());
        // Escape belongs to this window only, not to what lies under it
        dialog.addEventListener('keydown', (event) => event.key === 'Escape' && event.stopPropagation());
        dialog.addEventListener('close', () => {
            dialog.remove();
            if (opener?.isConnected) {
                opener.focus({ preventScroll: true });
            }
            resolve(confirmed);
        });

        document.body.append(dialog);
        dialog.showModal();
        cancelButton.focus();
    });
}

function isOutside(dialog, event) {
    const box = dialog.getBoundingClientRect();

    return event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
}

document.addEventListener('livewire:init', () => {
    // Runs after Livewire's own wire:confirm and replaces its browser dialog
    window.Livewire.hook('directive.init', ({ el, directive }) => {
        if (directive.value !== 'confirm' || directive.modifiers.includes('prompt')) {
            return;
        }

        el.__livewire_confirm = async (action, instead) => {
            // Read on the click: Livewire may have changed the text since the element was set up
            const [title, ...rest] = (el.getAttribute(directive.rawName) ?? directive.expression).replaceAll('\\n', '\n').split('\n');

            const confirmed = await askConfirm({
                title,
                text: rest.join(' ').trim(),
                button: el.dataset.confirmButton,
                danger: el.hasAttribute('data-confirm-danger'),
            });

            confirmed ? action() : instead();
        };
    });
});
