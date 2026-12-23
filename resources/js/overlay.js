import { askConfirm } from './confirm';

/**
 * A window over the page (slide-over, sheet) as a native <dialog>:
 *
 *   <dialog wire:ignore.self x-data="overlay(() => $wire.close())" …>
 *
 * Escape, the X and a tap beside it call requestClose(). With unsaved input it asks first, so nobody
 * loses a filled form by a slip of the thumb. wire:ignore.self keeps Livewire from removing the
 * dialog's open attribute on an update.
 *
 * @param {Function} close what closes the window on the server
 * @param {{keepsDrafts?: boolean}} options keepsDrafts: only text left in a textarea counts as unsaved
 *   (a window that shows something and has a comment field)
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('overlay', (close, { keepsDrafts = false } = {}) => ({
        opener: null,
        changed: false,
        asking: false,

        init() {
            this.opener = document.activeElement;
            this.$el.showModal();

            this.$el.addEventListener('input', (event) => {
                // Looking for a person changes nothing yet
                if (event.target.type !== 'search') {
                    this.changed = true;
                }
            });
            // Escape by hand: browsers close a dialog on the second Escape without asking the page
            this.$el.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    this.requestClose();
                }
            });
            // The back gesture on Android
            this.$el.addEventListener('cancel', (event) => {
                if (event.target === this.$el) {
                    event.preventDefault();
                    this.requestClose();
                }
            });
        },

        destroy() {
            if (this.opener?.isConnected) {
                this.opener.focus({ preventScroll: true });
            }
        },

        hasUnsaved() {
            return keepsDrafts
                ? [...this.$root.querySelectorAll('textarea')].some((field) => field.value.trim() !== '')
                : this.changed;
        },

        async requestClose() {
            if (this.asking) {
                return;
            }

            if (this.hasUnsaved()) {
                this.asking = true;
                const discard = await askConfirm({
                    title: 'Eingaben verwerfen?',
                    text: 'Was du eingetragen hast, ist noch nicht gespeichert und geht verloren.',
                    button: 'Eingaben verwerfen',
                    cancel: 'Weiter bearbeiten',
                    danger: true,
                });
                this.asking = false;

                if (!discard) {
                    return;
                }
            }

            close();
        },
    }));
});
