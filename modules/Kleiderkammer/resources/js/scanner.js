// The Scan-Seite of the Kleiderkammer: connects the camera (resources/js/camera.js) with the page
// and hands a code to it (Livewire `open`).
import { CameraScanner } from '../../../../resources/js/camera';

const byId = (id) => document.getElementById(id);
const page = () => byId('kk-scan');
const isScanView = () => page()?.dataset.view === 'scan';

function say(id, message) {
    const el = byId(id);
    if (!el) return;
    el.textContent = message ?? '';
    el.hidden = !message;
}

const camera = new CameraScanner({
    video: () => byId('kk-video'),
    mayResume: isScanView,
    onState(state) {
        const el = byId('kk-camera');
        if (el) el.dataset.state = state;
    },
    onError: (message) => say('kk-scan-error', message),
    onTorch(available, on) {
        const button = byId('kk-torch');
        if (!button) return;
        button.hidden = !available;
        button.setAttribute('aria-pressed', String(on));
    },
    async onCode(code) {
        say('kk-scan-status', `Code ${code.slice(0, 50)} erkannt, wird geöffnet …`);
        try {
            await window.Livewire.find(page().closest('[wire\\:id]').getAttribute('wire:id')).open(code);
        } finally {
            say('kk-scan-status', null);
        }
    },
});

// Delegated listeners: the page markup may be rendered after this module runs.
document.addEventListener('click', (event) => {
    if (event.target.closest('[data-kk-start]')) {
        camera.start();
    } else if (event.target.closest('[data-kk-stop]')) {
        camera.stop();
    } else if (event.target.closest('#kk-torch')) {
        camera.torch(byId('kk-torch').getAttribute('aria-pressed') !== 'true');
    } else if (event.target.closest('[data-kk-next]')) {
        // The camera starts within the tap, the page forgets the piece at the same time (wire:click)
        page().dataset.view = 'scan';
        camera.start();
    }
});

// Already allowed: straight to the picture. Otherwise the browser's question waits for a tap.
async function autostart() {
    if (!isScanView()) return;
    const permission = await navigator.permissions?.query({ name: 'camera' }).catch(() => null);
    if (permission?.state === 'granted' && isScanView()) camera.start();
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', autostart);
} else {
    autostart();
}
