import { show } from './flash';
import { leaving } from './waiting';

/**
 * A request of a Livewire page that failed. Livewire itself says nothing without a network, asks in English when
 * the page has expired and lays the proxy's error page over the app during an update. Here it is a message at the
 * top of the screen; what somebody typed stays in the form. A 500 keeps its own error page.
 *
 * Polls stay silent. A component with data-own-connection (the Atemschutz board) has its own warning.
 */
const UPLOAD_STEPS = ['_startUpload', '_finishUpload', '_uploadErrored'];
/** Maintenance, the proxy without an app behind it, and the same from Cloudflare */
const AWAY = [502, 503, 504, 520, 521, 522, 523, 524];

let gone = false;
let dismiss = null;

// Leaving the page breaks off its requests, that is no failure. A download fires beforeunload and stays.
['beforeunload', 'pagehide'].forEach((name) => window.addEventListener(name, () => {
    gone = true;
    setTimeout(() => (gone = false), 3000);
}));

// Livewire locks the buttons of a form it sends, but a button with wire:loading.attr="disabled" stays locked after a
// failure: it takes the lock for the state before. So remember which ones were free.
const freeButtons = new Map();
window.addEventListener('submit', ({ target }) => {
    freeButtons.set(target, [...target.querySelectorAll('button')].filter((button) => !button.disabled));
}, true);
const unlockForms = (messages) => freeButtons.forEach((buttons, form) => {
    const sent = messages.some((message) => message.component.el?.contains(form));
    if (sent) {
        buttons.forEach((button) => (button.disabled = false));
    }
    if (sent || !form.isConnected) {
        freeButtons.delete(form);
    }
});

const reload = { label: 'Neu laden', run: () => window.location.reload() };

document.addEventListener('livewire:init', () => window.Livewire.interceptRequest(({ request, onSend, onSuccess, onError, onFailure, onRedirect }) => {
    const messages = [...request.messages].filter((message) => !message.component.el?.hasAttribute('data-own-connection'));
    const actions = messages.flatMap((message) => [...message.actions]).filter((action) => action.metadata.type !== 'poll');
    if (!actions.length) {
        return;
    }

    const uploads = messages.flatMap((message) => [...message.actions]
        .filter((action) => UPLOAD_STEPS.includes(action.name))
        .map((action) => ({ component: message.component, property: action.params[0] })));
    let offline = false;

    // Livewire would wait for the file for ever: the form stays locked and the next file never starts.
    // wire:loading doesn't listen to the cancelling, only to an error.
    const giveUpUploads = () => uploads.forEach(({ component, property }) => {
        component.$wire.$cancelUpload(property);
        window.dispatchEvent(new CustomEvent('livewire-upload-error', { detail: { id: component.id, property } }));
    });

    const fail = (text, action = null) => {
        giveUpUploads();
        dismiss = show(text, true, { action, atTop: true });
    };

    onSend(() => (offline = !navigator.onLine));
    onSuccess(() => dismiss?.());
    onRedirect(leaving);

    onFailure(() => setTimeout(() => {
        if (gone) {
            return;
        }
        unlockForms(messages);
        if (uploads.length) {
            fail('Keine Verbindung: Die Datei ist nicht angekommen. Bitte wähle sie noch einmal aus.');
        } else if (actions.every((action) => action.name.startsWith('$'))) {
            fail('Keine Verbindung: Die Seite konnte nicht aktualisiert werden. Bitte versuche es noch einmal.');
        } else if (offline) {
            fail('Kein Netz: Das ist nicht angekommen. Deine Eingaben stehen noch da. Versuche es noch einmal, sobald du Empfang hast.');
        } else {
            fail('Keine Antwort vom Server: Vielleicht ist es trotzdem angekommen. Bitte prüfe das, bevor du es noch einmal versuchst.');
        }
    }, 200));

    onError(({ response, body, preventDefault }) => {
        // After Livewire has put its own state back
        setTimeout(() => unlockForms(messages), 50);
        if (response.status === 419) {
            preventDefault();
            fail('Diese Seite war zu lange offen. Bitte lade sie neu. Was noch nicht gespeichert ist, geht dabei verloren.', reload);
        } else if (response.status === 429) {
            preventDefault();
            fail('Das waren zu viele Anfragen hintereinander. Bitte warte kurz und versuche es dann noch einmal.');
        } else if (AWAY.includes(response.status) || (response.ok && body.trim() === '')) {
            preventDefault();
            fail('openwehr ist gerade nicht erreichbar, vielleicht läuft ein Update. Bitte versuche es gleich noch einmal.');
        } else {
            giveUpUploads();
        }
    });
}));
