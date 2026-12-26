// Camera of the Scan-Seite: reads QR codes and barcodes from the full resolution of the camera
// picture and hands the code to the page (Livewire `open`). The browser's own BarcodeDetector is
// used where there is one, ZXing otherwise; ZXing is loaded only when the camera starts.

const INTERVAL = 120; // ms between two attempts
const SAME_AGAIN = 3000; // ms the piece just handled is ignored after "Nächstes Teil", it is often still in the picture
const MAX_SIDE = 1280; // longest side of the picture that is read, in pixels
const FORMATS = ['qr_code', 'code_128', 'code_39', 'ean_13', 'ean_8', 'upc_a', 'itf', 'data_matrix'];

let stream = null;
let timer = null;
let attempt = 0; // counts starts and stops, so an answer that comes too late is dropped
let last = null; // the code read before
let resume = false; // the camera was on when the app went to the background

const byId = (id) => document.getElementById(id);
const page = () => byId('kk-scan');
const isScanView = () => page()?.dataset.view === 'scan';

/** QR labels contain the full /i/{code} URL, barcodes only the raw code; any other address stays as it is */
export function extractCode(text) {
    const match = text.match(/\/i\/([^/?#]+)/);
    try {
        return match ? decodeURIComponent(match[1]).trim() : text.trim();
    } catch {
        return text.trim();
    }
}

function setState(state) {
    const camera = byId('kk-camera');
    if (camera) camera.dataset.state = state; // idle | starting | running | found
}

function say(id, message) {
    const el = byId(id);
    if (!el) return;
    el.textContent = message ?? '';
    el.hidden = !message;
}

function describeError(error) {
    const name = error?.name ?? '';
    if (!window.isSecureContext) {
        return 'Die Kamera funktioniert nur über HTTPS.';
    }
    if (name === 'NotAllowedError' || name === 'SecurityError') {
        return 'Der Kamerazugriff wurde verweigert. Bitte in den Browser-Einstellungen für diese Seite erlauben und erneut versuchen.';
    }
    if (name === 'NotFoundError' || name === 'OverconstrainedError') {
        return 'Es wurde keine Kamera gefunden.';
    }
    if (name === 'NotReadableError') {
        return 'Die Kamera wird gerade von einer anderen App verwendet.';
    }
    return `Die Kamera konnte nicht gestartet werden (${error?.message ?? error}).`;
}

async function nativeReader() {
    if (!('BarcodeDetector' in window)) return null;
    const supported = await window.BarcodeDetector.getSupportedFormats().catch(() => []);
    // Without both kinds the labels of the Kleiderkammer can't be read, so ZXing does it
    if (!supported.includes('qr_code') || !supported.includes('code_128')) return null;
    const detector = new window.BarcodeDetector({ formats: FORMATS.filter((f) => supported.includes(f)) });

    return async (canvas) => (await detector.detect(canvas))[0]?.rawValue ?? null;
}

async function zxingReader() {
    const zxing = await import('@zxing/library');
    const reader = new zxing.MultiFormatReader();
    reader.setHints(new Map([
        [zxing.DecodeHintType.POSSIBLE_FORMATS, FORMATS.map((f) => zxing.BarcodeFormat[f.toUpperCase()])],
        [zxing.DecodeHintType.TRY_HARDER, true],
    ]));

    return async (canvas, context) => {
        const { width, height } = canvas;
        const { data } = context.getImageData(0, 0, width, height);
        const gray = new Uint8ClampedArray(width * height);
        for (let i = 0, j = 0; j < gray.length; i += 4, j++) {
            gray[j] = (306 * data[i] + 601 * data[i + 1] + 117 * data[i + 2]) >> 10;
        }
        try {
            const source = new zxing.RGBLuminanceSource(gray, width, height);
            return reader.decodeWithState(new zxing.BinaryBitmap(new zxing.HybridBinarizer(source))).getText();
        } catch {
            return null; // nothing found in this picture
        }
    };
}

let readerPromise = null;
const loadReader = () => (readerPromise ??= nativeReader().catch(() => null).then((r) => r ?? zxingReader())
    .catch((error) => { readerPromise = null; throw error; }));

/** Draws what the frame on the page shows (object-fit: cover) in the resolution of the camera */
function draw(video, canvas, context) {
    const { videoWidth: vw, videoHeight: vh, clientWidth: cw, clientHeight: ch } = video;
    if (!vw || !cw) return false;
    const scale = Math.max(cw / vw, ch / vh);
    const w = Math.min(vw, cw / scale);
    const h = Math.min(vh, ch / scale);
    const shrink = Math.min(1, MAX_SIDE / Math.max(w, h));
    const width = Math.round(w * shrink);
    const height = Math.round(h * shrink);
    if (canvas.width !== width || canvas.height !== height) {
        canvas.width = width;
        canvas.height = height;
    }
    context.drawImage(video, (vw - w) / 2, (vh - h) / 2, w, h, 0, 0, width, height);
    return true;
}

async function start() {
    if (stream || byId('kk-camera')?.dataset.state === 'starting') return;
    say('kk-scan-error', null);
    if (!navigator.mediaDevices?.getUserMedia) {
        say('kk-scan-error', describeError({ message: 'dieser Browser gibt keine Kamera frei' }));
        return;
    }
    const mine = ++attempt;
    setState('starting');
    try {
        const [camera, read] = await Promise.all([
            navigator.mediaDevices.getUserMedia({
                audio: false,
                video: { facingMode: 'environment', width: { ideal: 1920 }, height: { ideal: 1080 } },
            }).then((camera) => {
                // Stopped or left while the permission prompt was open
                if (mine !== attempt) camera.getTracks().forEach((t) => t.stop());
                else stream = camera;
                return camera;
            }),
            loadReader(),
        ]);
        if (mine !== attempt) return;
        const video = byId('kk-video');
        video.srcObject = camera;
        await video.play();
        if (mine !== attempt) return;
        setState('running');
        prepareTorch(camera.getVideoTracks()[0]);
        look(mine, video, read);
    } catch (error) {
        if (mine !== attempt) return;
        stop();
        say('kk-scan-error', describeError(error));
    }
}

function look(mine, video, read) {
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d', { willReadFrequently: true });
    const since = Date.now();
    const step = async () => {
        if (mine !== attempt) return;
        const text = draw(video, canvas, context) ? await read(canvas, context).catch(() => null) : null;
        if (mine !== attempt) return;
        const code = text ? extractCode(text) : '';
        if (code && (code !== last || Date.now() - since > SAME_AGAIN)) {
            last = code;
            found(code);
        } else {
            timer = setTimeout(step, INTERVAL);
        }
    };
    step();
}

function stop(state = 'idle') {
    attempt++;
    clearTimeout(timer);
    stream?.getTracks().forEach((track) => track.stop());
    stream = null;
    const video = byId('kk-video');
    if (video) video.srcObject = null;
    const torch = byId('kk-torch');
    if (torch) torch.hidden = true;
    setState(state);
}

async function found(code) {
    navigator.vibrate?.(80);
    stop('found');
    say('kk-scan-status', `Code ${code.slice(0, 50)} erkannt, wird geöffnet …`);
    try {
        await window.Livewire.find(page().closest('[wire\\:id]').getAttribute('wire:id')).open(code);
    } finally {
        say('kk-scan-status', null);
        setState('idle');
    }
}

function prepareTorch(track) {
    const button = byId('kk-torch');
    if (!button) return;
    button.hidden = !track?.getCapabilities?.().torch;
    button.setAttribute('aria-pressed', 'false');
}

async function toggleTorch() {
    const button = byId('kk-torch');
    const on = button.getAttribute('aria-pressed') !== 'true';
    try {
        await stream?.getVideoTracks()[0]?.applyConstraints({ advanced: [{ torch: on }] });
        button.setAttribute('aria-pressed', String(on));
    } catch {
        button.hidden = true;
    }
}

// Delegated listeners: the page markup may be rendered after this module runs.
document.addEventListener('click', (event) => {
    if (event.target.closest('[data-kk-start]')) {
        start();
    } else if (event.target.closest('[data-kk-stop]')) {
        stop();
    } else if (event.target.closest('#kk-torch')) {
        toggleTorch();
    } else if (event.target.closest('[data-kk-next]')) {
        // The camera starts within the tap, the page forgets the piece at the same time (wire:click)
        page().dataset.view = 'scan';
        start();
    }
});

// The camera must not stay on in the background
document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
        resume = stream !== null;
        if (resume) stop();
    } else if (resume && isScanView()) {
        resume = false;
        start();
    }
});
window.addEventListener('pagehide', () => stop());

// Already allowed: straight to the picture. Otherwise the browser's question waits for a tap.
async function autostart() {
    if (!isScanView()) return;
    const permission = await navigator.permissions?.query({ name: 'camera' }).catch(() => null);
    if (permission?.state === 'granted' && isScanView()) start();
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', autostart);
} else {
    autostart();
}
