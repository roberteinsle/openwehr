<?php

namespace App\Services;

use App\Models\Guardian;
use App\Models\LoginToken;
use App\Models\User;
use App\Notifications\MagicLinkNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

use function Illuminate\Support\defer;

class MagicLinkService
{
    /** Raw tokens are Str::random(64); anything else is rejected before the database is asked */
    public const TOKEN_PATTERN = '[A-Za-z0-9]{64}';

    /** Digits of the code in the mail, and wrong tries before a code stops working (the link still works) */
    public const CODE_LENGTH = 6;

    public const CODE_ATTEMPTS = 5;

    private const LINK_INVALID = 'Dieser Link ist ungültig oder abgelaufen. Es gilt nur der Link aus der neuesten Mail. Bitte nimm diesen oder fordere einen neuen an.';

    private const CODE_INVALID = 'Der Code stimmt nicht oder ist abgelaufen. Es gilt nur der Code aus der neuesten Mail. Bitte prüfe ihn oder fordere einen neuen an.';

    public function sendLink(string $email, Request $request): void
    {
        $email = self::normalize($email);
        $this->checkRateLimits($email, $request->ip());

        // Lookup, token and mail run after the response, so a known address answers exactly like
        // (and as fast as) an unknown one – no user enumeration, not even by timing
        defer(fn () => $this->issue($email));
    }

    /** Addresses are compared trimmed and case-insensitive (Postgres compares case-sensitive) */
    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /** A Kamerad with this address; otherwise an Erziehungsberechtigte(r) of an active child (Eltern-Login) */
    private function account(string $email): User|Guardian|null
    {
        return User::whereRaw('lower(email) = ?', [$email])->where('is_active', true)->orderBy('id')->first()
            ?? Guardian::whereRaw('lower(email) = ?', [$email])->whereHas('user', fn ($q) => $q->where('is_active', true))->orderBy('id')->first();
    }

    /** @return array{user_id?: int, guardian_id?: int} */
    private static function owner(User|Guardian $account): array
    {
        return $account instanceof User ? ['user_id' => $account->id] : ['guardian_id' => $account->id];
    }

    private function issue(string $email): void
    {
        $user = $this->account($email);
        if (! $user) {
            return;
        }

        $rawToken = Str::random(64);
        $tokenHash = hash('sha256', $rawToken);
        $code = str_pad((string) random_int(0, 10 ** self::CODE_LENGTH - 1), self::CODE_LENGTH, '0', STR_PAD_LEFT);

        $token = LoginToken::create([
            ...self::owner($user),
            'token_hash' => $tokenHash,
            'code_hash' => self::codeHash($code),
            'expires_at' => now()->addMinutes(config('magic-link.ttl_minutes', 15)),
            'created_at' => now(),
        ]);

        // A mail error must not answer differently than an unknown address (enumeration)
        try {
            $user->notify(new MagicLinkNotification($rawToken, $code));
        } catch (\Throwable $e) {
            report($e);

            return;
        }

        $this->endOlderLinks($user, $token);
    }

    /**
     * A new login link ends the older ones of the account – only once its mail is out, so a mail error leaves
     * nobody without a link. Tokens without a code (an Einladung) stay: anyone can request a link for an address,
     * that must not end an Einladung. Only older ids, so two requests at the same moment never end each other.
     */
    private function endOlderLinks(User|Guardian $account, LoginToken $newest): void
    {
        LoginToken::whereNull('used_at')->whereNotNull('code_hash')->where('id', '<', $newest->id)
            ->when(
                $account instanceof Guardian,
                fn ($q) => $q->whereIn('guardian_id', self::guardianIds((string) $account->email)),
                fn ($q) => $q->where('user_id', $account->id),
            )->delete();
    }

    /**
     * Siblings share the address, so all guardian rows with it are one account
     *
     * @return Collection<int, int>
     */
    private static function guardianIds(string $email): Collection
    {
        return Guardian::whereRaw('lower(email) = ?', [self::normalize($email)])->pluck('id');
    }

    public function consumeToken(string $rawToken, Request $request): User|Guardian
    {
        // Not even the format: refused without a database query (and without a log entry)
        if (! preg_match('/^'.self::TOKEN_PATTERN.'$/', $rawToken)) {
            throw ValidationException::withMessages([
                'token' => [self::LINK_INVALID],
            ]);
        }

        $tokenHash = hash('sha256', $rawToken);

        $loginToken = LoginToken::where('token_hash', $tokenHash)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();

        if (! $loginToken) {
            $this->failed('Link ungültig, abgelaufen oder schon benutzt');
        }

        return $this->login($loginToken, $request, fn () => $this->failed('Link ungültig, abgelaufen oder schon benutzt'));
    }

    /**
     * The code from the mail, typed into the app – for the app on the iPhone home screen, which a link from
     * the mail never opens. Only together with the address; wrong codes count against the token and against
     * address and IP, so the 10^6 possibilities can't be tried out.
     */
    public function consumeCode(string $email, string $code, Request $request): User|Guardian
    {
        $email = self::normalize($email);
        $code = preg_replace('/\D/', '', $code) ?? '';
        // Not a code at all: refused without a database query
        if (strlen($code) !== self::CODE_LENGTH || $email === '') {
            throw ValidationException::withMessages(['code' => [self::CODE_INVALID]]);
        }

        $keys = ['magic-code:email:'.hash('sha256', $email) => 10, 'magic-code:ip:'.($request->ip() ?? 'unknown') => 30];
        foreach ($keys as $key => $limit) {
            // Counted before the code is looked at, so tries sent at the same moment count too
            if (RateLimiter::tooManyAttempts($key, $limit) || RateLimiter::hit($key, 3600) > $limit) {
                app(ActivityRecorder::class)->record('login_throttled', null, null, 'Zu viele Code-Eingaben');
                throw ValidationException::withMessages(['code' => ['Zu viele Versuche. Bitte warte etwas oder nutze den Link aus der Mail.']]);
            }
        }

        $user = $this->account($email);
        $open = $user ? LoginToken::where(self::owner($user))->whereNotNull('code_hash')->whereNull('used_at')
            ->where('expires_at', '>', now())->where('code_attempts', '<', self::CODE_ATTEMPTS)->get() : collect();
        $hash = self::codeHash($code);
        $loginToken = $open->first(fn (LoginToken $t) => hash_equals((string) $t->code_hash, $hash));

        if (! $loginToken) {
            // Every wrong code uses up one try of each open code of this Kamerad
            LoginToken::whereKey($open->pluck('id')->all())->increment('code_attempts');
            $this->failed('Code falsch oder abgelaufen', 'code', self::CODE_INVALID);
        }

        return $this->login($loginToken, $request, fn () => $this->failed('Code falsch oder abgelaufen', 'code', self::CODE_INVALID));
    }

    /** @param  callable(): never  $taken  when the token was claimed in the meantime */
    private function login(LoginToken $loginToken, Request $request, callable $taken): User|Guardian
    {
        // Claimed atomically: of two simultaneous clicks only one logs in
        $claimed = LoginToken::whereKey($loginToken->id)->whereNull('used_at')->update([
            'used_at' => now(),
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);
        if ($claimed === 0) {
            $taken();
        }

        if ($loginToken->guardian_id !== null) {
            return $this->loginGuardian($loginToken);
        }

        /** @var User $user */
        $user = $loginToken->user;

        if (! $user->is_active || ! $user->hasLogin()) {
            app(ActivityRecorder::class)->record('login_failed', User::class, $user->id, $user->name.' – Konto deaktiviert oder ohne Login', userId: $user->id);
            throw ValidationException::withMessages([
                'token' => ['Dein Konto wurde deaktiviert. Bitte wende dich an den Administrator.'],
            ]);
        }

        // A login ends every other open link of the Kamerad (older login links, an Einladung)
        LoginToken::where('user_id', $user->id)->whereNull('used_at')->delete();

        // The very first login (e.g. from an Einladung) leads to the Willkommen page
        if ($user->last_login_at === null) {
            session()->put('first_login', true);
        }
        $user->update(['last_login_at' => now()]);
        app(ActivityRecorder::class)->record('login', User::class, $user->id, $user->name, userId: $user->id);

        Auth::login($user, remember: true);

        return $user;
    }

    /**
     * Eltern-Login: only while a child with this address is still active. Ends the other open links of the
     * address and signs in with the guard "guardian" – the Eltern-Bereich, never the Kamerad pages.
     */
    private function loginGuardian(LoginToken $loginToken): Guardian
    {
        /** @var Guardian $guardian */
        $guardian = $loginToken->guardian;

        if (ParentAccess::childrenOf((string) $guardian->email)->isEmpty()) {
            app(ActivityRecorder::class)->record('login_failed', Guardian::class, $guardian->id, 'Eltern-Login ohne aktives Kind');
            throw ValidationException::withMessages(['token' => ['Für diese Adresse gibt es keinen Zugang mehr. Bitte wende dich an die Jugendfeuerwehr.']]);
        }

        LoginToken::whereIn('guardian_id', self::guardianIds((string) $guardian->email))->whereNull('used_at')->delete();

        $guardian->forceFill(['last_login_at' => now()])->save();
        app(ActivityRecorder::class)->record('login', Guardian::class, $guardian->id, 'Eltern-Login: '.$guardian->name);

        Auth::guard('guardian')->login($guardian, remember: true);

        return $guardian;
    }

    /** Codes are short, so they are stored as HMAC with the app key: a copy of the table alone doesn't reveal them */
    private static function codeHash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    /** A login link or code that doesn't work: logged for the admin "Analyse" (with the IP, no address), then refused */
    private function failed(string $reason, string $field = 'token', string $message = self::LINK_INVALID): never
    {
        app(ActivityRecorder::class)->record('login_failed', null, null, $reason);
        throw ValidationException::withMessages([$field => [$message]]);
    }

    private function checkRateLimits(string $email, ?string $ip): void
    {
        $emailKey = 'magic-link:email:'.hash('sha256', $email);
        $ipKey = 'magic-link:ip:'.($ip ?? 'unknown');

        $emailLimit = config('magic-link.rate_limit_per_email', 5);
        $ipLimit = config('magic-link.rate_limit_per_ip', 20);

        if (RateLimiter::tooManyAttempts($emailKey, $emailLimit)) {
            app(ActivityRecorder::class)->record('login_throttled', null, null, 'Zu viele Login-Links für eine E-Mail-Adresse');
            $seconds = RateLimiter::availableIn($emailKey);
            throw ValidationException::withMessages([
                'email' => ["Zu viele Anfragen. Bitte warte {$seconds} Sekunden."],
            ]);
        }

        if (RateLimiter::tooManyAttempts($ipKey, $ipLimit)) {
            app(ActivityRecorder::class)->record('login_throttled', null, null, 'Zu viele Login-Links von einer IP-Adresse');
            throw ValidationException::withMessages([
                'email' => ['Zu viele Anfragen von dieser IP-Adresse. Bitte versuche es später erneut.'],
            ]);
        }

        RateLimiter::hit($emailKey, 3600);
        RateLimiter::hit($ipKey, 3600);
    }
}
