<?php

namespace App\Services;

use App\Models\User;
use App\Support\Csv;
use finfo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Datenauskunft (Art. 15 DSGVO): everything stored about one Kamerad as a ZIP of CSV files, one per
 * table and column that points to them. The links are read from the database (every foreign key to
 * users, like MemberRemoval), so new modules are covered without changes here. Stored files
 * (base64) are put next to the CSV files. Encrypted health data is decrypted only where it is the
 * Kamerad's own (their Verbandbuch entry, their Exposition, their Anmeldung); where they only
 * recorded or helped, the encrypted text is about someone else and stays out.
 */
class MemberDataExport
{
    /** Encrypted columns are decrypted only for these links: the data is about the Kamerad themself */
    public const OWN_SENSITIVE = ['vb_entries.injured_user_id', 'ex_exposures.user_id', 'an_registrations.user_id'];

    /**
     * Health data tables: where the link is not the Kamerad's own (they recorded or helped), only
     * that and when is listed, not who was hurt or what happened
     */
    public const SENSITIVE_TABLES = ['vb_entries', 'vb_amendments', 'ex_exposures', 'an_registrations'];

    /** Secrets and technical keys: listed as "(nicht enthalten)" */
    public const SECRET = '/password|token|secret|_hash$|^hash$|_key$|^endpoint$|^remember/i';

    /** Columns left out entirely: the session id (it would be a login), payloads, texts mostly about others */
    public const OMIT = ['activity_logs.changes', 'mail_logs.html', 'sessions.id', 'sessions.payload', 'passkeys.credential'];

    /** Left out per link: the Kamerad only re-sent the mail, its content was for someone else */
    public const OMIT_FOR = ['mail_logs.resent_by' => ['to', 'subject', 'text']];

    public const PER_HOUR = 10;

    private const BASE64 = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/\r\n";

    private const MASK = '(nicht enthalten)';

    private const OTHERS = '(nicht enthalten: Daten einer anderen Person)';

    /** @var array<string, string> */
    private const EXTENSIONS = ['application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp',
        'image/gif' => 'gif', 'image/heic' => 'heic', 'image/svg+xml' => 'svg', 'text/plain' => 'txt'];

    /**
     * Every column that points to users, also the cascading ones (memberships, access, own answers …).
     *
     * @return Collection<int, array{table: string, column: string}>
     */
    public function references(): Collection
    {
        $refs = collect(DB::select(
            "SELECT c.conrelid::regclass::text AS tbl, a.attname AS col
             FROM pg_constraint c JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = ANY(c.conkey)
             WHERE c.contype = 'f' AND c.confrelid = 'users'::regclass AND c.conrelid <> 'users'::regclass
             ORDER BY 1, 2"
        ))->map(fn ($r) => ['table' => (string) $r->tbl, 'column' => (string) $r->col]);

        // Not linked by a foreign key
        if (! $refs->contains(fn ($r) => $r['table'] === 'sessions')) {
            $refs->push(['table' => 'sessions', 'column' => 'user_id']);
        }

        return $refs->values();
    }

    /**
     * Path of a temporary ZIP with the Datenauskunft for $member; the caller deletes it.
     */
    public function zip(User $member, User $by): string
    {
        $key = 'member-data-export:'.$by->id;
        if (RateLimiter::tooManyAttempts($key, self::PER_HOUR)) {
            throw ValidationException::withMessages(['export' => 'Zu viele Datenauskünfte in kurzer Zeit. Bitte in einer Stunde noch einmal versuchen.']);
        }
        RateLimiter::hit($key, 3600);

        $path = (string) tempnam(sys_get_temp_dir(), 'auskunft');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Die ZIP-Datei lässt sich nicht anlegen.');
        }

        $overview = [['Bereich', 'Tabelle', 'Spalte', 'Einträge', 'Datei']];

        $sources = collect([
            ['table' => 'users', 'column' => 'id', 'file' => 'kamerad.csv'],
            ['table' => 'notifications', 'column' => 'notifiable_id', 'file' => 'notifications.csv'],
        ])->concat($this->references()->map(fn ($r) => $r + ['file' => $r['table'].'__'.$r['column'].'.csv']));

        foreach ($sources as $source) {
            $query = DB::table($source['table'])->where($source['column'], $member->id);
            if ($source['table'] === 'notifications') {
                $query->where('notifiable_type', User::class);
            }

            $count = $this->table($zip, $source['table'], $source['column'], $source['file'], $query->cursor());
            if ($count > 0) {
                $overview[] = [MemberRemoval::area($source['table']), $source['table'], $source['column'], (string) $count, $source['file']];
            }
        }

        $zip->addFromString('uebersicht.csv', $this->csv($overview));
        $zip->addFromString('LIESMICH.txt', $this->readme($member, $by));
        $zip->close();

        app(ActivityRecorder::class)->record('data_export', User::class, $member->id, $member->name,
            ['Tabellen' => [null, (string) (count($overview) - 1)]]);

        return $path;
    }

    public function filename(User $member): string
    {
        return 'datenauskunft-'.Str::slug($member->name, '-', 'de').'-'.now()->setTimezone('Europe/Berlin')->format('Y-m-d').'.zip';
    }

    /**
     * Writes one CSV (only when there are rows) and the stored files of its rows.
     *
     * @param  iterable<int, object>  $rows
     */
    private function table(ZipArchive $zip, string $table, string $column, string $file, iterable $rows): int
    {
        $link = $table.'.'.$column;
        $omit = self::OMIT_FOR[$link] ?? [];
        $othersOnly = in_array($table, self::SENSITIVE_TABLES, true) && ! in_array($link, self::OWN_SENSITIVE, true);
        $handle = null;
        $count = 0;

        foreach ($rows as $row) {
            $row = (array) $row;
            foreach (array_keys($row) as $field) {
                if (in_array($table.'.'.$field, self::OMIT, true) || in_array($field, $omit, true)
                    || ($othersOnly && $field !== $column && ! preg_match('/^(id|year|number|kind|status|entry_id|form_id)$|_at$|_on$/', (string) $field))) {
                    unset($row[$field]);
                }
            }

            if ($handle === null) {
                $handle = fopen('php://temp', 'r+');
                fwrite($handle, "\u{FEFF}");
                Csv::put($handle, array_keys($row), ';', '"', '');
            }

            $id = $row['id'] ?? $count + 1;
            $cells = [];
            foreach ($row as $field => $value) {
                $cells[] = $this->cell($zip, $table, $link, (string) $field, $value, $id);
            }
            Csv::put($handle, $cells, ';', '"', '');
            $count++;
        }

        if ($handle !== null) {
            rewind($handle);
            $zip->addFromString($file, (string) stream_get_contents($handle));
            fclose($handle);
        }

        return $count;
    }

    private function cell(ZipArchive $zip, string $table, string $link, string $field, mixed $value, mixed $id): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'ja' : 'nein';
        }
        if (! is_string($value)) {
            return (string) $value;
        }
        if (preg_match(self::SECRET, $field)) {
            return self::MASK;
        }

        // Laravel's encrypted casts: a base64 JSON payload {"iv":…,"value":…,"mac":…}
        if (str_starts_with($value, 'eyJpdiI6')) {
            if (! in_array($link, self::OWN_SENSITIVE, true)) {
                return self::OTHERS;
            }
            try {
                $value = Crypt::decryptString($value);
            } catch (Throwable) {
                return self::MASK;
            }
        }

        return $this->file($zip, $table, $field, $value, $id) ?? $value;
    }

    /** A stored file (base64 or data URI) goes into dateien/, the CSV names it */
    private function file(ZipArchive $zip, string $table, string $field, string $value, mixed $id): ?string
    {
        if (strlen($value) < 512) {
            return null;
        }
        if (preg_match('/^data:[\w.+\/-]+;base64,/', $value, $m)) {
            $value = substr($value, strlen($m[0]));
        } elseif (strspn($value, self::BASE64) !== strlen(rtrim($value, '='))) {
            return null;
        }

        $bytes = base64_decode($value, true);
        if ($bytes === false || $bytes === '') {
            return null;
        }

        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $name = 'dateien/'.$table.'/'.$id.'-'.$field.'.'.(self::EXTENSIONS[$mime] ?? 'bin');
        $zip->addFromString($name, $bytes);

        return $name;
    }

    /** @param  list<list<string>>  $rows */
    private function csv(array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\u{FEFF}");
        foreach ($rows as $row) {
            Csv::put($handle, $row, ';', '"', '');
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    private function readme(User $member, User $by): string
    {
        return implode("\r\n", [
            'Datenauskunft nach Art. 15 DSGVO',
            '',
            'Kamerad: '.$member->name,
            'Erstellt: '.now()->setTimezone('Europe/Berlin')->format('d.m.Y H:i').' Uhr von '.$by->name,
            '',
            'Inhalt:',
            '- kamerad.csv: die Stammdaten des Kameraden',
            '- uebersicht.csv: welche Tabelle wie viele Einträge zu ihm enthält',
            '- <tabelle>__<spalte>.csv: alle Einträge, die über diese Spalte auf ihn verweisen',
            '  (z. B. user_id = eigene Einträge, created_by = von ihm angelegt)',
            '- dateien/: gespeicherte Dateien (Profilbild, Nachweise, Unterschriften …), in den CSV-Dateien mit Pfad genannt',
            '',
            'Nicht enthalten sind Zugangsdaten und Schlüssel (Login-Codes, Push-Schlüssel),',
            'die Änderungsdetails im Aktivitätsprotokoll sowie Gesundheitsdaten anderer Personen: Von Einträgen,',
            'die er nur erfasst hat (z. B. als Ersthelfer im Verbandbuch), steht nur, dass und wann.',
            'Seine eigenen Gesundheitsdaten sind entschlüsselt enthalten.',
            'Die CSV-Dateien sind UTF-8 mit Semikolon und öffnen sich direkt in Excel oder LibreOffice.',
            '',
        ]);
    }
}
