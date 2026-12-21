<?php

namespace Modules\Kalender\src\Services;

use App\Models\DressCode;
use App\Models\Group;
use App\Models\MemberFunction;
use App\Models\Place;
use App\Models\Setting;
use App\Models\User;
use App\Services\ScheduleImportRegistry;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Kalender\src\Models\Event;
use Modules\Kalender\src\Models\EventType;
use Modules\Kalender\src\Models\ScheduleImport;
use Modules\Kalender\src\Models\ScheduleImportRow;
use Modules\Kalender\src\Support\ScheduleReader;
use Throwable;

/**
 * Dienstplan import for the Terminverwalter: upload → draft rows with a status each (neu, schon vorhanden,
 * doppelt in der Datei, vergangen, Fehler) → check and correct → "Übernehmen" creates Kalender Termine and,
 * through the core ScheduleImportRegistry, e.g. Übungsdienste – without mail, bell or push. What a Dienst
 * name, a Teilnehmer text or an Anzug stands for is chosen once per value and remembered for next year
 * (setting MAPPINGS_SETTING). An applied import can be taken back as long as nobody worked on its Termine.
 */
class ScheduleImportService
{
    public const MAPPINGS_SETTING = 'kalender.import_mappings';

    /** Length of a Termin without end time, like a Übungsdienst */
    public const DEFAULT_MINUTES = 120;

    /** Drafts nobody applied are deleted after this many days */
    public const DRAFT_DAYS = 30;

    /**
     * Chosen as Zielgruppe: really everyone. Nothing chosen is not "alle" but undecided – a row without a
     * Zielgruppe can't be taken over, so a plan of the Jugendfeuerwehr never ends up with the whole Wehr.
     */
    public const ALL = 'all';

    /** Shown in the Termin when the plan gives no time */
    public const NO_TIME_NOTE = 'Uhrzeit folgt.';

    public function __construct(private ScheduleReader $reader) {}

    // ─── upload ──────────────────────────────────────────────────────────────

    public function upload(User $by, UploadedFile $file): ScheduleImport
    {
        $this->assertMay($by);
        $read = $this->reader->read((string) $file->getRealPath(), $file->getClientOriginalExtension());
        if ($read['rows'] === []) {
            throw ValidationException::withMessages(['file' => 'In der Datei wurden keine Termine gefunden. Gebraucht wird eine Tabelle mit einer Spalte „Datum“ und einer Spalte „Dienst“ (oder „Termin“).']);
        }
        ScheduleImport::where('status', 'draft')->where('created_at', '<', now()->subDays(self::DRAFT_DAYS))->delete();

        $import = DB::transaction(function () use ($by, $file, $read) {
            $import = ScheduleImport::create([
                'filename' => mb_substr($file->getClientOriginalName(), 0, 200), 'status' => 'draft', 'created_by' => $by->id, 'sheets' => $read['sheets'],
            ]);
            $now = now();
            foreach (array_chunk($read['rows'], 200) as $chunk) {
                ScheduleImportRow::query()->insert(array_map(fn (array $row) => [
                    ...collect($row)->only(['sheet', 'line', 'date', 'end_date', 'start', 'end', 'title', 'details', 'location', 'dress', 'audience', 'organizer', 'note'])->all(),
                    'import_id' => $import->id, 'include' => true, 'status' => 'new', 'created_at' => $now, 'updated_at' => $now,
                ], $chunk));
            }

            return $import;
        });
        $import->update(['mappings' => $this->guessMappings($import, $by)]);
        $this->check($import, $by, initial: true);

        return $import;
    }

    // ─── mappings ────────────────────────────────────────────────────────────

    public static function norm(?string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $value) ?? ''));
    }

    /**
     * What each row can become: Kalender Termin of a Terminart ("type:dienst") or a target of the
     * registry the user may use ("target:uebungsdienste").
     *
     * @return array<string, string>
     */
    public function targetOptions(User $user): array
    {
        $options = [];
        foreach (app(ScheduleImportRegistry::class)->targets($user) as $key => $label) {
            $options['target:'.$key] = $label;
        }
        foreach (Event::types() as $key => $label) {
            $options['type:'.$key] = 'Termin: '.$label;
        }

        return $options;
    }

    /** @return array{title: array<string, string>, audience: array<string, list<string>>, dress: array<string, list<int>>} */
    private function guessMappings(ScheduleImport $import, User $by): array
    {
        $stored = $this->stored();
        $options = $this->targetOptions($by);
        $rows = $import->rows()->get(['title', 'audience', 'dress']);
        $mappings = ['title' => [], 'audience' => [], 'dress' => []];

        foreach ($rows->pluck('title')->filter()->map(fn ($v) => self::norm($v))->unique() as $title) {
            $known = $stored['title'][$title] ?? null;
            $mappings['title'][$title] = $known && isset($options[$known]) ? $known : $this->guessTarget($title, $options);
        }
        $groups = Group::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [self::norm($name) => 'g:'.$id]);
        $functions = MemberFunction::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [self::norm($name) => 'f:'.$id]);
        // Rows without Teilnehmer share the value '' and need a Zielgruppe too
        foreach ($rows->pluck('audience')->map(fn ($v) => self::norm($v))->unique() as $audience) {
            $mappings['audience'][$audience] = array_key_exists($audience, $stored['audience'])
                ? $this->validAudience($stored['audience'][$audience])
                : collect(preg_split('/\s*(?:\+|,|\/|&|;|\bund\b)\s*/u', $audience) ?: [])
                    ->map(fn ($token) => trim($token, " .()\t"))
                    ->map(fn ($token) => $groups[$token] ?? $functions[$token] ?? null)
                    ->filter()->unique()->values()->all();
        }
        $dressCodes = DressCode::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [self::norm($name) => (int) $id]);
        foreach ($rows->pluck('dress')->filter()->map(fn ($v) => self::norm($v))->unique() as $dress) {
            $mappings['dress'][$dress] = array_key_exists($dress, $stored['dress'])
                ? array_values(array_intersect(array_map('intval', $stored['dress'][$dress]), $dressCodes->all()))
                : (isset($dressCodes[$dress]) ? [$dressCodes[$dress]] : []);
        }

        return $mappings;
    }

    /** @param  array<string, string>  $options */
    private function guessTarget(string $title, array $options): string
    {
        // "Kein Übungsdienst", "Ferien", "Dienst fällt aus": a note in the Kalender, never a Dienst
        if (preg_match('/^(?:kein|keine)\b|\bferien\b|fällt aus|entfällt/u', $title) && isset($options['type:sonstiges'])) {
            return 'type:sonstiges';
        }
        if (str_contains($title, 'übungsdienst') && isset($options['target:uebungsdienste'])) {
            return 'target:uebungsdienste';
        }
        foreach (EventType::labels() as $key => $label) {
            if (self::norm($label) === $title && isset($options['type:'.$key])) {
                return 'type:'.$key;
            }
        }
        $byWord = [
            'uebung' => '/übung|ausbildung|lehrgang|sonderdienst|einweisung|unterweisung|schulung|training/u',
            'dienst' => '/versammlung|sitzung|treffen|besprechung|dienst/u',
        ];
        foreach ($byWord as $key => $pattern) {
            if (preg_match($pattern, $title) && isset($options['type:'.$key])) {
                return 'type:'.$key;
            }
        }

        return isset($options['type:veranstaltung']) ? 'type:veranstaltung' : (string) (collect(array_keys($options))->first(fn ($k) => str_starts_with($k, 'type:')) ?? 'type:sonstiges');
    }

    /**
     * @param  array<mixed>  $values
     * @return list<string>
     */
    private function validAudience(array $values): array
    {
        $values = array_map('strval', $values);
        if (in_array(self::ALL, $values, true)) {
            return [self::ALL];
        }
        $groups = Group::pluck('id')->map(fn ($id) => 'g:'.$id);
        $functions = MemberFunction::pluck('id')->map(fn ($id) => 'f:'.$id);

        return array_values(array_intersect($values, [...$groups, ...$functions]));
    }

    /** @return array{title: array<string, string>, audience: array<string, list<string>>, dress: array<string, list<int>>} */
    private function stored(): array
    {
        $stored = json_decode((string) Setting::get(self::MAPPINGS_SETTING, ''), true);

        return [
            'title' => is_array($stored['title'] ?? null) ? $stored['title'] : [],
            'audience' => is_array($stored['audience'] ?? null) ? $stored['audience'] : [],
            'dress' => is_array($stored['dress'] ?? null) ? $stored['dress'] : [],
        ];
    }

    /**
     * Sets what one value stands for: kind title (a target option), audience (list of "g:<id>"/"f:<id>",
     * or [ALL] for everyone; empty = not decided yet) or dress (list of dress code ids).
     */
    public function setMapping(User $by, ScheduleImport $import, string $kind, string $value, mixed $mapping): void
    {
        $this->assertDraft($by, $import);
        $mappings = $import->mappings ?? [];
        $value = self::norm($value);
        abort_unless(in_array($kind, ['title', 'audience', 'dress'], true) && array_key_exists($value, $mappings[$kind] ?? []), 404);

        $mappings[$kind][$value] = match ($kind) {
            'title' => is_string($mapping) && array_key_exists($mapping, $this->targetOptions($by)) ? $mapping
                : throw ValidationException::withMessages(['mapping' => 'Bitte ein gültiges Ziel wählen.']),
            'audience' => $this->validAudience(is_array($mapping) ? $mapping : []),
            'dress' => array_values(array_intersect(array_map('intval', is_array($mapping) ? $mapping : []), DressCode::pluck('id')->map(fn ($id) => (int) $id)->all())),
        };
        $import->update(['mappings' => $mappings]);
        $this->check($import, $by);
    }

    /** @return list<string> "g:<id>"/"f:<id>", [ALL] or [] = no Zielgruppe chosen yet */
    public function audienceOf(ScheduleImport $import, ScheduleImportRow $row): array
    {
        return array_values($row->audience_ids ?? $import->mappings['audience'][self::norm($row->audience)] ?? []);
    }

    /**
     * Sets the Zielgruppe of the chosen rows. In a draft it is stored per row ([] = again by the Teilnehmer
     * value); after "Übernehmen" the Kalender Termine of these rows get it at once – without telling
     * anyone, and without touching updated_at, so "Rückgängig" still works. Übungsdienste keep theirs
     * (set in the Übungsdienstplaner).
     *
     * @param  list<int>  $rowIds
     * @param  list<string>  $audience  "g:<id>"/"f:<id>" or [ALL]
     * @return int rows (draft) or Termine (applied) changed
     */
    public function setRowsAudience(User $by, ScheduleImport $import, array $rowIds, array $audience): int
    {
        $this->assertMay($by);
        $rowIds = array_values(array_unique(array_map('intval', $rowIds)));
        if ($rowIds === []) {
            throw ValidationException::withMessages(['rows' => 'Bitte erst Termine auswählen.']);
        }
        $audience = $this->validAudience($audience);

        if ($import->isDraft()) {
            $count = ScheduleImportRow::query()->where('import_id', $import->id)->whereIn('id', $rowIds)
                ->update(['audience_ids' => $audience === [] ? null : json_encode($audience), 'updated_at' => now()]);
            $this->check($import, $by);

            return $count;
        }
        abort_unless($import->status === 'applied', 404);
        if ($audience === []) {
            throw ValidationException::withMessages(['audience' => 'Bitte Abteilungen, Funktionen oder „Alle Kameraden“ wählen.']);
        }
        $chosen = array_diff($audience, [self::ALL]);
        $groupIds = array_values(array_map(fn ($v) => (int) substr($v, 2), array_filter($chosen, fn ($v) => str_starts_with($v, 'g:'))));
        $functionIds = array_values(array_map(fn ($v) => (int) substr($v, 2), array_filter($chosen, fn ($v) => str_starts_with($v, 'f:'))));
        $events = Event::whereIn('id', $this->eventIds($import, $rowIds))->whereNull('managed_by')->get();
        DB::transaction(function () use ($events, $groupIds, $functionIds) {
            foreach ($events as $event) {
                $event->groups()->sync($groupIds);
                $event->functions()->sync($functionIds);
            }
        });

        return $events->count();
    }

    /**
     * Kalender Termine created by an import, by row
     *
     * @param  ?list<int>  $rowIds
     * @return array<int, int> row id => event id
     */
    public function eventIds(ScheduleImport $import, ?array $rowIds = null): array
    {
        return $import->rows()->where('status', 'created')->where('result_ref', 'like', 'kalender:%')
            ->when($rowIds !== null, fn ($q) => $q->whereIn('id', $rowIds))
            ->pluck('result_ref', 'id')->map(fn ($ref) => (int) substr((string) $ref, 9))->all();
    }

    /** "target:uebungsdienste" or "type:dienst" for the row: its own choice, else by its title */
    public function targetOf(ScheduleImport $import, ScheduleImportRow $row): ?string
    {
        return $row->target ?? ($import->mappings['title'][self::norm($row->title)] ?? null);
    }

    // ─── check and correct ───────────────────────────────────────────────────

    /**
     * Gives every row its status. A row that turns "neu" is ticked, one that stops being "neu" is unticked;
     * Fehler and Doppelte can't be ticked. Otherwise the ticks stay as they are.
     */
    public function check(ScheduleImport $import, User $by, bool $initial = false): void
    {
        $today = ScheduleReader::today();
        $seen = [];
        $options = $this->targetOptions($by);
        $rows = $import->rows()->orderBy('id')->get();
        $days = $rows->pluck('date')->filter()->map(fn (Carbon $d) => $d->toDateString())->unique();
        $existing = $this->eventsOn($days);

        foreach ($rows as $row) {
            $target = $this->targetOf($import, $row);
            [$status, $note] = match (true) {
                $row->date === null => ['error', $row->note ?? 'Datum fehlt.'],
                $row->title === null => ['error', 'Kein Titel.'],
                $target === null || ! isset($options[$target]) => ['error', 'Bitte festlegen, was daraus wird.'],
                $this->audienceOf($import, $row) === [] => ['error', 'Bitte die Zielgruppe festlegen (Abteilungen, Funktionen oder „Alle Kameraden“).'],
                default => [null, null],
            };
            if ($status === null) {
                $key = $row->date->toDateString().'|'.$row->start.'|'.self::norm($row->title);
                if (isset($seen[$key])) {
                    [$status, $note] = ['duplicate', 'Wie Zeile '.$seen[$key]];
                } else {
                    $seen[$key] = $row->line.($row->sheet ? ' ('.$row->sheet.')' : '');
                    $found = $this->existing($target, $row, $existing);
                    [$status, $note] = match (true) {
                        $found !== null => ['exists', $found],
                        $row->date->lt($today) => ['past', 'Liegt in der Vergangenheit.'],
                        $row->start === null && $row->end_date !== null => ['new', 'Mehrtägig, ganztägig.'],
                        default => ['new', $row->start ? null : 'Ohne Uhrzeit: ganztägig, mit dem Hinweis „'.self::NO_TIME_NOTE.'“'],
                    };
                }
            }
            $include = match (true) {
                in_array($status, ['error', 'duplicate'], true) => false,
                $initial || $status !== $row->status => $status === 'new',
                default => $row->include,
            };
            if ($status !== $row->status || $note !== $row->note || $include !== $row->include) {
                ScheduleImportRow::query()->whereKey($row->id)->update(['status' => $status, 'note' => $note ? mb_substr($note, 0, 255) : null, 'include' => $include, 'updated_at' => now()]);
            }
        }
    }

    /**
     * Kalender Termine on these days (Berlin), by day
     *
     * @param  Collection<int, string>  $days
     * @return Collection<array-key, mixed> day => its events
     */
    private function eventsOn(Collection $days): Collection
    {
        if ($days->isEmpty()) {
            return collect();
        }
        $from = Carbon::parse($days->min(), 'Europe/Berlin')->startOfDay()->utc();
        $until = Carbon::parse($days->max(), 'Europe/Berlin')->addDay()->startOfDay()->utc();

        return Event::whereNull('source_id')->where('starts_at', '>=', $from)->where('starts_at', '<', $until)->get(['id', 'title', 'starts_at', 'all_day'])
            ->groupBy(fn (Event $e) => $e->starts_at->copy()->setTimezone('Europe/Berlin')->toDateString());
    }

    /** @param  Collection<array-key, mixed>  $existing */
    private function existing(string $target, ScheduleImportRow $row, Collection $existing): ?string
    {
        if (str_starts_with($target, 'target:')) {
            return app(ScheduleImportRegistry::class)->exists(substr($target, 7), $row->date, $row->start);
        }
        $event = ($existing[$row->date->toDateString()] ?? collect())->first(fn (Event $e) => self::norm($e->title) === self::norm($row->title));
        if (! $event) {
            return null;
        }
        $time = $event->all_day ? null : $event->starts_at->copy()->setTimezone('Europe/Berlin')->format('H:i');

        return 'Schon im Kalender'.($time !== $row->start ? ' ('.($time ? $time.' Uhr' : 'ganztägig').')' : '').'.';
    }

    /** Tick or untick a row; Fehler and Doppelte stay out */
    public function setInclude(User $by, ScheduleImport $import, int $rowId, bool $include): void
    {
        $this->assertDraft($by, $import);
        $row = $import->rows()->findOrFail($rowId);
        if ($include && in_array($row->status, ['error', 'duplicate'], true)) {
            throw ValidationException::withMessages(['row' => 'Diese Zeile kann so nicht übernommen werden – erst korrigieren.']);
        }
        ScheduleImportRow::query()->whereKey($row->id)->update(['include' => $include, 'updated_at' => now()]);
    }

    /**
     * Corrects a row before it is taken over.
     *
     * @param  array<string, mixed>  $data  date, end_date (Y-m-d or empty), start, end (HH:MM or empty), title, location, target (option or empty)
     */
    public function updateRow(User $by, ScheduleImport $import, int $rowId, array $data): void
    {
        $this->assertDraft($by, $import);
        $row = $import->rows()->findOrFail($rowId);
        $clean = fn ($v, int $max) => filled($v) ? mb_substr(trim((string) $v), 0, $max) : null;
        $clock = '/^([01]\d|2[0-3]):[0-5]\d$/';
        $date = $clean($data['date'] ?? null, 10);
        $endDate = $clean($data['end_date'] ?? null, 10);
        $start = $clean($data['start'] ?? null, 5);
        $end = $clean($data['end'] ?? null, 5);
        $target = $clean($data['target'] ?? null, 60);

        $errors = array_filter([
            'date' => $date && rescue(fn () => Carbon::createFromFormat('!Y-m-d', $date)->format('Y-m-d') === $date, false, false) ? null : 'Bitte ein gültiges Datum angeben.',
            'end_date' => $endDate === null || ($date && rescue(fn () => Carbon::createFromFormat('!Y-m-d', $endDate)->format('Y-m-d') === $endDate, false, false) && $endDate > $date) ? null : 'Das Ende muss ein gültiges Datum nach dem Beginn sein.',
            'title' => $clean($data['title'] ?? null, 150) ? null : 'Bitte einen Titel angeben.',
            'start' => $start === null || preg_match($clock, $start) ? null : 'Bitte die Uhrzeit als HH:MM angeben.',
            'end' => $end === null || ($start !== null && preg_match($clock, $end)) ? null : 'Bitte das Ende als HH:MM angeben, und nur mit Beginn.',
            'target' => $target === null || array_key_exists($target, $this->targetOptions($by)) ? null : 'Bitte ein gültiges Ziel wählen.',
        ]);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $title = $clean($data['title'], 150);
        $mappings = $import->mappings ?? [];
        // A new title needs a mapping of its own: guessed like at the upload
        if (! array_key_exists(self::norm($title), $mappings['title'] ?? [])) {
            $mappings['title'][self::norm($title)] = $this->guessTarget(self::norm($title), $this->targetOptions($by));
            $import->update(['mappings' => $mappings]);
        }
        ScheduleImportRow::query()->whereKey($row->id)->update([
            'date' => $date, 'end_date' => $endDate, 'start' => $start, 'end' => $end, 'title' => $title,
            'location' => $clean($data['location'] ?? null, 255), 'target' => $target, 'note' => null, 'updated_at' => now(),
        ]);
        $this->check($import, $by);
    }

    // ─── apply, undo, discard ────────────────────────────────────────────────

    /**
     * Creates the ticked rows: Kalender Termine directly, other targets through the registry. Nobody is told
     * (no mail, no bell, no push); Übungsdienste stay "noch nicht angekündigt". A row that fails is marked
     * and the rest go on.
     *
     * @return array{created: int, failed: int}
     */
    public function apply(User $by, ScheduleImport $import): array
    {
        $this->assertDraft($by, $import);
        $claimed = ScheduleImport::whereKey($import->id)->where('status', 'draft')->update(['status' => 'applied', 'applied_at' => now(), 'applied_by' => $by->id, 'updated_at' => now()]);
        abort_unless($claimed === 1, 409);
        $import->refresh();

        $options = $this->targetOptions($by);
        $created = $failed = 0;
        $rows = $import->rows()->where('include', true)->whereNotIn('status', ['error', 'duplicate'])->orderBy('date')->orderBy('start')->get();
        foreach ($rows as $row) {
            $target = $this->targetOf($import, $row);
            try {
                if ($target === null || ! isset($options[$target])) {
                    throw ValidationException::withMessages(['target' => 'Ziel nicht verfügbar.']);
                }
                $ref = $this->createFor($by, $import, $row, $target);
                ScheduleImportRow::query()->whereKey($row->id)->update(['status' => 'created', 'result_ref' => $ref, 'note' => null, 'updated_at' => now()]);
                $created++;
            } catch (ValidationException $e) {
                ScheduleImportRow::query()->whereKey($row->id)->update(['status' => 'failed', 'note' => mb_substr((string) collect($e->errors())->flatten()->first(), 0, 255), 'updated_at' => now()]);
                $failed++;
            } catch (Throwable $e) {
                report($e);
                ScheduleImportRow::query()->whereKey($row->id)->update(['status' => 'failed', 'note' => 'Unerwarteter Fehler.', 'updated_at' => now()]);
                $failed++;
            }
        }
        $this->remember($import);

        return ['created' => $created, 'failed' => $failed];
    }

    private function createFor(User $by, ScheduleImport $import, ScheduleImportRow $row, string $target): string
    {
        $audience = $this->audienceOf($import, $row);
        if ($audience === []) {
            throw ValidationException::withMessages(['audience' => 'Keine Zielgruppe festgelegt.']);
        }
        $groupIds = array_values(array_map(fn ($v) => (int) substr($v, 2), array_filter($audience, fn ($v) => str_starts_with($v, 'g:'))));
        $functionIds = array_values(array_map(fn ($v) => (int) substr($v, 2), array_filter($audience, fn ($v) => str_starts_with($v, 'f:'))));
        $dress = array_values(array_map('intval', $import->mappings['dress'][self::norm($row->dress)] ?? []));
        $place = Place::forLocation($row->location);

        if (str_starts_with($target, 'target:')) {
            $key = substr($target, 7);
            $id = app(ScheduleImportRegistry::class)->create($key, $by, [
                'date' => $row->date->toDateString(), 'end_date' => $row->end_date?->toDateString(), 'start' => $row->start, 'end' => $row->end,
                'title' => $row->title, 'details' => $row->details,
                'location' => $row->location, 'place_id' => $place?->id, 'dress_code_ids' => $dress,
                'group_ids' => $groupIds, 'function_ids' => $functionIds, 'organizer' => $row->organizer,
            ]);

            return $key.':'.$id;
        }

        $day = Carbon::createFromFormat('!Y-m-d', $row->date->toDateString(), 'Europe/Berlin');
        // The last day of a range like "05.05.2027-09.05.2027"
        $lastDay = $row->end_date && $row->end_date->gt($row->date) ? Carbon::createFromFormat('!Y-m-d', $row->end_date->toDateString(), 'Europe/Berlin') : $day;
        if ($row->start) {
            $start = Carbon::createFromFormat('Y-m-d H:i', $row->date->toDateString().' '.$row->start, 'Europe/Berlin');
            $end = match (true) {
                $row->end !== null => Carbon::createFromFormat('Y-m-d H:i', $lastDay->toDateString().' '.$row->end, 'Europe/Berlin'),
                $lastDay->gt($day) => $lastDay->copy()->addDay(),
                default => $start->copy()->addMinutes(self::DEFAULT_MINUTES),
            };
            if ($end->lte($start)) {
                $end->addDay(); // until after midnight
            }
        } else {
            [$start, $end] = [$day, $lastDay->copy()->addDay()];
        }
        $description = collect([$row->details, $row->start || $lastDay->gt($day) ? null : self::NO_TIME_NOTE])->filter()->implode("\n\n");
        $event = app(EventService::class)->create([
            'title' => $row->title, 'type' => substr($target, 5), 'starts_at' => $start, 'ends_at' => $end, 'all_day' => ! $row->start,
            'location' => $place ? $place->name : $row->location, 'place_id' => $place?->id, 'dress_code_ids' => $dress ?: null,
            'organizer' => $row->organizer, 'description' => $description !== '' ? $description : null,
        ], $groupIds, $by, notify: false, functionIds: $functionIds)->first();

        return 'kalender:'.$event->id;
    }

    /** The mappings of this import become the suggestions for the next one */
    private function remember(ScheduleImport $import): void
    {
        $stored = $this->stored();
        foreach (['title', 'audience', 'dress'] as $kind) {
            $stored[$kind] = array_slice([...$stored[$kind], ...($import->mappings[$kind] ?? [])], -500, preserve_keys: true);
        }
        Setting::set(self::MAPPINGS_SETTING, json_encode($stored));
    }

    /**
     * Takes an applied import back: removes its Termine that are still to come and untouched (no
     * Rückmeldung, not changed since), and asks the targets to do the same with theirs.
     *
     * @return array{removed: int, kept: int}
     */
    public function undo(User $by, ScheduleImport $import): array
    {
        $this->assertMay($by);
        $claimed = ScheduleImport::whereKey($import->id)->where('status', 'applied')->update(['status' => 'undone', 'undone_at' => now(), 'updated_at' => now()]);
        abort_unless($claimed === 1, 409);

        $removed = $kept = 0;
        foreach ($import->rows()->where('status', 'created')->whereNotNull('result_ref')->get() as $row) {
            [$key, $id] = explode(':', (string) $row->result_ref, 2) + [1 => '0'];
            try {
                $gone = $key === 'kalender' ? $this->removeEvent((int) $id) : app(ScheduleImportRegistry::class)->remove($key, $by, (int) $id);
            } catch (Throwable $e) {
                report($e);
                $gone = false;
            }
            ScheduleImportRow::query()->whereKey($row->id)->update(['status' => $gone ? 'removed' : 'kept',
                'note' => $gone ? null : 'Behalten: schon begonnen, bearbeitet oder mit Rückmeldungen.', 'updated_at' => now()]);
            $gone ? $removed++ : $kept++;
        }

        return ['removed' => $removed, 'kept' => $kept];
    }

    /**
     * Kalender Termine of an applied import that are open to everyone because no Zielgruppe was chosen
     * (imports from before the Zielgruppe was required).
     *
     * @return Collection<int, Event>
     */
    public function withoutAudience(ScheduleImport $import): Collection
    {
        return Event::whereIn('id', $this->eventIds($import))->whereNull('managed_by')
            ->doesntHave('groups')->doesntHave('functions')->doesntHave('invitees')->doesntHave('parentGroups')
            ->orderBy('starts_at')->get();
    }

    private function removeEvent(int $id): bool
    {
        $event = Event::find($id);
        if (! $event) {
            return true;
        }
        if ($event->starts_at->isPast() || $event->responses()->exists() || $event->updated_at->gt($event->created_at->copy()->addMinute())) {
            return false;
        }
        app(EventService::class)->delete($event);

        return true;
    }

    /** Throws a draft away; nothing was created from it */
    public function discard(User $by, ScheduleImport $import): void
    {
        $this->assertDraft($by, $import);
        $import->delete();
    }

    // ─── rights ──────────────────────────────────────────────────────────────

    public static function mayImport(User $user): bool
    {
        return $user->canManageKalender();
    }

    private function assertMay(User $by): void
    {
        abort_unless(self::mayImport($by), 403);
    }

    private function assertDraft(User $by, ScheduleImport $import): void
    {
        $this->assertMay($by);
        if (! $import->isDraft()) {
            throw ValidationException::withMessages(['import' => 'Dieser Import ist schon übernommen und lässt sich nicht mehr ändern.']);
        }
    }
}
