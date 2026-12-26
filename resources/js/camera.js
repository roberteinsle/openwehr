// The camera scanner of the app and the admin panel: reads QR codes and barcodes from the full
// resolution of the camera picture. The browser's own BarcodeDetector is used where there is one,
// ZXing otherwise; ZXing is loaded only when the camera starts. The pages around it are
// camera-scanner.js (Alpine, app) and the Scan-Seite of the Kleiderkammer (panel).

const INTERVAL = 120; // ms between two attempts
const SAME_AGAIN = 3000; // ms a code just handled is ignored, it is often still in the picture
const MAX_SIDE = 1280; // longest side of the picture that is read, in pixels
const FORMATS = ['qr_code', 'code_128', 'code_39', 'ean_13', 'ean_8', 'upc_a', 'itf', 'data_matrix'];

/** QR labels contain the full /i/{code} URL, barcodes only the raw code; any other address stays as it is */
export function extractCode(text) {
    const match = text.match(/\/i\/([^/?#]+)/);
    try {
        return match ? decodeURIComponent(match[1]).trim() : text.trim();
    } catch {
        return text.trim();
    }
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
    // Without both kinds our labels can't be read, so ZXing does it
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

export class CameraScanner {
    #stream = null;
    #timer = null;
    #attempt = 0; // counts starts and stops, so an answer that comes too late is dropped
    #starting = false;
    #resume = false; // the camera was on when the app went to the background
    #seen = new Map(); // code => when it was last in the picture (continuous) or handled
    #listeners = new AbortController();

    /**
     * @param {object} options
     * @param {() => HTMLVideoElement} options.video
     * @param {(code: string) => any} options.onCode  awaited before the next code is read
     * @param {(state: string) => void} options.onState  idle | starting | running | found
     * @param {(message: string|null) => void} options.onError
     * @param {(available: boolean, on: boolean) => void} options.onTorch
     * @param {boolean} [options.continuous]  the camera stays on after a code
     * @param {() => boolean} [options.mayResume]  start again when the app comes back to the front
     */
    constructor(options) {
        this.options = { continuous: false, mayResume: () => true, ...options };
        const { signal } = this.#listeners;
        // The camera must not stay on in the background
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                this.#resume = this.#stream !== null;
                if (this.#resume) this.stop();
            } else if (this.#resume) {
                this.#resume = false;
                if (this.options.mayResume()) this.start();
            }
        }, { signal });
        window.addEventListener('pagehide', () => this.stop(), { signal });
    }

    async start() {
        if (this.#stream || this.#starting) return;
        const { onError, onState, video: element } = this.options;
        onError(null);
        if (!navigator.mediaDevices?.getUserMedia) {
            onError(describeError({ message: 'dieser Browser gibt keine Kamera frei' }));
            return;
        }
        const mine = ++this.#attempt;
        this.#starting = true;
        onState('starting');
        try {
            const [camera, read] = await Promise.all([
                navigator.mediaDevices.getUserMedia({
                    audio: false,
                    video: { facingMode: 'environment', width: { ideal: 1920 }, height: { ideal: 1080 } },
                }).then((camera) => {
                    // Stopped or left while the permission prompt was open
                    if (mine !== this.#attempt) camera.getTracks().forEach((t) => t.stop());
                    else this.#stream = camera;
                    return camera;
                }),
                loadReader(),
            ]);
            if (mine !== this.#attempt) return;
            const video = element();
            video.srcObject = camera;
            await video.play();
            if (mine !== this.#attempt) return;
            this.#starting = false;
            onState('running');
            this.options.onTorch(Boolean(camera.getVideoTracks()[0]?.getCapabilities?.().torch), false);
            this.#look(mine, video, read);
        } catch (error) {
            if (mine !== this.#attempt) return;
            this.stop();
            onError(describeError(error));
        }
    }

    stop(state = 'idle') {
        this.#attempt++;
        this.#starting = false;
        clearTimeout(this.#timer);
        this.#stream?.getTracks().forEach((track) => track.stop());
        this.#stream = null;
        const video = this.options.video();
        if (video) video.srcObject = null;
        this.options.onTorch(false, false);
        this.options.onState(state);
    }

    async torch(on) {
        try {
            await this.#stream?.getVideoTracks()[0]?.applyConstraints({ advanced: [{ torch: on }] });
            this.options.onTorch(true, on);
        } catch {
            this.options.onTorch(false, false);
        }
    }

    /** Lets go of the camera and of the listeners on the page */
    destroy() {
        this.stop();
        this.#listeners.abort();
    }

    #look(mine, video, read) {
        const canvas = document.createElement('canvas');
        const context = canvas.getContext('2d', { willReadFrequently: true });
        const { continuous, onCode } = this.options;
        // One code per start: after "Nächstes Teil" the piece just handled counts from now on
        if (!continuous) this.#seen.forEach((at, code) => this.#seen.set(code, Date.now()));
        const step = async () => {
            if (mine !== this.#attempt) return;
            const text = draw(video, canvas, context) ? await read(canvas, context).catch(() => null) : null;
            if (mine !== this.#attempt) return;
            const code = text ? extractCode(text) : '';
            if (code && this.#isNew(code)) {
                navigator.vibrate?.(80);
                if (!continuous) {
                    this.#seen = new Map([[code, Date.now()]]);
                    this.stop('found');
                    try {
                        await onCode(code);
                    } finally {
                        if (mine === this.#attempt - 1) this.options.onState('idle');
                    }
                    return;
                }
                // Not delivered (no connection): the code may be read again at once
                if ((await onCode(code)) === false) this.#seen.delete(code);
                else this.#seen.set(code, Date.now());
            }
            if (mine === this.#attempt) this.#timer = setTimeout(step, INTERVAL);
        };
        step();
    }

    #isNew(code) {
        const at = this.#seen.get(code);
        const fresh = at === undefined || Date.now() - at > SAME_AGAIN;
        // Left lying in the picture it counts once, however long that takes
        if (!fresh && this.options.continuous) this.#seen.set(code, Date.now());

        return fresh;
    }
}
