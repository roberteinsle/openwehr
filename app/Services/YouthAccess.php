<?php

namespace App\Services;

use App\Models\AccessCode;
use App\Models\AccessRequest;
use App\Models\Guardian;
use App\Models\LoginToken;
use App\Models\MemberFunction;
use App\Models\User;
use App\Notifications\AccessAddressTakenNotification;
use App\Notifications\AccessConfirmNotification;
use App\Notifications\AccessRequestedNotification;
use App\Notifications\ChildAccessGuardianNotification;
use App\Support\QrCode;
use App\Support\SupportContact;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Onboarding of the Jugendfeuerwehr with a printed sheet (Zugangsblatt) per child, e.g. at an Elternabend:
 * one QR code for the child, one for the parents. Whoever scans it types in the own e-mail address and
 * gets a link there; only opening that link stores the address (login of the child, or an
 * Erziehungsberechtigte(r)) and signs in. A typo therefore changes nothing: scan again, type again.
 *
 * The sheet is paper and may get lost, so a code never touches a working login: once the child has signed
 * in, its code only leads to the normal login. The parents' code adds parents (at most MAX_GUARDIANS),
 * never changes one. The admins hear about every address, and can replace the codes of a child.
 *
 * All other Kameraden get a sheet with one code (AccessCode::MEMBER). It is stricter, because their logins can do
 * more: it only sets an address where none is stored. With one on file nothing is typed in, the link goes there.
 * Admins never get a sheet.
 */
class YouthAccess
{
    public const TOKEN_PATTERN = '[A-Za-z0-9]{64}';

    /** Printing a sheet extends its codes to this many days */
    public const CODE_DAYS = 90;

    public const CONFIRM_HOURS = 48;

    /** Like the Repeater "Erziehungsberechtigte" in the admin form */
    public const MAX_GUARDIANS = 4;

    /** Per sheet and per address, not per IP: at an Elternabend everyone shares the WLAN of the station */
    private const PER_CODE_HOUR = 10;

    private const PER_ADDRESS_HOUR = 5;

    /**
     * The children who get a sheet: active, in a Jugendabteilung, no admin, no Betreuer or Jugendwart, not of age.
     *
     * @return Collection<int, User>
     */
    public function children(?int $groupId = null, bool $openOnly = false): Collection
    {
        $staff = [...MemberFunction::betreuerIds(), ...MemberFunction::idsNamedLike(MemberFunction::JUGENDWART_PATTERNS)];

        return User::active()->where('is_admin', false)
            ->whereHas('groups', fn ($q) => $q->where('is_youth', true)->when($groupId, fn ($g) => $g->where('groups.id', $groupId)))
            ->whereDoesntHave('functions', fn ($q) => $q->whereIn('member_functions.id', $staff))
            ->where(fn ($q) => $q->whereNull('birth_date')->orWhere('birth_date', '>', now('Europe/Berlin')->subYears(18)->toDateString()))
            // Still to do: neither the child nor a parent has ever signed in
            ->when($openOnly, fn ($q) => $q->whereNull('last_login_at')->whereDoesntHave('guardians', fn ($g) => $g->whereNotNull('last_login_at')))
            ->with(['groups', 'guardians'])->orderBy('name')->get();
    }

    public function eligible(User $user): bool
    {
        return $user->is_active && ! $user->is_admin && ! (($age = $user->age()) !== null && $age >= 18)
            && $user->groups()->where('is_youth', true)->exists()
            && ! $user->isBetreuer() && ! $user->isJugendwart();
    }

    /**
     * Everyone else who gets a sheet with one code: active Kameraden, no admins, none of the children above.
     *
     * @return Collection<int, User>
     */
    public function members(?int $groupId = null, bool $openOnly = false): Collection
    {
        return User::active()->where('is_admin', false)->whereNotIn('id', $this->children()->pluck('id'))
            ->when($groupId, fn ($q) => $q->whereHas('groups', fn ($g) => $g->where('groups.id', $groupId)))
            ->when($openOnly, fn ($q) => $q->whereNull('last_login_at'))
            ->with('groups')->orderBy('name')->get();
    }

    public function eligibleMember(User $user): bool
    {
        return $user->is_active && ! $user->is_admin && ! $this->eligible($user);
    }

    /** @return Collection<int, string> user id => link to print the sheet of everyone who gets one */
    public function sheetUrls(): Collection
    {
        $children = $this->children()->pluck('id')->flip();

        return User::active()->where('is_admin', false)->pluck('id')
            ->mapWithKeys(fn (int $id) => [$id => route('youth-access.sheets', [$children->has($id) ? 'kind' : 'kamerad' => $id])]);
    }

    /** Whether the code still belongs to its owner: a child that came of age needs the sheet of the Kameraden */
    private function serves(AccessCode $code): bool
    {
        return $code->isForMember() ? $this->eligibleMember($code->user) : $this->eligible($code->user);
    }

    /** The code of a child or Kamerad; made on first use and again once expired, otherwise the printed one stays valid */
    public function codeFor(User $child, string $kind): AccessCode
    {
        $expires = now()->addDays(self::CODE_DAYS);

        return DB::transaction(function () use ($child, $kind, $expires) {
            // One at a time per child: two prints at once must not make two codes
            User::whereKey($child->id)->lockForUpdate()->first();
            $code = AccessCode::where('user_id', $child->id)->where('kind', $kind)->first();
            if ($code && $code->expires_at->isFuture()) {
                $code->update(['expires_at' => $expires]);

                return $code;
            }
            $code?->delete();
            $raw = Str::random(64);

            return AccessCode::create(['user_id' => $child->id, 'kind' => $kind, 'token' => $raw, 'token_hash' => hash('sha256', $raw), 'expires_at' => $expires]);
        });
    }

    /** A sheet got lost: its codes and every link not opened yet stop working; the next print has new ones */
    public function revoke(User $child, User $by): void
    {
        AccessCode::where('user_id', $child->id)->delete();
        app(ActivityRecorder::class)->record('youth_revoked', User::class, $child->id, $child->name, userId: $by->id);
    }

    /**
     * The sheets as one A4 PDF: a page per child, with a support contact a second one for the parents, so that
     * printed on both sides every child has its own sheet of paper.
     *
     * @param  Collection<int, User>  $children
     */
    public function sheets(Collection $children, User $by): string
    {
        $modules = app(ModuleRegistry::class);

        $sheets = $children->map(function (User $child) use ($modules) {
            $codes = [AccessCode::CHILD => $this->codeFor($child, AccessCode::CHILD), AccessCode::PARENT => $this->codeFor($child, AccessCode::PARENT)];

            return [
                'child' => $child,
                'childQr' => QrCode::dataUri($codes[AccessCode::CHILD]->url(), 300, 0),
                'parentQr' => QrCode::dataUri($codes[AccessCode::PARENT]->url(), 300, 0),
                'childCan' => collect(self::CHILD_CAN)->filter(fn (string $text, string $key) => $child->canUseModule($key))->values(),
                'parentCan' => collect(self::PARENT_CAN)->filter(fn (string $text, string $key) => $modules->isActive($key))->values(),
                'until' => $codes[AccessCode::PARENT]->expires_at->timezone('Europe/Berlin')->format('d.m.Y'),
            ];
        });

        return $this->pdf('pdf.youth-access', $sheets, $children, 'Kinder', $by);
    }

    /**
     * The same for the other Kameraden: one code per sheet.
     *
     * @param  Collection<int, User>  $members
     */
    public function memberSheets(Collection $members, User $by): string
    {
        $sheets = $members->map(function (User $member) {
            $code = $this->codeFor($member, AccessCode::MEMBER);

            return [
                'member' => $member,
                'qr' => QrCode::dataUri($code->url(), 300, 0),
                'can' => collect(self::MEMBER_CAN)->filter(fn (string $text, string $key) => $member->canUseModule($key))->values(),
                'until' => $code->expires_at->timezone('Europe/Berlin')->format('d.m.Y'),
            ];
        });

        return $this->pdf('pdf.member-access', $sheets, $members, 'Kameraden', $by);
    }

    /**
     * @param  view-string  $view
     * @param  Collection<int, covariant array<string, mixed>>  $sheets
     * @param  Collection<int, User>  $people
     */
    private function pdf(string $view, Collection $sheets, Collection $people, string $label, User $by): string
    {
        $org = app(OrganizationSettings::class);
        $support = SupportContact::get();
        $whatsapp = SupportContact::whatsappUrl($support['whatsapp']);

        $pdf = Pdf::loadView($view, [
            'sheets' => $sheets,
            'org' => $org->name(),
            'shortName' => $org->shortName(),
            'orgLogo' => $org->logoData() ? 'data:'.($org->logoMime() ?? 'image/webp').';base64,'.$org->logoData() : null,
            'appLogo' => 'data:image/svg+xml;base64,'.base64_encode((string) file_get_contents(public_path('images/openwehr-logo.svg'))),
            'support' => SupportContact::isReachable($support) ? $support : null,
            'whatsappQr' => $whatsapp ? QrCode::dataUri($whatsapp, 300, 0) : null,
            'guides' => self::appGuides(),
            'loginUrl' => preg_replace('#^https?://#', '', route('auth.magic-link.form')),
        ])->setPaper('a4')->output();

        app(ActivityRecorder::class)->record('youth_printed', User::class, $people->count() === 1 ? $people->first()->id : null,
            $people->count() === 1 ? $people->first()->name : $people->count().' '.$label, userId: $by->id);

        return $pdf;
    }

    /**
     * How to put openwehr on the home screen and switch push on, per system: the steps of the Handbuch
     * ("Erste Schritte auf dem Handy") in short, with the symbols the phones show, as data URIs.
     *
     * @return array<string, list<array{string, string}>>
     */
    private static function appGuides(): array
    {
        $icon = fn (string $shapes) => 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#1b2645" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'.$shapes.'</svg>');
        $share = $icon('<path d="M12 15V3M8 7L12 3L16 7M7 10H5V21H19V10H17"/>');
        $add = $icon('<rect x="4" y="4" width="16" height="16" rx="3"/><path d="M12 8V16M8 12H16"/>');
        $phone = $icon('<rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 18H13"/>');
        $menu = $icon('<circle cx="12" cy="5" r="1.2" fill="#1b2645"/><circle cx="12" cy="12" r="1.2" fill="#1b2645"/><circle cx="12" cy="19" r="1.2" fill="#1b2645"/>');
        $bell = $icon('<path d="M4 17H20L18 14V11C18 7 15.5 5 12 5C8.5 5 6 7 6 11V14L4 17M10 20H14M12 5V3"/>');

        return [
            'iPhone (Safari, ab iOS 16.4)' => [
                [$share, 'In Safari auf „Teilen“ tippen (bei neuerem iOS zuerst auf die drei Punkte).'],
                [$add, '„Zum Home-Bildschirm“ wählen, dann „Hinzufügen“.'],
                [$phone, 'openwehr über das neue Symbol öffnen, E-Mail-Adresse eingeben und mit dem 6-stelligen Code aus der Mail anmelden.'],
                [$bell, 'Auf der Startseite bei „Push-Benachrichtigungen“ auf „Einschalten“ und dann „Erlauben“ tippen.'],
            ],
            'Android (Chrome)' => [
                [$menu, 'Nach der Anmeldung oben rechts das Menü mit den drei Punkten öffnen.'],
                [$add, '„App installieren“ oder „Zum Startbildschirm hinzufügen“ wählen.'],
                [$phone, 'openwehr über das neue Symbol öffnen. Du bleibst angemeldet.'],
                [$bell, 'Auf der Startseite bei „Push-Benachrichtigungen“ auf „Einschalten“ und dann „Zulassen“ tippen.'],
            ],
        ];
    }

    /** What the sheet promises, only for modules that are switched on (for the child: that it may use) */
    private const CHILD_CAN = [
        'kalender' => 'Dienste und Termine sehen und zu- oder absagen',
        'mitteilungen' => 'Mitteilungen direkt aufs Handy bekommen',
        'anmeldungen' => 'bei Fahrten und Zeltlagern sehen, ob du angemeldet bist',
        'kleiderkammer' => 'nachsehen, welche Kleidung du bekommen hast',
        'aufgaben' => 'deine Aufgaben sehen und abhaken',
    ];

    private const PARENT_CAN = [
        'kalender' => 'Termine sehen und euer Kind an- oder abmelden, auch als Abo im Handy-Kalender',
        'mitteilungen' => 'Mitteilungen für Eltern lesen',
        'anmeldungen' => 'Anmeldungen für Fahrten und Zeltlager ausfüllen und unterschreiben',
        'kleiderkammer' => 'die ausgegebene Kleidung sehen und Mängel melden',
    ];

    private const MEMBER_CAN = [
        'kalender' => 'Dienste und Termine sehen und zu- oder absagen, auch als Abo im Handy-Kalender',
        'uebungsdienste' => 'den Übungsdienstplan ansehen',
        'mitteilungen' => 'Mitteilungen der Wehr direkt aufs Handy bekommen',
        'fahrzeugbuchung' => 'Fahrzeuge buchen und sehen, welche frei sind',
        'lehrgaenge' => 'deine Lehrgänge ansehen und dich für neue melden',
        'kleiderkammer' => 'nachsehen, welche Kleidung du bekommen hast, und Mängel daran melden',
        'maengelmanagement' => 'Mängel melden, zum Beispiel an Fahrzeugen und Geräten',
        'aufgaben' => 'deine Aufgaben sehen und abhaken',
        'warnungen' => 'amtliche Warnungen für eure Region bekommen',
    ];

    /** The code behind a scanned link, or null if unknown, expired, replaced or its owner has left */
    public function find(string $raw): ?AccessCode
    {
        if (! preg_match('/^'.self::TOKEN_PATTERN.'$/', $raw)) {
            return null;
        }
        $code = AccessCode::with('user')->where('token_hash', hash('sha256', $raw))->where('expires_at', '>', now())->first();

        return $code && $code->user && $this->serves($code) ? $code : null;
    }

    /** A code for the own login has done its job once its owner has signed in: it must not change a working login */
    public function isDone(AccessCode $code): bool
    {
        return ! $code->isForParents() && $code->user->hasLogin() && $code->user->last_login_at !== null;
    }

    /**
     * The address a Kamerad already has: the only one its code sends a link to. Whoever finds the sheet can't
     * enter another one, so it is no way into an account an admin prepared, whatever roles that has.
     */
    public function knownAddress(AccessCode $code): ?string
    {
        return $code->isForMember() && $code->user->hasLogin() ? MagicLinkService::normalize((string) $code->user->email) : null;
    }

    /** "bernd@example.com" → "b…@example.com", for the page anyone with the sheet can open */
    public static function maskAddress(string $email): string
    {
        return mb_substr($email, 0, 1).'…'.mb_strstr($email, '@');
    }

    /** Stores the address as "to be confirmed", mails the link there and tells the admins (after the response) */
    public function request(AccessCode $code, string $email, ?string $name = null): void
    {
        $email = MagicLinkService::normalize($email);
        $child = $code->user;
        if ($this->isDone($code)) {
            throw ValidationException::withMessages(['email' => 'Dieser Zugang ist schon eingerichtet. Melde dich mit deiner E-Mail-Adresse an.']);
        }
        $known = $this->knownAddress($code);
        if ($known !== null && $known !== $email) {
            throw ValidationException::withMessages(['email' => 'Für dich ist schon eine E-Mail-Adresse eingetragen. Stimmt sie nicht, sprich bitte einen Admin deiner Feuerwehr an.']);
        }
        if ($code->isForParents()) {
            $this->assertRoomForParent($child, $email);
        }
        $this->checkRateLimits($code, $email);

        $previous = $this->pending($code, $email, $name)->pluck('email')->reject(fn (string $e) => $e === $email)->unique()->values()->all();
        $taken = $this->isTaken($code, $email);
        $raw = Str::random(64);

        $request = DB::transaction(function () use ($code, $child, $email, $name, $taken, $raw) {
            // A corrected address replaces the wrong one: the link that went there must not work any more
            $this->pending($code, $email, $name)->each->delete();

            return AccessRequest::create(['access_code_id' => $code->id, 'user_id' => $child->id, 'name' => $name, 'email' => $email,
                'token_hash' => $taken ? null : hash('sha256', $raw), 'expires_at' => now()->addHours(self::CONFIRM_HOURS), 'created_at' => now()]);
        });

        defer(function () use ($request, $code, $taken, $raw, $previous, $known) {
            $sent = true;
            try {
                Notification::route('mail', $request->email)->notify($taken
                    ? new AccessAddressTakenNotification(self::shortName($code->user), $code->kind)
                    : new AccessConfirmNotification(self::shortName($code->user), $request->name, $raw, $request->expires_at));
            } catch (Throwable $e) {
                report($e);
                $sent = false;
            }
            // The address on file is nothing new to the admins; only a mail that didn't go out is
            if ($known !== null && $sent) {
                return;
            }
            $this->tellAdmins(new AccessRequestedNotification($code->user, $code->kind, $request->name, $request->email, $taken, $sent, $previous));
        });
    }

    /** The open request behind a link from the mail, or null if unknown, expired, replaced or used */
    public function findRequest(string $raw): ?AccessRequest
    {
        if (! preg_match('/^'.self::TOKEN_PATTERN.'$/', $raw)) {
            return null;
        }
        $request = AccessRequest::with('code.user')->where('token_hash', hash('sha256', $raw))
            ->whereNull('confirmed_at')->where('expires_at', '>', now())->first();

        return $request && $request->code && $this->serves($request->code) ? $request : null;
    }

    /**
     * The owner of the address opened the link: the address is stored and signs in. A Kamerad of the Wehr
     * who enters themself as parent keeps the own login: the link is no login there, null is returned.
     */
    public function confirm(string $raw, Request $http): User|Guardian|null
    {
        $invalid = fn () => throw ValidationException::withMessages(['token' => 'Dieser Link ist ungültig, abgelaufen oder schon benutzt. Scanne den QR-Code auf deinem Blatt noch einmal – oder melde dich an, wenn du den Zugang schon bestätigt hast.']);
        $request = $this->findRequest($raw) ?? $invalid();

        $account = DB::transaction(function () use ($request, $invalid) {
            // Per child one after the other: address, number of parents and the claim are checked under the lock
            $child = User::whereKey($request->user_id)->lockForUpdate()->firstOrFail();
            $code = $request->code->setRelation('user', $child);
            if (AccessRequest::whereKey($request->id)->whereNull('confirmed_at')->update(['confirmed_at' => now()]) === 0) {
                $invalid();
            }
            // An address an admin entered in the meantime counts more than the one typed in before
            if ($this->isDone($code) || ! in_array($this->knownAddress($code), [null, $request->email], true)) {
                $invalid();
            }
            if ($this->isTaken($code, $request->email)) {
                throw ValidationException::withMessages(['token' => 'Diese E-Mail-Adresse wird inzwischen schon verwendet. Scanne den QR-Code noch einmal und nimm eine andere Adresse.']);
            }

            if (! $code->isForParents()) {
                $child->update(['email' => $request->email]);
                LoginToken::where('user_id', $child->id)->whereNull('used_at')->delete();

                return $child;
            }

            $this->assertRoomForParent($child, $request->email, 'token');
            $guardian = $this->guardian($child, $request->email)
                ?? Guardian::create(['user_id' => $child->id, 'name' => (string) $request->name, 'email' => $request->email]);

            return User::active()->whereRaw('lower(email) = ?', [$request->email])->exists() ? null : $guardian;
        });

        app(ActivityRecorder::class)->record('youth_confirmed', User::class, $request->user_id,
            $request->code->user->name.match ($request->code->kind) {
                AccessCode::PARENT => ' (Eltern-Zugang)',
                AccessCode::CHILD => ' (Kind hat das Einverständnis der Eltern bestätigt)',
                default => '',
            });
        if ($request->code->kind === AccessCode::CHILD) {
            defer(fn () => $this->tellGuardians($request->code->user));
        }

        return $account ? $this->signIn($account, $http) : null;
    }

    /** Through the ordinary magic link, so everything a login does happens here too (checks, log, first login) */
    private function signIn(User|Guardian $account, Request $http): User|Guardian
    {
        $raw = Str::random(64);
        LoginToken::create([$account instanceof User ? 'user_id' : 'guardian_id' => $account->id, 'token_hash' => hash('sha256', $raw), 'expires_at' => now()->addMinute(), 'created_at' => now()]);

        return app(MagicLinkService::class)->consumeToken($raw, $http);
    }

    /**
     * For the admin page: the latest address per child and code that was not confirmed yet.
     *
     * @param  Collection<int, User>  $children
     * @return Collection<array-key, \Illuminate\Database\Eloquent\Collection<int, AccessRequest>> keyed "<user id>.<kind>", newest first
     */
    public function openRequests(Collection $children): Collection
    {
        return AccessRequest::with('code')->whereIn('user_id', $children->pluck('id'))->whereNull('confirmed_at')
            ->orderByDesc('id')->get()->groupBy(fn (AccessRequest $r) => $r->user_id.'.'.$r->code->kind)->toBase();
    }

    /**
     * An address that can't be used here. Child: anyone else's login or a parent's address – the child would
     * act as that parent. Kamerad: anyone else's login (being a parent with the same address is fine).
     * Parent: the login of a child, who would become its own (or a friend's) parent.
     */
    private function isTaken(AccessCode $code, string $email): bool
    {
        $user = User::whereRaw('lower(email) = ?', [$email])->first();
        if ($code->isForParents()) {
            return $user !== null && ($user->id === $code->user_id || $this->eligible($user));
        }

        if ($user !== null && $user->id !== $code->user_id) {
            return true;
        }

        return ! $code->isForMember() && Guardian::whereRaw('lower(email) = ?', [$email])->exists();
    }

    /**
     * Open requests a new one replaces: of the child's code all; of the parents' code only those of the same
     * parent (same address or name), because mother and father may both be at it.
     *
     * @return Collection<int, AccessRequest>
     */
    private function pending(AccessCode $code, string $email, ?string $name): Collection
    {
        return $code->requests()->whereNull('confirmed_at')->get()->toBase()
            ->filter(fn (AccessRequest $r) => ! $code->isForParents() || $r->email === $email || mb_strtolower((string) $r->name) === mb_strtolower((string) $name))->values();
    }

    private function guardian(User $child, string $email): ?Guardian
    {
        return Guardian::where('user_id', $child->id)->whereRaw('lower(email) = ?', [$email])->first();
    }

    private function assertRoomForParent(User $child, string $email, string $field = 'email'): void
    {
        if (! $this->guardian($child, $email) && Guardian::where('user_id', $child->id)->count() >= self::MAX_GUARDIANS) {
            throw ValidationException::withMessages([$field => 'Für dieses Kind sind schon '.self::MAX_GUARDIANS.' Erziehungsberechtigte eingetragen. Bitte wende dich an die Jugendfeuerwehr.']);
        }
    }

    private function checkRateLimits(AccessCode $code, string $email): void
    {
        $limits = ['youth-access:code:'.$code->id => self::PER_CODE_HOUR, 'youth-access:email:'.hash('sha256', $email) => self::PER_ADDRESS_HOUR];
        foreach ($limits as $key => $limit) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                throw ValidationException::withMessages(['email' => 'Zu viele Versuche. Bitte warte eine Stunde oder sprich deine Feuerwehr an.']);
            }
        }
        foreach (array_keys($limits) as $key) {
            RateLimiter::hit($key, 3600);
        }
    }

    /** The child's tick is no proof, so the parents on file hear about the new login themselves */
    private function tellGuardians(User $child): void
    {
        foreach ($child->guardians()->get()->unique(fn (Guardian $g) => mb_strtolower($g->email)) as $guardian) {
            try {
                $guardian->notify(new ChildAccessGuardianNotification($child));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private function tellAdmins(AccessRequestedNotification $notification): void
    {
        foreach (User::active()->where('is_admin', true)->whereNotNull('email')->get() as $admin) {
            try {
                $admin->notify($notification);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** "Finn Fackel" → "Finn F.": what a page shows that anyone with the sheet can open */
    public static function shortName(User $child): string
    {
        $parts = preg_split('/\s+/', trim($child->name)) ?: [];

        return count($parts) > 1 ? $parts[0].' '.mb_substr((string) end($parts), 0, 1).'.' : $child->name;
    }

    /** How far a child, its parents or a Kamerad are, for the admin pages */
    public static function stateLabel(?Carbon $lastLogin, bool $hasAddress): string
    {
        return match (true) {
            $lastLogin !== null => 'eingerichtet',
            $hasAddress => 'Adresse eingetragen, noch nie angemeldet',
            default => 'noch kein Zugang',
        };
    }
}
