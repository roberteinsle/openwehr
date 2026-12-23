<?php

namespace Modules\Anmeldungen\src\Services;

use App\Models\Group;
use App\Models\Guardian;
use App\Models\MemberFunction;
use App\Models\User;
use App\Services\ActivityRecorder;
use App\Services\ModuleRegistry;
use App\Support\Audience;
use App\Support\FileResponse;
use App\Support\SignatureImage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification as Notifier;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Anmeldungen\src\Models\Form;
use Modules\Anmeldungen\src\Models\FormFile;
use Modules\Anmeldungen\src\Models\ListSend;
use Modules\Anmeldungen\src\Models\Registration;
use Modules\Anmeldungen\src\Notifications\FormOpenedNotification;
use Modules\Anmeldungen\src\Notifications\GuardianFormNotification;
use Modules\Anmeldungen\src\Notifications\ParticipantListNotification;
use Throwable;

/**
 * Anmeldungen & Einverständnisse: forms, registrations and their signatures. Every change goes through
 * here. A Kamerad registers themselves; members with Erziehungsberechtigten are registered by them in the
 * Eltern-Bereich when the form asks for it (guardian_required). Health answers are wiped after the event.
 * Betreuer (helpers) of a form see the Namensliste with the fields released for them, its files, and get
 * the Teilnehmerliste as PDF by mail.
 */
class RegistrationService
{
    public const MODULE = 'anmeldungen';

    public const ROLE = 'organisator';

    /** Free addresses per Teilnehmerliste mail, and mails per form and hour */
    public const MAX_ADDRESSES = 10;

    public const SENDS_PER_HOUR = 10;

    /** Days before the start the start page tile shows: default and most */
    public const CARD_DAYS = 2;

    public const MAX_CARD_DAYS = 30;

    public static function canManage(User $user): bool
    {
        return $user->is_active && ($user->is_admin || ($user->canUseModule(self::MODULE) && $user->hasModuleRole(self::MODULE, self::ROLE)));
    }

    // ─── forms ───────────────────────────────────────────────────────────────

    /**
     * A sensible start for a Fahrt or a Zeltlager: Notfallkontakt, Gesundheit, Schwimmer, Freizeit and
     * Fotoerlaubnis, plus the usual declarations. The organiser changes everything.
     *
     * @return array{fields: list<array<string, mixed>>, consents: list<array{key: string, text: string}>}
     */
    public static function template(): array
    {
        $field = fn (string $label, string $type, bool $required = false, bool $health = false, array $options = [], ?string $help = null, bool $helper = false) => ['key' => Str::slug($label, '_'), 'label' => $label, 'type' => $type, 'required' => $required, 'health' => $health, 'helper' => $helper, 'options' => $options, 'help' => $help];

        return [
            'fields' => [
                $field('Notfallkontakt während der Fahrt (Name)', 'text', true, helper: true),
                $field('Telefon Notfallkontakt', 'phone', true, helper: true),
                $field('Weitere erreichbare Person mit Telefon', 'text', helper: true),
                $field('Regelmäßige Medikamente mit Dosierung und Uhrzeit', 'textarea', false, true, [], 'Medikamente bitte persönlich übergeben. Ohne Angabe werden keine Medikamente ausgegeben.'),
                $field('Allergien, Unverträglichkeiten, gesundheitliche Einschränkungen', 'textarea', false, true),
                $field('Krankenkasse', 'text', false, true),
                $field('Schwimmer', 'yesno', true, helper: true),
                $field('Darf sich in der Freizeit von der Gruppe entfernen', 'choice', true, false, ['allein', 'mindestens zu zweit', 'nur mit Betreuer'], helper: true),
                $field('Fotos dürfen veröffentlicht werden', 'yesno', true),
            ],
            'consents' => [
                ['key' => 'aufsicht', 'text' => 'Wir übertragen die Aufsichtspflicht für die Dauer der Veranstaltung an die Jugendwarte und Betreuer. Uns ist bewusst, dass die Aufsicht nur in zumutbarem Umfang möglich ist, etwa während der Nachtruhe.'],
                ['key' => 'anordnungen', 'text' => 'Unser Kind folgt den Anordnungen der Jugendwarte und Betreuer. Bei schweren Verstößen kann es von der Veranstaltung ausgeschlossen werden; dann holen wir es ab oder sorgen für die Heimfahrt.'],
                ['key' => 'gesundheit', 'text' => 'Unser Kind ist gesund und frei von ansteckenden Krankheiten. Ändert sich das vor der Abfahrt, informieren wir die Jugendwarte sofort.'],
                ['key' => 'notfall', 'text' => 'Im Notfall dürfen Ärzte und Rettungsdienst die Jugendwarte und Betreuer informieren, damit sie uns benachrichtigen und unser Kind weiter betreuen können.'],
            ],
        ];
    }

    /**
     * Create or change a form. Field keys stay stable once there are registrations, so answers keep their field.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(array $data, User $by, ?Form $form = null): Form
    {
        $this->assertManager($by);
        $title = trim((string) ($data['title'] ?? ''));
        $errors = [];
        if ($title === '') {
            $errors['title'] = 'Bitte einen Titel angeben.';
        }

        $keys = [];
        $fields = [];
        foreach (array_values($data['fields'] ?? []) as $i => $f) {
            $label = trim((string) ($f['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $type = array_key_exists($f['type'] ?? '', Form::TYPES) ? $f['type'] : 'text';
            $options = $type === 'choice' ? array_values(array_filter(array_map('trim', is_array($f['options'] ?? null) ? $f['options'] : explode("\n", (string) ($f['options'] ?? ''))))) : [];
            if ($type === 'choice' && count($options) < 2) {
                $errors['fields.'.$i] = '„'.$label.'“: Bitte mindestens zwei Antworten angeben (eine pro Zeile).';
            }
            $key = filled($f['key'] ?? null) ? (string) $f['key'] : (Str::slug($label, '_') ?: 'feld');
            $base = $key;
            for ($n = 2; in_array($key, $keys, true); $n++) {
                $key = $base.'_'.$n;
            }
            $keys[] = $key;
            $fields[] = ['key' => $key, 'label' => mb_substr($label, 0, 200), 'type' => $type, 'required' => (bool) ($f['required'] ?? false),
                'health' => (bool) ($f['health'] ?? false), 'helper' => (bool) ($f['helper'] ?? false), 'options' => $options, 'help' => filled($f['help'] ?? null) ? mb_substr(trim((string) $f['help']), 0, 300) : null];
        }

        $consents = [];
        foreach (array_values($data['consents'] ?? []) as $c) {
            $text = trim((string) ($c['text'] ?? ''));
            if ($text !== '') {
                $consents[] = ['key' => filled($c['key'] ?? null) ? (string) $c['key'] : 'c'.Str::lower(Str::random(6)), 'text' => mb_substr($text, 0, 2000)];
            }
        }

        $startsOn = filled($data['starts_on'] ?? null) ? Carbon::parse($data['starts_on']) : null;
        $endsOn = filled($data['ends_on'] ?? null) ? Carbon::parse($data['ends_on']) : null;
        if ($startsOn && $endsOn && $endsOn->lt($startsOn)) {
            $errors['ends_on'] = 'Das Ende liegt vor dem Beginn.';
        }
        $times = [];
        foreach (['start_time' => 'Die Uhrzeit des Beginns', 'end_time' => 'Die Uhrzeit des Endes'] as $key => $label) {
            $value = trim((string) ($data[$key] ?? ''));
            if ($value !== '' && ! preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $value)) {
                $errors[$key] = $label.' ist ungültig.';
            }
            $times[$key] = $value === '' ? null : substr($value, 0, 5);
        }
        if ($startsOn && $times['start_time'] && $times['end_time'] && (! $endsOn || $endsOn->isSameDay($startsOn)) && $times['end_time'] <= $times['start_time']) {
            $errors['end_time'] = 'Das Ende liegt vor dem Beginn.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $values = [
            'title' => mb_substr($title, 0, 150),
            'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
            'location' => filled($data['location'] ?? null) ? mb_substr(trim((string) $data['location']), 0, 200) : null,
            'starts_on' => $startsOn, 'ends_on' => $endsOn,
            'start_time' => $startsOn ? $times['start_time'] : null, 'end_time' => $startsOn ? $times['end_time'] : null,
            'deadline' => filled($data['deadline'] ?? null) ? Carbon::parse($data['deadline'], 'Europe/Berlin')->utc() : null,
            'fields' => $fields, 'consents' => $consents,
            'group_ids' => Group::whereIn('id', array_map('intval', $data['group_ids'] ?? []))->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'function_ids' => MemberFunction::whereIn('id', array_map('intval', $data['function_ids'] ?? []))->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'user_ids' => User::whereIn('id', array_map('intval', $data['user_ids'] ?? []))->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'qualifications' => Audience::qualifications(is_array($data['qualifications'] ?? null) ? $data['qualifications'] : []) ?: null,
            'require_signature' => (bool) ($data['require_signature'] ?? true),
            'guardian_required' => (bool) ($data['guardian_required'] ?? true),
            'member_signature' => (bool) ($data['member_signature'] ?? false),
            'max_participants' => filled($data['max_participants'] ?? null) ? max(1, (int) $data['max_participants']) : null,
            'purge_days' => max(0, min(365, (int) ($data['purge_days'] ?? 14))),
            'card_days' => filled($data['card_days'] ?? null) ? max(0, min(self::MAX_CARD_DAYS, (int) $data['card_days'])) : self::CARD_DAYS,
        ];

        return DB::transaction(function () use ($form, $values, $by, $data) {
            if ($form) {
                $form->update($values);
            } else {
                $form = Form::create($values + ['status' => 'draft', 'created_by' => $by->id]);
            }
            if (array_key_exists('helper_ids', $data)) {
                $form->helpers()->sync(User::active()->whereIn('id', array_map('intval', (array) $data['helper_ids']))->pluck('id')->all());
            }

            return $form;
        });
    }

    /** A copy for the next Fahrt: fields, declarations, audience and Betreuer, without dates, files and registrations */
    public function duplicate(Form $form, User $by): Form
    {
        $this->assertManager($by);

        $copy = Form::create($form->only(['description', 'location', 'fields', 'consents', 'group_ids', 'function_ids', 'user_ids', 'qualifications', 'require_signature', 'guardian_required', 'member_signature', 'max_participants', 'purge_days', 'card_days', 'start_time', 'end_time'])
            + ['title' => mb_substr($form->title.' (Kopie)', 0, 150), 'status' => 'draft', 'created_by' => $by->id]);
        $copy->helpers()->sync($form->helpers()->pluck('users.id')->all());

        return $copy;
    }

    /** Open the Anmeldung: the Kameraden of the audience (and their Erziehungsberechtigten) are told */
    public function open(Form $form, User $by): int
    {
        $this->assertManager($by);
        if ($form->fields === [] && $form->consents === []) {
            throw ValidationException::withMessages(['status' => 'Bitte zuerst Felder oder Erklärungen anlegen.']);
        }
        $first = $form->opened_at === null;
        $form->update(['status' => 'open', 'opened_at' => $form->opened_at ?? now()]);

        return $first ? $this->tell($form, $this->audience($form)) : 0;
    }

    public function close(Form $form, User $by): void
    {
        $this->assertManager($by);
        $form->update(['status' => 'closed']);
    }

    /** Remind everyone of the audience without an answer yet (and their Erziehungsberechtigten) */
    public function remind(Form $form, User $by): int
    {
        $this->assertManager($by);
        if (! $form->acceptsRegistrations()) {
            throw ValidationException::withMessages(['status' => 'Die Anmeldung ist nicht offen.']);
        }
        $done = $form->registrations()->pluck('user_id')->all();

        return $this->tell($form, $this->audience($form)->reject(fn (User $u) => in_array($u->id, $done, true)), reminder: true);
    }

    public function delete(Form $form, User $by): void
    {
        $this->assertManager($by);
        app(ActivityRecorder::class)->record('deleted', Form::class, $form->id, $form->title.' ('.$form->registrations()->count().' Anmeldungen)');
        $form->delete();
    }

    /**
     * @return EloquentCollection<int, User> active Kameraden the form is meant for (App\Support\Audience: its Abteilungen,
     *                                       Funktionen and Kameraden by name, everyone if none; with Qualifikationen only their holders) who can register or be registered (reaches()).
     *                                       The Betreuer are left out: they go along, they aren't asked to register.
     */
    public function audience(Form $form): EloquentCollection
    {
        $users = Audience::users(null, collect($form->group_ids), collect($form->function_ids ?? []), collect($form->user_ids ?? []), qualifications: $form->qualifications);
        $users->loadExists('guardians');
        $helpers = $form->helpers()->pluck('users.id')->all();

        return $users->filter(fn (User $u) => ! in_array($u->id, $helpers, true) && $this->reaches($form, $u))->values();
    }

    public function isFor(Form $form, User $member): bool
    {
        return $member->is_active && $this->reaches($form, $member)
            && Audience::includes($member, collect($form->group_ids), collect($form->function_ids ?? []), collect($form->user_ids ?? []), $form->qualifications);
    }

    /**
     * Who can take part: a Kamerad with module access registers themselves. A child whose Erziehungsberechtigte
     * register it (guardian_required) needs no module access of its own – like the Kleiderkammer's Eltern part,
     * so a Jugendabteilung that excludes the module (or a blocked child) still gets its Anmeldungen to the parents.
     */
    private function reaches(Form $form, User $member): bool
    {
        if ($member->canUseModule(self::MODULE)) {
            return true;
        }

        return $form->guardian_required && app(ModuleRegistry::class)->isActive(self::MODULE)
            && (bool) ($member->getAttribute('guardians_exists') ?? $member->guardians()->exists());
    }

    /**
     * Who may open /anmeldungen and a form: Kameraden with module access, and children with Erziehungsberechtigten
     * without it (a Jugendabteilung that excludes the module) – they see their Anmeldungen and the state, the
     * parents register them. Each form still checks isFor()/its registration.
     */
    public function mayOpen(User $user): bool
    {
        if (! $user->is_active || ! app(ModuleRegistry::class)->isActive(self::MODULE)) {
            return false;
        }

        return $user->canUseModule(self::MODULE) || $user->guardians()->exists();
    }

    /** @return EloquentCollection<int, Form> open forms for this Kamerad, by deadline */
    public function openFor(User $member): EloquentCollection
    {
        return Form::where('status', 'open')->orderByRaw('deadline is null, deadline')->orderBy('starts_on')->get()
            ->filter(fn (Form $f) => $this->isFor($f, $member))->values();
    }

    /**
     * The Anmeldungen a Kamerad sees on /anmeldungen: open ones meant for them, and every one they are (or were)
     * registered for, until it is over. Children registered by their parents see theirs here too.
     *
     * @return EloquentCollection<int, Form> by start, forms without date last
     */
    public function formsFor(User $member): EloquentCollection
    {
        $today = now('Europe/Berlin')->toDateString();
        $registered = Registration::where('user_id', $member->id)->pluck('form_id')->all();

        return Form::where('status', '!=', 'draft')
            ->where(fn ($q) => $q->whereRaw('coalesce(ends_on, starts_on) >= ?', [$today])->orWhere(fn ($q) => $q->whereNull('starts_on')->where('status', 'open')))
            ->orderByRaw('starts_on is null, starts_on')->orderBy('id')->get()
            ->filter(fn (Form $f) => in_array($f->id, $registered, true) || ($f->status === 'open' && $this->isFor($f, $member)))->values();
    }

    /**
     * Anmeldungen the parents can still make for the child ("Zu erledigen" in the Eltern-Bereich): not answered
     * yet, before the Anmeldeschluss and with a place left
     *
     * @return EloquentCollection<int, Form>
     */
    public function awaitingFor(User $child): EloquentCollection
    {
        return $this->formsFor($child)->filter(fn (Form $f) => $this->stateFor($f, $child)['open'] && ! $f->isFull())->values();
    }

    /** @return EloquentCollection<int, Form> the child's other Anmeldungen: registered, withdrawn, declined, closed or full */
    public function settledFor(User $child): EloquentCollection
    {
        return $this->formsFor($child)->diff($this->awaitingFor($child))->values();
    }

    /**
     * The Kamerad's state for a form, as the list and the Kalender show it: "Von deinen Eltern angemeldet"
     * (or "Angemeldet" when they registered themselves), "Abgemeldet", "Kommt nicht", "Noch nicht angemeldet" while it
     * takes registrations, else "Nicht angemeldet"; Betreuer "Als Betreuer dabei".
     *
     * @return array{label: string, tone: string, open: bool} tone: green, amber, gray or navy; open = not registered yet and still possible
     */
    public function stateFor(Form $form, User $member, ?Registration $registration = null, ?bool $helper = null): array
    {
        $registration ??= Registration::where('form_id', $form->id)->where('user_id', $member->id)->first();
        if ($helper ?? $form->hasHelper($member)) {
            return ['label' => 'Als Betreuer dabei', 'tone' => 'navy', 'open' => false];
        }
        if ($registration?->isActive()) {
            return ['label' => $registration->guardian_id ? 'Von deinen Eltern angemeldet' : 'Angemeldet', 'tone' => 'green', 'open' => false];
        }
        if ($registration !== null) {
            return ['label' => $registration->isDeclined() ? 'Kommt nicht' : 'Abgemeldet', 'tone' => 'gray', 'open' => false];
        }

        return $form->acceptsRegistrations()
            ? ['label' => 'Noch nicht angemeldet', 'tone' => 'amber', 'open' => true]
            : ['label' => 'Nicht angemeldet', 'tone' => 'gray', 'open' => false];
    }

    /**
     * The Anmeldungen in a Kamerad's Kalender (CalendarRegistry): forms with a date that are open for them,
     * they are registered or withdrawn for, or they look after as Betreuer – each with the state.
     *
     * @return list<array<string, mixed>>
     */
    public function calendarEntries(User $member, Carbon $from, Carbon $until): array
    {
        $registrations = Registration::where('user_id', $member->id)->get()->keyBy('form_id');
        $helping = Form::whereHas('helpers', fn ($q) => $q->whereKey($member->id))->pluck('id')->all();

        return Form::where('status', '!=', 'draft')->whereNotNull('starts_on')
            ->where('starts_on', '<', $until->toDateString())
            ->whereRaw('coalesce(ends_on, starts_on) >= ?', [$from->toDateString()])
            ->orderBy('starts_on')->get()
            ->filter(fn (Form $f) => $registrations->has($f->id) || in_array($f->id, $helping, true) || ($f->status === 'open' && $this->isFor($f, $member)))
            ->map(function (Form $f) use ($member, $registrations, $helping) {
                $state = $this->stateFor($f, $member, $registrations->get($f->id), in_array($f->id, $helping, true));

                return ['title' => $f->title, 'starts_on' => $f->starts_on, 'ends_on' => $f->ends_on, 'time' => $f->start_time ? substr($f->start_time, 0, 5) : null,
                    'url' => route('anmeldungen.show', $f), 'status' => $state['label'], 'label' => 'Anmeldung', 'open' => $state['open']];
            })->values()->all();
    }

    /** The Kamerad registers themselves – unless their Erziehungsberechtigten have to (guardian_required) */
    public function maySelfRegister(Form $form, User $member): bool
    {
        return ! ($form->guardian_required && $member->guardians()->exists());
    }

    // ─── registrations ───────────────────────────────────────────────────────

    /**
     * Register $member: answers checked against the fields, all declarations accepted, signed. $guardian is
     * set when an Erziehungsberechtigte(r) registers the child in the Eltern-Bereich, $by when a Kamerad
     * registers themselves. A registration can be changed until the Anmeldeschluss (it is signed again).
     *
     * @param  array<string, mixed>  $answers
     * @param  list<string>  $consents  accepted declaration keys
     */
    public function register(Form $form, User $member, array $answers, array $consents, ?string $signature, ?string $memberSignature = null, ?Guardian $guardian = null, ?User $by = null): Registration
    {
        $this->assertMayAnswer($form, $member, $guardian);
        $existing = Registration::where('form_id', $form->id)->where('user_id', $member->id)->first();
        $this->assertPlace($form, $member);

        [$plain, $health] = $this->checkAnswers($form, $answers);

        $missing = array_diff(array_column($form->consents, 'key'), $consents);
        if ($missing !== []) {
            throw ValidationException::withMessages(['consents' => 'Bitte alle Erklärungen bestätigen.']);
        }
        $png = $form->require_signature ? SignatureImage::fromDataUrl((string) $signature, 'signature') : null;
        $memberPng = $form->require_signature && $form->member_signature && $guardian !== null
            ? SignatureImage::fromDataUrl((string) $memberSignature, 'member_signature') : null;

        $registration = DB::transaction(function () use ($form, $member, $plain, $health, $guardian, $by, $png, $memberPng) {
            // The form row is the lock: two registrations at once can't both take the last place
            Form::whereKey($form->id)->lockForUpdate()->first();
            $this->assertPlace($form, $member);

            return Registration::updateOrCreate(['form_id' => $form->id, 'user_id' => $member->id], [
                'status' => 'registered', 'answers' => $plain, 'health' => $health, 'consents' => array_column($form->consents, 'key'),
                'guardian_id' => $guardian?->id, 'submitted_by' => $by?->id, 'signer_name' => $guardian !== null ? $guardian->name : $member->name,
                'signature' => $png, 'member_signature' => $memberPng, 'signed_at' => now(), 'cancelled_at' => null,
            ]);
        });

        app(ActivityRecorder::class)->record($existing ? 'updated' : 'created', Registration::class, $registration->id,
            'Anmeldung '.$member->name.' – '.$form->title.($guardian ? ' (durch '.$guardian->name.')' : ''));

        return $registration;
    }

    /**
     * "Kommt nicht": answers an open Anmeldung without the form and a signature. It is no longer "Zu erledigen",
     * reminders leave the member out and organisers see it; until the Anmeldeschluss register() changes it.
     * Only for members without an answer – who is registered withdraws (cancel()).
     */
    public function decline(Form $form, User $member, ?Guardian $guardian = null, ?User $by = null): Registration
    {
        $this->assertMayAnswer($form, $member, $guardian);
        $name = $guardian !== null ? $guardian->name : $member->name;

        $registration = DB::transaction(function () use ($form, $member, $guardian, $by, $name) {
            // The same lock as register(): the other parent may be registering the child right now
            Form::whereKey($form->id)->lockForUpdate()->first();
            $registration = Registration::firstOrCreate(['form_id' => $form->id, 'user_id' => $member->id], [
                'status' => 'declined', 'guardian_id' => $guardian?->id, 'submitted_by' => $by?->id,
                'signer_name' => $name, 'signed_at' => now(),
            ]);
            if ($registration->isActive()) {
                throw ValidationException::withMessages(['form' => $member->name.' ist schon angemeldet. Bitte dort abmelden.']);
            }

            return $registration;
        });

        if ($registration->wasRecentlyCreated) {
            app(ActivityRecorder::class)->record('created', Registration::class, $registration->id, 'Kommt nicht: '.$member->name.' – '.$form->title.' (durch '.$name.')');
        }

        return $registration;
    }

    /** Open, meant for the member, and answered by the right person: the Kamerad or an own Erziehungsberechtigte(r) */
    private function assertMayAnswer(Form $form, User $member, ?Guardian $guardian): void
    {
        if (! $form->acceptsRegistrations()) {
            throw ValidationException::withMessages(['form' => 'Die Anmeldung ist geschlossen.']);
        }
        if (! $this->isFor($form, $member)) {
            throw ValidationException::withMessages(['form' => 'Diese Anmeldung ist nicht für '.$member->name.'.']);
        }
        if ($guardian === null && ! $this->maySelfRegister($form, $member)) {
            throw ValidationException::withMessages(['form' => 'Die Anmeldung machen deine Erziehungsberechtigten im Eltern-Bereich.']);
        }
        if ($guardian !== null && $guardian->user_id !== $member->id) {
            throw ValidationException::withMessages(['form' => 'Keine Berechtigung.']);
        }
    }

    /** A free place, or one the member already has */
    private function assertPlace(Form $form, User $member): void
    {
        $has = $form->registrations()->where('user_id', $member->id)->where('status', 'registered')->exists();
        if (! $has && $form->isFull()) {
            throw ValidationException::withMessages(['form' => 'Alle Plätze sind vergeben.']);
        }
    }

    /**
     * Withdraw a registration: the Kamerad or the Erziehungsberechtigten until the Anmeldeschluss, organisers
     * any time. Health answers go at once – nobody needs them any more.
     */
    public function cancel(Registration $registration, string $byName, bool $asManager = false): void
    {
        if (! $asManager && ! $registration->form->acceptsRegistrations()) {
            throw ValidationException::withMessages(['form' => 'Nach dem Anmeldeschluss bitte direkt bei den Organisatoren abmelden.']);
        }
        if (! $registration->isActive()) {
            return;
        }
        $registration->update(['status' => 'cancelled', 'cancelled_at' => now(), 'health' => null]);
        app(ActivityRecorder::class)->record('updated', Registration::class, $registration->id, 'Abmeldung '.$registration->user->name.' – '.$registration->form->title.' (durch '.$byName.')');
    }

    /**
     * Wipes the health answers of forms whose end lies purge_days back (daily, anmeldungen:purge-health).
     * Answers, declarations and signatures stay as the record of the consent.
     */
    public function purgeHealth(): int
    {
        $count = 0;
        Form::whereNull('health_purged_at')->get()->each(function (Form $form) use (&$count) {
            $date = $form->purgeDate();
            // Calendar days in Berlin: the dates are stored without a time zone
            if ($date === null || Carbon::now('Europe/Berlin')->toDateString() < $date->toDateString()) {
                return;
            }
            $count += Registration::where('form_id', $form->id)->whereNotNull('health')->update(['health' => null]);
            $form->update(['health_purged_at' => now()]);
            app(ActivityRecorder::class)->record('updated', Form::class, $form->id, $form->title.' – Gesundheitsangaben gelöscht');
        });

        return $count;
    }

    // ─── the Veranstaltung on the start page ─────────────────────────────────

    /**
     * Veranstaltungen whose start page tile shows today for $user: those they are registered for and –
     * with $asHelper – those they are Betreuer of, from card_days before the start until the end.
     *
     * @return EloquentCollection<int, Form> by start
     */
    public function currentFor(User $user, bool $asHelper = true): EloquentCollection
    {
        $today = now('Europe/Berlin')->toDateString();
        $registered = Registration::where('user_id', $user->id)->where('status', 'registered')->select('form_id');

        return Form::where('status', '!=', 'draft')
            ->whereNotNull('starts_on')
            ->where('starts_on', '<=', now('Europe/Berlin')->addDays(self::MAX_CARD_DAYS)->toDateString())
            ->whereRaw('coalesce(ends_on, starts_on) >= ?', [$today])
            ->where(fn ($q) => $q->whereIn('id', $registered)
                ->when($asHelper, fn ($q) => $q->orWhereHas('helpers', fn ($h) => $h->whereKey($user->id))))
            ->orderBy('starts_on')->orderBy('id')
            ->get()
            ->filter(fn (Form $form) => $form->showsCard())
            ->values();
    }

    // ─── Betreuer, Teilnehmerliste and files ──────────────────────────────────

    /** Organisers and the Betreuer of the form see its Namensliste and all its files */
    public function mayViewHelperList(Form $form, User $user): bool
    {
        return self::canManage($user) || ($user->is_active && $form->status !== 'draft' && $form->hasHelper($user));
    }

    /** The fields a user may see in the list: organisers all, Betreuer the released ones */
    public function listFieldsFor(Form $form, User $user): array
    {
        return self::canManage($user) ? $form->fields : $form->helperFields();
    }

    /** @return Collection<int, Registration> the registered participants, by name */
    public function participants(Form $form): Collection
    {
        return $form->registrations()->where('status', 'registered')->with(['user', 'form'])->get()
            ->sortBy(fn (Registration $r) => $r->user->name)->values();
    }

    /** A file: organisers and Betreuer always; participants (registered) when it is meant for them */
    public function mayViewFile(FormFile $file, User $user): bool
    {
        $form = $file->form;
        if ($this->mayViewHelperList($form, $user)) {
            return true;
        }

        return $file->for_participants && $form->status !== 'draft' && $this->isRegistered($form, $user);
    }

    public function isRegistered(Form $form, User $member): bool
    {
        return Registration::where('form_id', $form->id)->where('user_id', $member->id)->where('status', 'registered')->exists();
    }

    /** @return EloquentCollection<int, FormFile> the files $user sees at the form: all for organisers and Betreuer, registered participants theirs */
    public function filesFor(Form $form, User $user): EloquentCollection
    {
        if ($this->mayViewHelperList($form, $user)) {
            return $form->files()->orderBy('filename')->get();
        }
        if ($form->status === 'draft' || ! $this->isRegistered($form, $user)) {
            return new EloquentCollection;
        }

        return $form->files()->where('for_participants', true)->orderBy('filename')->get();
    }

    /** Upload a file (Infomappe, packing list …) to the form; PDF, Office files and pictures up to 10 MB */
    public function addFile(Form $form, UploadedFile $file, bool $forParticipants, User $by): FormFile
    {
        $this->assertManager($by);
        // The browser's name is untrusted text: keep it valid UTF-8 for the database, the page and JSON
        $name = mb_substr(trim(mb_scrub($file->getClientOriginalName(), 'UTF-8')), 0, 200);
        $extension = mb_strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, FileResponse::allowedExtensions(), true) || $file->getSize() > FormFile::MAX_KB * 1024) {
            throw ValidationException::withMessages(['upload' => 'Bitte PDF, Office-Datei oder Bild bis 10 MB.']);
        }
        // FileResponse serves by the name's extension, so it must be the one checked here
        if (mb_strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== $extension || ! preg_match('/^[\p{L}\p{N}]/u', $name)) {
            $name = 'Datei.'.$extension;
        }

        return $form->files()->create([
            'filename' => $name, 'mime' => mb_substr($file->getMimeType() ?: 'application/octet-stream', 0, 120),
            'size' => (int) $file->getSize(), 'data' => base64_encode((string) file_get_contents($file->getRealPath())),
            'for_participants' => $forParticipants, 'uploaded_by' => $by->id,
        ]);
    }

    public function setFileForParticipants(FormFile $file, bool $forParticipants, User $by): void
    {
        $this->assertManager($by);
        $file->update(['for_participants' => $forParticipants]);
    }

    public function deleteFile(FormFile $file, User $by): void
    {
        $this->assertManager($by);
        $file->delete();
    }

    /**
     * "Teilnehmerliste senden": the list with the fields released for the Betreuer goes as PDF to the Betreuer
     * and to free addresses (e.g. an authority that asks for it). The PDF is made for the mail and not
     * stored; who sent it when to whom is kept in an_list_sends and the activity log.
     *
     * @return list<string> the recipients
     */
    public function sendList(Form $form, User $by, bool $toHelpers, string $addresses = ''): array
    {
        $this->assertManager($by);
        $free = $this->parseAddresses($addresses);
        $helpers = $toHelpers ? $form->helpers()->where('is_active', true)->whereNotNull('email')->orderBy('name')->get() : collect();
        if ($free === [] && $helpers->isEmpty()) {
            throw ValidationException::withMessages(['sendTo' => $toHelpers ? 'Es ist kein Betreuer mit E-Mail-Adresse eingetragen; bitte eine Adresse angeben.' : 'Bitte mindestens eine Adresse angeben.']);
        }
        $key = 'anmeldungen-list:'.$form->id;
        if (RateLimiter::tooManyAttempts($key, self::SENDS_PER_HOUR)) {
            throw ValidationException::withMessages(['sendTo' => 'Die Liste wurde in der letzten Stunde oft verschickt. Bitte später noch einmal.']);
        }
        RateLimiter::hit($key, 3600);

        $participants = $this->participants($form);
        $notification = new ParticipantListNotification($form, $this->listPdf($form, $participants), $by->name, $participants->count());

        $recipients = [];
        foreach ($helpers as $helper) {
            $this->notify($helper, $notification);
            $recipients[] = $helper->name.' <'.$helper->email.'>';
        }
        foreach ($free as $address) {
            $this->notify(Notifier::route('mail', $address), $notification);
            $recipients[] = $address;
        }

        ListSend::create(['form_id' => $form->id, 'sent_by' => $by->id, 'sent_by_name' => $by->name, 'recipients' => $recipients,
            'participants' => $participants->count(), 'sent_at' => now()]);
        app(ActivityRecorder::class)->record('exported', Form::class, $form->id, $form->title.' – Teilnehmerliste an '.implode(', ', $recipients).' verschickt');

        return $recipients;
    }

    /** The PDF of the Teilnehmerliste with the fields released for the Betreuer (what the Betreuer print, as A4 landscape) */
    public function listPdf(Form $form, ?Collection $participants = null): string
    {
        return Pdf::loadView('anmeldungen::pdf.participants', [
            'form' => $form,
            'fields' => $form->helperFields(),
            'registrations' => $participants ?? $this->participants($form),
            'helpers' => $form->helpers()->orderBy('name')->get(),
        ])->setPaper('a4', 'landscape')->output();
    }

    /**
     * @return list<string> lower-case addresses, separated by comma, semicolon, space or line
     */
    private function parseAddresses(string $addresses): array
    {
        $list = array_values(array_unique(array_filter(array_map(fn ($a) => mb_strtolower(trim($a)), preg_split('/[\s,;]+/', $addresses) ?: []))));
        if (count($list) > self::MAX_ADDRESSES) {
            throw ValidationException::withMessages(['sendTo' => 'Bitte höchstens '.self::MAX_ADDRESSES.' Adressen angeben.']);
        }
        foreach ($list as $address) {
            if (mb_strlen($address) > 255 || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                throw ValidationException::withMessages(['sendTo' => '„'.$address.'“ ist keine gültige E-Mail-Adresse.']);
            }
        }

        return $list;
    }

    // ─── helpers ─────────────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $answers
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} plain and health answers
     */
    private function checkAnswers(Form $form, array $answers): array
    {
        $plain = [];
        $health = [];
        $errors = [];
        foreach ($form->fields as $f) {
            $value = $answers[$f['key']] ?? null;
            $value = is_string($value) ? trim($value) : $value;
            if ($f['type'] === 'yesno') {
                $value = $value === null || $value === '' ? null : in_array($value, [true, 1, '1', 'ja', 'yes'], true);
            } elseif ($f['type'] === 'choice' && $value !== null && $value !== '' && ! in_array($value, $f['options'], true)) {
                $errors['answers.'.$f['key']] = '„'.$f['label'].'“: Bitte eine der Antworten wählen.';
            } elseif ($f['type'] === 'date' && filled($value)) {
                try {
                    $value = Carbon::parse((string) $value)->toDateString();
                } catch (Throwable) {
                    $errors['answers.'.$f['key']] = '„'.$f['label'].'“: Bitte ein Datum angeben.';
                }
            } elseif (is_string($value)) {
                $value = mb_substr($value, 0, $f['type'] === 'textarea' ? 2000 : 300);
            }
            if ($f['required'] && ($value === null || $value === '')) {
                $errors['answers.'.$f['key']] = '„'.$f['label'].'“ fehlt.';
            }
            if ($f['health']) {
                $health[$f['key']] = $value;
            } else {
                $plain[$f['key']] = $value;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [$plain, $health];
    }

    /** Kameraden get bell and mail, their Erziehungsberechtigten a mail leading to the Eltern-Bereich */
    private function tell(Form $form, $members, bool $reminder = false): int
    {
        $sent = 0;
        foreach ($members as $member) {
            if ($this->maySelfRegister($form, $member)) {
                $this->notify($member, new FormOpenedNotification($form, $reminder));
                $sent++;
            }
            foreach ($member->guardians as $guardian) {
                $this->notify($guardian, new GuardianFormNotification($form, $member, $reminder));
                $sent++;
            }
        }

        return $sent;
    }

    /** A mail error never stops the action */
    private function notify(object $notifiable, Notification $notification): void
    {
        try {
            $notifiable->notify($notification);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function assertManager(User $by): void
    {
        if (! self::canManage($by)) {
            throw ValidationException::withMessages(['form' => 'Das dürfen nur Organisatoren.']);
        }
    }
}
