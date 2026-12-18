<?php

namespace Modules\Warnungen\src\Services;

use App\Models\Setting;
use App\Models\User;
use App\Services\ModuleRegistry;
use App\Support\Audience;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Warnungen\src\Models\Warning;
use Modules\Warnungen\src\Notifications\SourceFailedNotification;
use Modules\Warnungen\src\Notifications\WarningNotification;
use Modules\Warnungen\src\Sources\DwdSource;
use Modules\Warnungen\src\Sources\NinaSource;
use Modules\Warnungen\src\Sources\OdlSource;
use Throwable;

/**
 * Owns the Warnungen: the settings (Admin → Warnungen), the scan of the enabled sources every few
 * minutes (warnungen:scan), the rows in wn_warnings and telling the Kameraden. A warning is told once;
 * again only when its level rises. A source that fails for FAILURE_MINUTES is reported to the admins once.
 */
class WarningService
{
    public const SETTINGS = 'warnungen.settings';

    public const STATUS = 'warnungen.status';

    /** The DWD level from which the Kameraden see a warning: by default 3 (Unwetter), the admin chooses */
    public const DWD_LEVELS = [1, 2, 3, 4];

    /** Who gets bell and push */
    public const PUSH_MODES = ['all' => 'Alle Kameraden mit Zugang zum Modul', 'functions' => 'Nur die gewählten Funktionen', 'none' => 'Niemand (nur Startseite und Monitor)'];

    /** Mail from this level on; 0 = never */
    public const MAIL_LEVELS = [0 => 'Nie', 3 => 'Ab Stufe 3 (Gefahr / Unwetter)', 4 => 'Nur Stufe 4 (extreme Gefahr)'];

    /** A source failing this long is reported to the admins */
    public const FAILURE_MINUTES = 60;

    /** Within this time the same warning again (an update with a new id) is not told twice */
    public const REPEAT_HOURS = 12;

    /** The ODL row is level 3 (shown like "Gefahr") */
    public const ODL_LEVEL = 3;

    public const DEFAULTS = [
        'nina' => false, 'nina_ars' => '', 'nina_min_level' => 2,
        'dwd' => false, 'dwd_warncell' => '', 'dwd_min_level' => 3,
        'odl' => false, 'odl_kenn' => '', 'odl_threshold' => null,
        'push' => 'all', 'function_ids' => [], 'mail_level' => 4,
    ];

    public function __construct(private readonly NinaSource $nina, private readonly DwdSource $dwd, private readonly OdlSource $odl) {}

    // ─── settings ────────────────────────────────────────────────────────────

    /**
     * @return array{nina: bool, nina_ars: string, nina_min_level: int, dwd: bool, dwd_warncell: string, dwd_min_level: int, odl: bool, odl_kenn: string, odl_threshold: ?float, push: string, function_ids: list<int>, mail_level: int}
     */
    public static function settings(): array
    {
        $stored = json_decode((string) Setting::get(self::SETTINGS, ''), true);
        $s = array_merge(self::DEFAULTS, is_array($stored) ? $stored : []);

        return [
            'nina' => (bool) $s['nina'],
            'nina_ars' => preg_match('/^\d{12}$/', (string) $s['nina_ars']) ? (string) $s['nina_ars'] : '',
            'nina_min_level' => in_array((int) $s['nina_min_level'], [1, 2, 3, 4], true) ? (int) $s['nina_min_level'] : 2,
            'dwd' => (bool) $s['dwd'],
            'dwd_warncell' => preg_match('/^\d{9}$/', (string) $s['dwd_warncell']) ? (string) $s['dwd_warncell'] : '',
            'dwd_min_level' => in_array((int) $s['dwd_min_level'], self::DWD_LEVELS, true) ? (int) $s['dwd_min_level'] : 3,
            'odl' => (bool) $s['odl'],
            'odl_kenn' => preg_match('/^\d{9}$/', (string) $s['odl_kenn']) ? (string) $s['odl_kenn'] : '',
            'odl_threshold' => is_numeric($s['odl_threshold']) && (float) $s['odl_threshold'] > 0 ? (float) $s['odl_threshold'] : null,
            'push' => array_key_exists((string) $s['push'], self::PUSH_MODES) ? (string) $s['push'] : 'all',
            'function_ids' => array_values(array_map('intval', array_filter(is_array($s['function_ids']) ? $s['function_ids'] : [], 'is_numeric'))),
            'mail_level' => array_key_exists((int) $s['mail_level'], self::MAIL_LEVELS) ? (int) $s['mail_level'] : 4,
        ];
    }

    /**
     * Stores the settings after checking every value; a source can only be on with its key.
     *
     * @param  array<string, mixed>  $values
     */
    public static function saveSettings(array $values): void
    {
        $s = array_merge(self::settings(), $values);
        $s['nina_ars'] = self::normalizeArs((string) $s['nina_ars']);
        $s['dwd_warncell'] = preg_replace('/\D/', '', (string) $s['dwd_warncell']);
        $s['odl_kenn'] = preg_replace('/\D/', '', (string) $s['odl_kenn']);
        $s['odl_threshold'] = $s['odl_threshold'] === null || $s['odl_threshold'] === '' ? null : str_replace(',', '.', (string) $s['odl_threshold']);

        $errors = array_filter([
            'nina_ars' => $s['nina_ars'] !== '' && ! preg_match('/^\d{12}$/', $s['nina_ars']) ? 'Bitte den Regionalschlüssel (12 Ziffern) oder den Kreisschlüssel (5 Ziffern) angeben.' : null,
            'dwd_warncell' => $s['dwd_warncell'] !== '' && ! preg_match('/^\d{9}$/', $s['dwd_warncell']) ? 'Die Warnzellen-ID hat 9 Ziffern.' : null,
            'odl_kenn' => $s['odl_kenn'] !== '' && ! preg_match('/^\d{9}$/', $s['odl_kenn']) ? 'Die Kennung der Messstelle hat 9 Ziffern.' : null,
            'odl_threshold' => $s['odl_threshold'] !== null && (! is_numeric($s['odl_threshold']) || (float) $s['odl_threshold'] <= 0 || (float) $s['odl_threshold'] > 100) ? 'Bitte einen Wert in µSv/h angeben, z. B. 0,3.' : null,
        ]);
        if ($s['nina'] && $s['nina_ars'] === '') {
            $errors['nina_ars'] = 'Ohne Regionalschlüssel kann NINA nicht abgefragt werden.';
        }
        if ($s['dwd'] && $s['dwd_warncell'] === '') {
            $errors['dwd_warncell'] = 'Ohne Warnzellen-ID kann der DWD nicht abgefragt werden.';
        }
        if ($s['odl'] && ($s['odl_kenn'] === '' || $s['odl_threshold'] === null)) {
            $errors['odl_kenn'] = 'Für die Messstelle braucht es Kennung und Schwellwert.';
        }
        if (! in_array((int) $s['nina_min_level'], [1, 2, 3, 4], true) || ! in_array((int) $s['dwd_min_level'], self::DWD_LEVELS, true)
            || ! array_key_exists((string) $s['push'], self::PUSH_MODES) || ! array_key_exists((int) $s['mail_level'], self::MAIL_LEVELS)) {
            throw new InvalidArgumentException('Unknown setting');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        Setting::set(self::SETTINGS, json_encode([
            'nina' => (bool) $s['nina'], 'nina_ars' => $s['nina_ars'], 'nina_min_level' => (int) $s['nina_min_level'],
            'dwd' => (bool) $s['dwd'], 'dwd_warncell' => $s['dwd_warncell'], 'dwd_min_level' => (int) $s['dwd_min_level'],
            'odl' => (bool) $s['odl'], 'odl_kenn' => $s['odl_kenn'], 'odl_threshold' => $s['odl_threshold'] === null ? null : round((float) $s['odl_threshold'], 3),
            'push' => (string) $s['push'], 'function_ids' => array_values(array_unique(array_map('intval', (array) $s['function_ids']))), 'mail_level' => (int) $s['mail_level'],
        ]));

        // A source switched off: its warnings end now
        foreach (['nina', 'dwd', 'odl'] as $source) {
            if (! $s[$source]) {
                Warning::where('source', $source)->whereNull('ended_at')->update(['ended_at' => now()]);
            }
        }
    }

    /** "01234" or "012340000000" (or an AGS with more digits) → the Kreis level NINA knows, "012340000000" */
    public static function normalizeArs(string $value): string
    {
        $digits = (string) preg_replace('/\D/', '', $value);

        return strlen($digits) >= 5 && strlen($digits) <= 12 ? substr($digits, 0, 5).'0000000' : $digits;
    }

    /** @return list<string> the sources switched on with what they need */
    public static function enabledSources(): array
    {
        $s = self::settings();

        return array_values(array_filter([
            $s['nina'] && $s['nina_ars'] !== '' ? 'nina' : null,
            $s['dwd'] && $s['dwd_warncell'] !== '' ? 'dwd' : null,
            $s['odl'] && $s['odl_kenn'] !== '' && $s['odl_threshold'] !== null ? 'odl' : null,
        ]));
    }

    public static function canManage(User $user): bool
    {
        return $user->is_admin && $user->is_active;
    }

    // ─── status of the sources ───────────────────────────────────────────────

    /** @return array<string, array{ok_at: ?string, error_at: ?string, error: ?string, failing_since: ?string, alerted_at: ?string, value: ?string}> */
    public static function status(): array
    {
        $stored = json_decode((string) Setting::get(self::STATUS, ''), true);
        $stored = is_array($stored) ? $stored : [];

        return collect(Warning::SOURCES)->mapWithKeys(fn ($label, $source) => [$source => array_merge(
            ['ok_at' => null, 'error_at' => null, 'error' => null, 'failing_since' => null, 'alerted_at' => null, 'value' => null],
            is_array($stored[$source] ?? null) ? $stored[$source] : [],
        )])->all();
    }

    /** @param  array<string, ?string>  $values */
    private static function setStatus(string $source, array $values): void
    {
        $status = self::status();
        $status[$source] = array_merge($status[$source], $values);
        Setting::set(self::STATUS, json_encode($status));
    }

    // ─── scan ────────────────────────────────────────────────────────────────

    /**
     * Asks every enabled source once. A failing source keeps its warnings as they are.
     *
     * @return array<string, string> per source what happened, for the admin page and the command
     */
    public function scan(): array
    {
        $s = self::settings();
        $result = [];

        foreach (self::enabledSources() as $source) {
            try {
                $result[$source] = match ($source) {
                    'nina' => $this->syncList('nina', $this->classify('nina', $this->nina->fetch($s['nina_ars']), $s)),
                    'dwd' => $this->syncList('dwd', $this->classify('dwd', $this->dwd->fetch($s['dwd_warncell']), $s)),
                    'odl' => $this->syncOdl($this->odl->fetch($s['odl_kenn']), (float) $s['odl_threshold']),
                };
                self::setStatus($source, ['ok_at' => now()->toIso8601String(), 'failing_since' => null, 'alerted_at' => null]);
            } catch (Throwable $e) {
                $result[$source] = 'Fehler: '.$e->getMessage();
                $this->failed($source, $e->getMessage());
            }
        }

        return $result;
    }

    /**
     * Every message is kept; hidden_reason says why the Kameraden don't see one: below the chosen level
     * (the DWD level for weather warnings, also those coming through NINA), DWD advance information, or
     * NINA's copy of a DWD warning while the DWD is asked directly (it would come twice).
     *
     * @param  list<array<string, mixed>>  $warnings
     * @param  array<string, mixed>  $s
     * @return list<array<string, mixed>>
     */
    private function classify(string $source, array $warnings, array $s): array
    {
        return array_map(function (array $w) use ($source, $s) {
            $isDwd = $source === 'dwd' || $w['provider'] === 'DWD' || str_starts_with((string) $w['external_id'], 'dwd');
            $w['hidden_reason'] = match (true) {
                $source === 'nina' && $isDwd && $s['dwd'] && $s['dwd_warncell'] !== '' => 'duplicate',
                (bool) ($w['advance'] ?? false) => 'advance',
                $w['level'] < ($isDwd ? $s['dwd_min_level'] : $s['nina_min_level']) => 'level',
                default => null,
            };

            return $w;
        }, $warnings);
    }

    /**
     * The source's current list → wn_warnings: new ones are created and told, changed ones updated,
     * missing or cancelled ones end.
     *
     * @param  list<array<string, mixed>>  $items
     */
    public function syncList(string $source, array $items): string
    {
        $seen = [];
        $new = 0;

        foreach ($items as $item) {
            $id = (string) $item['external_id'];
            $existing = Warning::where('source', $source)->where('external_id', $id)->first();

            if ($item['cancel']) {
                $existing?->ended_at === null && $existing->update(['ended_at' => now()]);

                continue;
            }
            $seen[] = $id;

            $values = [
                'provider' => $item['provider'],
                'level' => max(1, min(4, (int) $item['level'])),
                'hidden_reason' => $item['hidden_reason'] ?? null,
                'title' => (string) $item['title'],
                'description' => $item['description'],
                'instruction' => $item['instruction'],
                'area' => $item['area'],
                'starts_at' => self::time($item['starts_at']),
                'expires_at' => self::time($item['expires_at']),
            ];

            if ($existing === null) {
                $warning = Warning::create([...$values, 'source' => $source, 'external_id' => $id]);
                $new++;
            } else {
                $existing->fill([...$values, 'ended_at' => null])->save();
                $warning = $existing;
            }

            if ($warning->isCurrent() && $warning->isShown()) {
                $this->tell($warning);
            }
        }

        $ended = Warning::where('source', $source)->whereNull('ended_at')->whereNotIn('external_id', $seen ?: [''])->update(['ended_at' => now(), 'updated_at' => now()]);

        return count($seen).' aktuell, '.$new.' neu, '.$ended.' beendet';
    }

    /**
     * One hourly value of the Messstelle: over the threshold opens a warning (or updates its value),
     * at or below it ends the open one.
     *
     * @param  array{kenn: string, name: string, value: float, unit: string, measured_at: ?string}  $reading
     */
    public function syncOdl(array $reading, float $threshold): string
    {
        $value = self::number($reading['value']).' '.$reading['unit'];
        self::setStatus('odl', ['value' => $value.' ('.$reading['name'].')']);

        $open = Warning::where('source', 'odl')->whereNull('ended_at')->first();
        if ($reading['value'] <= $threshold) {
            $open?->update(['ended_at' => now()]);

            return 'Messwert '.$value.', unter der Schwelle';
        }

        $measured = self::time($reading['measured_at']);
        $description = 'Die Messstelle '.$reading['name'].' meldet '.$value.($measured ? ' (Stunde bis '.$measured->timezone('Europe/Berlin')->format('d.m.Y H:i').' Uhr)' : '')
            .'. Eingestellte Schwelle: '.self::number($threshold).' '.$reading['unit'].'. Regen kann den Wert für kurze Zeit erhöhen.';

        if ($open !== null) {
            // The value changes every hour: no entry in the activity log for that
            DB::table('wn_warnings')->where('id', $open->id)->update(['description' => $description, 'updated_at' => now()]);

            return 'Messwert '.$value.', über der Schwelle';
        }

        $warning = Warning::create([
            'source' => 'odl',
            'external_id' => 'odl.'.$reading['kenn'].'.'.now()->format('YmdHis'),
            'provider' => 'BfS',
            'level' => self::ODL_LEVEL,
            'title' => 'Erhöhte Ortsdosisleistung an der Messstelle '.$reading['name'],
            'description' => $description,
            'instruction' => 'Den Wert auf odlinfo.bfs.de prüfen und die Lage mit der Leitstelle abklären.',
            'area' => $reading['name'],
            'starts_at' => $measured ?? now(),
        ]);
        $this->tell($warning);

        return 'Messwert '.$value.', über der Schwelle – Warnung erstellt';
    }

    private function failed(string $source, string $message): void
    {
        $status = self::status()[$source];
        $since = $status['failing_since'] ?? now()->toIso8601String();
        self::setStatus($source, ['error_at' => now()->toIso8601String(), 'error' => mb_substr($message, 0, 300), 'failing_since' => $since]);

        if ($status['alerted_at'] === null && Carbon::parse($since)->lte(now()->subMinutes(self::FAILURE_MINUTES))) {
            self::setStatus($source, ['alerted_at' => now()->toIso8601String()]);
            foreach (User::active()->where('is_admin', true)->get() as $admin) {
                self::send($admin, (new SourceFailedNotification(Warning::SOURCES[$source], $message))->onlyVia(['database']));
            }
        }
    }

    // ─── telling the Kameraden ───────────────────────────────────────────────

    /**
     * Bell and push (and mail from the chosen level) to the recipients, once per warning; again only
     * when the level rises. The same title of the same source told within REPEAT_HOURS (an update
     * with a new id) is not told again.
     */
    public function tell(Warning $warning): void
    {
        if (! $warning->isShown() || $warning->notified_level !== null && $warning->level <= $warning->notified_level) {
            return;
        }

        $raised = $warning->notified_level !== null;
        $repeat = ! $raised && Warning::where('id', '!=', $warning->id)->where('title', $warning->title)
            ->where('notified_level', '>=', $warning->level)->where('updated_at', '>=', now()->subHours(self::REPEAT_HOURS))->exists();

        // Claimed first, so a second scan running at the same time tells nobody twice
        $claimed = Warning::where('id', $warning->id)
            ->where(fn ($q) => $q->whereNull('notified_level')->orWhere('notified_level', '<', $warning->level))
            ->update(['notified_level' => $warning->level]);
        $warning->notified_level = $warning->level;
        if ($claimed === 0 || $repeat) {
            return;
        }

        $s = self::settings();
        $mail = $s['mail_level'] > 0 && $warning->level >= $s['mail_level'];
        foreach ($this->recipients() as $user) {
            self::send($user, (new WarningNotification($warning, $raised))->onlyVia($mail ? ['mail', 'database'] : ['database']));
        }
    }

    /** @return Collection<int, User> who gets bell and push: by the setting, without those who switched it off */
    public function recipients(): Collection
    {
        $s = self::settings();
        $users = match ($s['push']) {
            'all' => Audience::users('warnungen', collect(), collect(), collect()),
            'functions' => $s['function_ids'] === [] ? new Collection : Audience::users('warnungen', collect(), collect($s['function_ids']), collect()),
            default => new Collection,
        };
        $optedOut = DB::table('wn_opt_outs')->pluck('user_id')->map(fn ($id) => (int) $id)->all();

        return $users->reject(fn (User $u) => in_array($u->id, $optedOut, true))->values();
    }

    /** Whether the Kamerad gets bell and push for warnings (by the setting and their own choice) */
    public static function notifies(User $user): bool
    {
        return ! DB::table('wn_opt_outs')->where('user_id', $user->id)->exists();
    }

    /** The Kamerad's own choice on /warnungen: off = no bell, push or mail for warnings */
    public static function setNotifies(User $user, bool $on): void
    {
        if ($on) {
            DB::table('wn_opt_outs')->where('user_id', $user->id)->delete();
        } else {
            DB::table('wn_opt_outs')->insertOrIgnore(['user_id' => $user->id, 'created_at' => now()]);
        }
    }

    /** Whether the setting reaches this Kamerad at all (all, or one of the chosen Funktionen) */
    public static function inPushAudience(User $user): bool
    {
        $s = self::settings();

        return match ($s['push']) {
            'all' => true,
            'functions' => $s['function_ids'] !== [] && Audience::includes($user, collect(), collect($s['function_ids']), collect()),
            default => false,
        };
    }

    /** A failed mail or push never stops the scan */
    private static function send(User $user, object $notification): void
    {
        try {
            $user->notify($notification);
        } catch (Throwable $e) {
            report($e);
        }
    }

    // ─── reading ─────────────────────────────────────────────────────────────

    /** @return Collection<int, Warning> the current warnings the Kameraden see, the highest level first */
    public static function current(): Collection
    {
        return Warning::current()->shown()->orderByDesc('level')->orderByDesc('starts_at')->orderByDesc('id')->get();
    }

    /** @return Collection<int, Warning> warnings of the last 30 days that are over (shown ones) */
    public static function recent(): Collection
    {
        return Warning::query()->shown()
            ->where(fn ($q) => $q->whereNotNull('ended_at')->orWhere('expires_at', '<=', now()))
            ->where('created_at', '>=', now()->subDays(30))
            ->latest('id')->limit(50)->get();
    }

    /**
     * Admin only: every message the sources sent within the last days (also below the levels and
     * advance information), the newest first, with why the Kameraden don't see it
     *
     * @return Collection<int, Warning>
     */
    public static function log(int $days = 7, int $limit = 200): Collection
    {
        return Warning::query()
            ->where(fn ($q) => $q->where('updated_at', '>=', now()->subDays($days))->orWhere(fn ($c) => $c->current()))
            ->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get();
    }

    public static function moduleActive(): bool
    {
        return app(ModuleRegistry::class)->isActive('warnungen');
    }

    private static function time(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            return Carbon::parse($value)->utc();
        } catch (Throwable) {
            return null;
        }
    }

    /** 0.123 → "0,123" */
    public static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, ',', ''), '0'), ',');
    }
}
