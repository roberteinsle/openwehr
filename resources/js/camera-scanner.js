import { CameraScanner } from './camera';

const PATIENCE = 10000; // ms until a code counts as not delivered

/**
 * Camera button and picture of partials/camera-scanner.blade.php. `send` hands the code to the page
 * (Livewire) and may answer 'found', 'again' or 'unknown', which colours the frame for a moment.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('cameraScanner', ({ send, continuous = false }) => {
        let scanner = null; // outside of Alpine's reactive data, which can't wrap private fields

        return {
            state: 'idle',
            error: '',
            result: '',
            torch: false,
            torchOn: false,

            init() {
                scanner = new CameraScanner({
                    continuous,
                    video: () => this.$refs.video,
                    onState: (state) => { this.state = state; },
                    onError: (message) => { this.error = message ?? ''; },
                    onTorch: (available, on) => { this.torch = available; this.torchOn = on; },
                    onCode: (code) => this.deliver(code),
                });
            },

            destroy() {
                scanner.destroy();
            },

            start() {
                scanner.start();
                // Picture and the answers below it stay in view, also above the tab bar of a phone
                this.$nextTick(() => this.$root.scrollIntoView({ block: 'start' }));
            },

            stop() {
                scanner.stop();
            },

            toggleTorch() {
                scanner.torch(!this.torchOn);
            },

            async deliver(code) {
                let timer;
                try {
                    const late = new Promise((_, reject) => { timer = setTimeout(() => reject(new Error('late')), PATIENCE); });
                    this.result = (await Promise.race([send(code), late])) ?? '';
                    this.error = '';
                    setTimeout(() => { this.result = ''; }, 700);
                } catch {
                    this.error = 'Der Code kam nicht an. Bitte die Verbindung prüfen und noch einmal scannen.';
                    return false;
                } finally {
                    clearTimeout(timer);
                }
            },
        };
    });
});
