<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\PasskeyAddedNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Exceptions\InvalidPasskeyException;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Support\WebAuthn;
use Throwable;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialRequestOptions;

/**
 * Passkeys (WebAuthn) as a second way to sign in next to the magic link, which stays for the first login,
 * for devices without a passkey and for the Eltern-Login. Only Kameraden with a login have passkeys.
 *
 * The challenge lives in the session between the two steps (options → browser → verify) and is used once:
 * a replayed or forged answer finds no challenge or fails the signature check of web-auth/webauthn-lib.
 * The relying party is the host of APP_URL (config/passkeys.php).
 */
class PasskeyService
{
    public const LOGIN_OPTIONS = 'passkey.verification_options';

    public const REGISTER_OPTIONS = 'passkey.registration_options';

    public const NAME_MAX = 60;

    private const FAILED = 'Die Anmeldung mit dem Passkey hat nicht geklappt. Bitte versuche es noch einmal oder fordere einen Login-Link an.';

    /** Login, step 1: a challenge for any passkey of this site (discoverable credentials, no address needed) */
    public function loginOptions(Request $request): array
    {
        $this->throttle('passkey-options:'.$request->ip(), (int) config('passkeys.options_per_minute', 30), 60);

        $options = app(GenerateVerificationOptions::class)();
        session()->put(self::LOGIN_OPTIONS, WebAuthn::toJson($options));

        return WebAuthn::toBrowserArray($options);
    }

    /**
     * Login, step 2: checks the signed answer against the challenge of step 1 and signs the Kamerad in
     * (remembered, like the magic link). The caller regenerates the session.
     *
     * @param  array<string, mixed>  $credential  the browser's PublicKeyCredential as JSON
     */
    public function login(array $credential, Request $request): User
    {
        $key = 'passkey-login:'.$request->ip();
        $this->throttle($key, (int) config('passkeys.login_per_minute', 10), 60, log: true);

        $serialized = session()->pull(self::LOGIN_OPTIONS);
        if (! is_string($serialized) || $serialized === '') {
            $this->failed('Passkey ohne gültige Anfrage');
        }

        try {
            $publicKey = $this->credential($credential, AuthenticatorAssertionResponse::class);
            $passkey = app(VerifyPasskey::class)($publicKey, WebAuthn::fromJson($serialized, PublicKeyCredentialRequestOptions::class));
        } catch (InvalidPasskeyException|ValidationException) {
            $this->failed('Passkey unbekannt oder ungültig');
        } catch (Throwable $e) {
            report($e);
            $this->failed('Passkey ungültig');
        }

        $user = $passkey->user;
        if (! $user instanceof User || ! $user->is_active || ! $user->hasLogin()) {
            app(ActivityRecorder::class)->record('login_failed', User::class, $passkey->user_id, ($user instanceof User ? $user->name : 'Kamerad').' – Passkey, Konto deaktiviert oder ohne Login', userId: $passkey->user_id);
            throw ValidationException::withMessages(['passkey' => ['Dein Konto wurde deaktiviert. Bitte wende dich an den Administrator.']]);
        }

        $user->update(['last_login_at' => now()]);
        app(ActivityRecorder::class)->record('login', User::class, $user->id, $user->name.' (Passkey)', userId: $user->id);

        Auth::guard('web')->login($user, remember: true);

        return $user;
    }

    /** Adding, step 1: the challenge for a new passkey of this Kamerad (the browser refuses one it already has) */
    public function registrationOptions(User $user, Request $request): array
    {
        $this->assertMayManage($user);
        if ($user->passkeys()->count() >= (int) config('passkeys.max_per_user', 20)) {
            throw ValidationException::withMessages(['passkey' => ['Du hast schon die größtmögliche Zahl an Passkeys. Entferne zuerst einen alten.']]);
        }

        $options = app(GenerateRegistrationOptions::class)($user);
        session()->put(self::REGISTER_OPTIONS, WebAuthn::toJson($options));

        return WebAuthn::toBrowserArray($options);
    }

    /**
     * Adding, step 2: stores the public key. The Kamerad gets a mail, so a passkey added on a device
     * someone else had in hand doesn't go unnoticed.
     *
     * @param  array<string, mixed>  $credential
     */
    public function register(User $user, string $name, array $credential, Request $request): Passkey
    {
        $this->assertMayManage($user);
        $this->throttle('passkey-register:'.$user->id, (int) config('passkeys.register_per_hour', 10), 3600);

        $serialized = session()->pull(self::REGISTER_OPTIONS);
        if (! is_string($serialized) || $serialized === '') {
            throw ValidationException::withMessages(['passkey' => ['Die Anfrage ist abgelaufen. Bitte versuche es noch einmal.']]);
        }

        try {
            $passkey = app(StorePasskey::class)(
                $user,
                $this->name($name),
                $this->credential($credential, AuthenticatorAttestationResponse::class),
                WebAuthn::fromJson($serialized, PublicKeyCredentialCreationOptions::class),
            );
        } catch (InvalidPasskeyException) {
            throw ValidationException::withMessages(['passkey' => ['Der Passkey ließ sich nicht speichern. Bitte versuche es noch einmal.']]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['passkey' => ['Der Passkey ließ sich nicht speichern. Bitte versuche es noch einmal.']]);
        }

        app(ActivityRecorder::class)->record('passkey_added', User::class, $user->id, $user->name.' – '.$passkey->name, userId: $user->id);

        try {
            $user->notify(new PasskeyAddedNotification($passkey->name));
        } catch (Throwable $e) {
            report($e);
        }

        return $passkey;
    }

    /** The Kamerad removes one of the own passkeys (it stays in the password manager, but no longer works here) */
    public function remove(User $user, int $passkeyId): void
    {
        $this->assertMayManage($user);
        $passkey = $user->passkeys()->whereKey($passkeyId)->firstOrFail();
        $passkey->delete();

        app(ActivityRecorder::class)->record('passkey_removed', User::class, $user->id, $user->name.' – '.$passkey->name, userId: $user->id);
    }

    /** Admin: removes every passkey of a Kamerad (lost phone, left the Wehr); signing in by link or code still works */
    public function removeAll(User $user, User $by): int
    {
        abort_unless($by->is_admin, 403);
        $removed = $user->passkeys()->delete();

        if ($removed > 0) {
            app(ActivityRecorder::class)->record('passkey_removed', User::class, $user->id, $user->name.' – alle ('.$removed.')', userId: $by->id);
        }

        return $removed;
    }

    /** Only the Kamerad, never an admin who views the app as this Kamerad */
    private function assertMayManage(User $user): void
    {
        abort_if(app(Impersonation::class)->active(), 403);
        abort_unless($user->hasLogin() && $user->is_active, 403);
    }

    /** Free text from the form; empty becomes "Passkey" */
    private function name(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');

        return $name === '' ? 'Passkey' : mb_substr($name, 0, self::NAME_MAX);
    }

    /**
     * @param  array<string, mixed>  $credential
     * @param  class-string  $response  the response type this step expects
     */
    private function credential(array $credential, string $response): PublicKeyCredential
    {
        if (! is_string($credential['id'] ?? null) || ! is_string($credential['rawId'] ?? null)
            || ($credential['type'] ?? null) !== 'public-key' || ! is_array($credential['response'] ?? null)) {
            throw ValidationException::withMessages(['passkey' => ['Ungültige Antwort des Browsers.']]);
        }

        try {
            $publicKey = WebAuthn::fromJson(json_encode($credential, JSON_THROW_ON_ERROR), PublicKeyCredential::class);
        } catch (Throwable) {
            throw ValidationException::withMessages(['passkey' => ['Ungültige Antwort des Browsers.']]);
        }

        if (! $publicKey->response instanceof $response) {
            throw ValidationException::withMessages(['passkey' => ['Ungültige Antwort des Browsers.']]);
        }

        return $publicKey;
    }

    private function throttle(string $key, int $max, int $decay, bool $log = false): void
    {
        if (RateLimiter::tooManyAttempts($key, $max)) {
            if ($log) {
                app(ActivityRecorder::class)->record('login_throttled', null, null, 'Zu viele Passkey-Anmeldungen von einer IP');
            }
            throw ValidationException::withMessages(['passkey' => ['Zu viele Versuche. Bitte warte '.RateLimiter::availableIn($key).' Sekunden.']]);
        }
        RateLimiter::hit($key, $decay);
    }

    private function failed(string $reason): never
    {
        app(ActivityRecorder::class)->record('login_failed', null, null, $reason);
        throw ValidationException::withMessages(['passkey' => [self::FAILED]]);
    }
}
