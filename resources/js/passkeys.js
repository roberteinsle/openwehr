// Passkeys (WebAuthn) next to the magic link: "Mit Passkey anmelden" on /anmelden (Livewire Auth\LoginForm)
// and adding one in the Personalakte (Livewire Profile\Passkeys). The server side is App\Services\PasskeyService;
// @simplewebauthn/browser turns its JSON options into the browser call and the answer back into JSON.
import {
    browserSupportsWebAuthn,
    browserSupportsWebAuthnAutofill,
    startAuthentication,
    startRegistration,
    WebAuthnAbortService,
} from '@simplewebauthn/browser';

// German messages for what the browser reports; a cancelled dialog is no error worth showing
const message = (error, adding) => {
    switch (error?.name) {
        case 'NotAllowedError':
        case 'AbortError':
            return '';
        case 'InvalidStateError':
            return adding ? 'Auf diesem Gerät ist schon ein Passkey für dich eingerichtet.' : 'Der Passkey ließ sich nicht verwenden.';
        case 'SecurityError':
            return 'Passkeys gehen nur unter der Hauptadresse dieser openwehr-Instanz.';
        default:
            return adding ? 'Der Passkey ließ sich nicht einrichten.' : 'Die Anmeldung mit dem Passkey hat nicht geklappt.';
    }
};

document.addEventListener('alpine:init', () => {
    window.Alpine.data('passkeyLogin', () => ({
        supported: browserSupportsWebAuthn(),
        busy: false,
        error: '',

        // Where the browser can, it offers the passkey right in the address field (autofill, "conditional UI")
        async init() {
            if (!this.supported || !(await browserSupportsWebAuthnAutofill())) return;
            try {
                const options = await this.$wire.passkeyOptions();
                if (!options) return;
                const credential = await startAuthentication({ optionsJSON: options, useBrowserAutofill: true });
                this.busy = true;
                await this.$wire.passkeyLogin(credential);
            } catch {
                // Autofill is cancelled when the button is used or the page changes
            } finally {
                this.busy = false;
            }
        },

        async signIn() {
            this.error = '';
            this.busy = true;
            WebAuthnAbortService.cancelCeremony();
            try {
                const options = await this.$wire.passkeyOptions();
                if (!options) return;
                const credential = await startAuthentication({ optionsJSON: options });
                await this.$wire.passkeyLogin(credential);
            } catch (error) {
                this.error = message(error, false);
            } finally {
                this.busy = false;
            }
        },
    }));

    window.Alpine.data('passkeyRegister', () => ({
        supported: browserSupportsWebAuthn(),
        busy: false,
        error: '',

        async add() {
            this.error = '';
            this.busy = true;
            try {
                const options = await this.$wire.options();
                if (!options) return;
                const credential = await startRegistration({ optionsJSON: options });
                await this.$wire.store(credential);
            } catch (error) {
                this.error = message(error, true);
            } finally {
                this.busy = false;
            }
        },
    }));
});
