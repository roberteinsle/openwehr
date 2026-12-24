// Atemschutzüberwachung board: the Trupp clocks run every second in the browser (Livewire only
// polls every few seconds), and a new warning beeps and vibrates so the Überwacher notices it.
//
// The warnings come from the server, so without a connection there are none. That must never go
// unnoticed: the board counts as connected only while answers arrive, whatever the device says about
// its network. If they stop, a banner covers the top of the screen, and every input the server did
// not confirm stays listed until it is repeated or dismissed.

/** The board polls every 5 seconds: two missed answers and a little more */
const SILENCE_MS = 12000;
/** A request without an answer blocks all further polls, so it is given up. Inputs get more time. */
const POLL_TIMEOUT_MS = 10000;
const INPUT_TIMEOUT_MS = 20000;
/** The server refuses this page: logged out, no longer allowed or expired. Waiting doesn't help. */
const REFUSED = [401, 403, 404, 419];

const RECORD_LABELS = { check: 'Druck eintragen', target: 'Ziel erreicht', end: 'Abgelegt' };
const INPUT_LABELS = {
    startTeam: 'Anschluss – Uhr starten',
    removeTeam: 'Trupp entfernen',
    withdraw: 'Rückzug',
    acknowledge: 'Warnung quittieren',
    register: 'Trupp registrieren',
    endOperation: 'Überwachung beenden',
};
const TEAM_ACTIONS = ['record', 'startTeam', 'removeTeam', 'withdraw'];

document.addEventListener('alpine:init', () => {
    window.Alpine.data('asClock', (startMs, endMs) => ({
        now: Date.now(),
        timer: null,
        init() {
            if (!endMs) {
                this.timer = setInterval(() => (this.now = Date.now()), 1000);
            }
        },
        destroy() {
            clearInterval(this.timer);
        },
        get text() {
            const seconds = Math.max(0, Math.floor(((endMs || this.now) - startMs) / 1000));
            const pad = (n) => String(n).padStart(2, '0');
            return `${pad(Math.floor(seconds / 60))}:${pad(seconds % 60)}`;
        },
    }));

    window.Alpine.data('asAlarm', (count, running) => ({
        count,
        running,
        muted: false,
        lost: false,
        refused: false,
        offline: false,
        lastAnswer: Date.now(),
        quietSince: Date.now(),
        lastTick: Date.now(),
        slow: false,
        flashOld: false,
        unsaved: [],
        cleanups: [],
        init() {
            this.$watch('count', (value, old) => value > old && this.signal());
            this.$watch('lost', (value) => value && this.signal());

            const timer = setInterval(() => this.tick(), 1000);
            const listen = (target, event, handler) => {
                target.addEventListener(event, handler);
                this.cleanups.push(() => target.removeEventListener(event, handler));
            };
            listen(window, 'offline', () => {
                this.offline = true;
                this.lose();
            });
            // Only an answer ends the loss, not the network coming back
            listen(window, 'online', () => (this.offline = false));
            // In the background the browser holds back the polls: give them time again
            listen(document, 'visibilitychange', () => !document.hidden && (this.quietSince = Date.now()));
            this.cleanups.push(() => clearInterval(timer), this.$wire.$interceptRequest((hooks) => this.watch(hooks)));
        },
        destroy() {
            this.cleanups.forEach((cleanup) => cleanup());
        },
        tick() {
            const now = Date.now();
            // The device slept
            if (now - this.lastTick > 5000) {
                this.quietSince = now;
            }
            this.lastTick = now;
            if (!document.hidden && now - Math.max(this.lastAnswer, this.quietSince) > SILENCE_MS) {
                this.lose();
            }
        },
        watch({ request, onSuccess, onError, onFailure, onFinish }) {
            const inputs = [...request.messages]
                .filter((message) => message.component.id === this.$wire.$id)
                .flatMap((message) => [...message.actions])
                .filter((action) => action.metadata.type !== 'poll' && !action.name.startsWith('$'))
                .map((action) => this.describe(action));
            const sentOffline = !navigator.onLine;
            if (inputs.length) {
                this.flashOld = true;
            }

            const slow = inputs.length ? setTimeout(() => (this.slow = true), 500) : null;
            const timeout = setTimeout(() => {
                if (request.isCancelled()) {
                    return;
                }
                this.refused = false;
                this.fail(inputs, false);
                done();
                request.cancel();
            }, inputs.length ? INPUT_TIMEOUT_MS : POLL_TIMEOUT_MS);
            const done = () => {
                clearTimeout(timeout);
                clearTimeout(slow);
                if (inputs.length) {
                    this.slow = false;
                }
            };

            onSuccess(() => {
                this.lastAnswer = Date.now();
                this.refused = false;
                if (!this.offline) {
                    this.lost = false;
                }
                if (inputs.length) {
                    this.flashOld = false;
                    this.unsaved = this.unsaved.filter((entry) => !inputs.some((input) => input.key === entry.key));
                }
            });
            onError(({ response, preventDefault }) => {
                // Livewire would lay the error page over the board
                preventDefault();
                this.refused = REFUSED.includes(response.status);
                this.fail(inputs, response.status >= 400 && response.status < 500);
            });
            onFailure(() => {
                this.refused = false;
                this.fail(inputs, sentOffline);
            });
            onFinish(done);
        },
        /** @param certain  the server surely didn't get or accept it; otherwise only its answer may be missing */
        fail(inputs, certain) {
            this.lose();
            const at = this.time(Date.now());
            inputs.forEach((input) => {
                this.unsaved = [...this.unsaved.filter((entry) => entry.key !== input.key), { ...input, certain, at }];
            });
        },
        lose() {
            if (this.running) {
                this.lost = true;
            }
        },
        describe({ name, params }) {
            const label = name === 'record' ? RECORD_LABELS[params[1]] : INPUT_LABELS[name];
            const team = TEAM_ACTIONS.includes(name) ? this.$root.querySelector(`[data-team="${Number(params[0])}"]`)?.dataset.teamName : null;

            return {
                key: label ? JSON.stringify([name, ...params]) : 'draft',
                label: (label ?? 'Eingabe zum neuen Trupp') + (team ? ` (${team})` : ''),
            };
        },
        dismiss(key) {
            this.unsaved = this.unsaved.filter((entry) => entry.key !== key);
        },
        time(ms) {
            return new Date(ms).toLocaleTimeString('de-DE', { timeZone: 'Europe/Berlin' });
        },
        signal() {
            if (!this.muted) {
                this.beep();
                navigator.vibrate?.([300, 150, 300]);
            }
        },
        beep() {
            try {
                const ctx = new (window.AudioContext || window.webkitAudioContext)();
                [0, 0.35].forEach((at) => {
                    const osc = ctx.createOscillator();
                    osc.frequency.value = 880;
                    osc.connect(ctx.destination);
                    osc.start(ctx.currentTime + at);
                    osc.stop(ctx.currentTime + at + 0.2);
                });
            } catch (e) {
                // No audio (e.g. not allowed before the first tap): the red banner stays
            }
        },
    }));
});
