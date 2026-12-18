<?php

namespace Modules\Kalender\src\Support;

use DateInterval;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

/**
 * Reads a Dienstplan as Wehren keep it in Excel: on every sheet a header row with "Datum" and "Dienst"
 * (or Termin, Titel …), the columns found by their names, not their place. Handles what such plans do:
 * the weekday in its own column, times as Excel times or "19.00 Uhr", "19:00 - 21:00", merged cells
 * (Ort or Anzug for several lines), a line without date that belongs to the day above ("19:00 Osterfeuer"
 * under "15:00 Aufbau Osterfeuer"), notes and contacts under the table (lines without date and time are
 * left out, nothing of them is kept).
 */
class ScheduleReader
{
    public const MAX_ROWS = 1000;

    /** Header words per field, lowercase; the first match of a column wins */
    public const HEADERS = [
        'date' => ['datum', 'tag/datum', 'wann'],
        'start' => ['zeit', 'uhrzeit', 'beginn', 'von', 'start'],
        'end' => ['ende', 'bis', 'endzeit'],
        'title' => ['dienst', 'termin', 'titel', 'veranstaltung', 'thema', 'bezeichnung', 'was', 'dienst/termin'],
        'location' => ['ort', 'wo', 'treffpunkt', 'ort/treffpunkt'],
        'dress' => ['anzug', 'kleidung', 'dienstkleidung', 'anzugsordnung'],
        'audience' => ['teilnehmer', 'zielgruppe', 'für', 'wer', 'teilnehmende'],
        'organizer' => ['ausführender', 'ausführende', 'ausführend', 'verantwortlich', 'leitung', 'durchführung', 'organisator', 'ausrichter'],
    ];

    /** Field lengths of kal_import_rows */
    private const MAX = ['title' => 150, 'location' => 255, 'dress' => 100, 'audience' => 150, 'organizer' => 100];

    /**
     * @return array{sheets: list<array{name: string, rows: int, note: ?string}>, rows: list<array{sheet: string, line: int, date: ?string, start: ?string, end: ?string, title: ?string, location: ?string, dress: ?string, audience: ?string, organizer: ?string, note: ?string}>}
     */
    public function read(string $path, string $extension): array
    {
        $extension = mb_strtolower($extension);
        if ($extension === 'csv' || $extension === 'txt') {
            return $this->readCsv($path);
        }
        if ($extension !== 'xlsx') {
            throw ValidationException::withMessages(['file' => 'Bitte eine Excel-Datei (.xlsx) oder CSV-Datei hochladen.']);
        }

        $options = new XlsxOptions;
        $options->SHOULD_LOAD_MERGE_CELLS = true;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new XlsxReader($options);
        try {
            $reader->open($path);
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => 'Die Datei lässt sich nicht als Excel-Tabelle lesen.']);
        }

        $sheets = [];
        $rows = [];
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                if (! $sheet->isVisible()) {
                    continue;
                }
                $lines = [];
                foreach ($sheet->getRowIterator() as $number => $row) {
                    $lines[$number] = $this->values($row);
                    if (count($lines) > self::MAX_ROWS * 2) {
                        break;
                    }
                }
                $lines = $this->fillMerged($lines, $sheet->getMergeCells());
                [$found, $note] = $this->rows(mb_substr($sheet->getName(), 0, 100), $lines);
                $sheets[] = ['name' => mb_substr($sheet->getName(), 0, 100), 'rows' => count($found), 'note' => $note];
                $rows = [...$rows, ...$found];
            }
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['file' => 'Die Datei lässt sich nicht als Excel-Tabelle lesen.']);
        } finally {
            $reader->close();
        }

        return $this->limited($sheets, $rows);
    }

    /** @return array{sheets: list<array{name: string, rows: int, note: ?string}>, rows: list<array<string, mixed>>} */
    private function readCsv(string $path): array
    {
        $head = (string) file_get_contents($path, length: 4096);
        $options = new CsvOptions;
        // Excel in Germany saves CSV with semicolons
        $options->FIELD_DELIMITER = substr_count($head, ';') >= substr_count($head, ',') ? ';' : ',';
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        if (! mb_check_encoding($head, 'UTF-8')) {
            $options->ENCODING = 'Windows-1252';
        }
        $reader = new CsvReader($options);
        $lines = [];
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $number => $row) {
                    $lines[$number] = $this->values($row);
                    if (count($lines) > self::MAX_ROWS * 2) {
                        break;
                    }
                }
            }
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['file' => 'Die CSV-Datei lässt sich nicht lesen.']);
        } finally {
            $reader->close();
        }
        [$found, $note] = $this->rows('CSV', $lines);

        return $this->limited([['name' => 'CSV', 'rows' => count($found), 'note' => $note]], $found);
    }

    /** @return list<mixed> */
    private function values(Row $row): array
    {
        $values = [];
        foreach ($row->getCells() as $index => $cell) {
            $values[$index] = $cell->getValue();
        }

        return $values;
    }

    /**
     * Copies the value of a merged range's first cell into the other cells, so "Ort" merged over three
     * lines counts for each of them.
     *
     * @param  array<int, list<mixed>>  $lines
     * @param  list<string>  $merges  "F31:F33"
     * @return array<int, list<mixed>>
     */
    private function fillMerged(array $lines, array $merges): array
    {
        foreach ($merges as $range) {
            if (! preg_match('/^([A-Z]{1,3})(\d+):([A-Z]{1,3})(\d+)$/', $range, $m)) {
                continue;
            }
            [$c1, $r1, $c2, $r2] = [$this->column($m[1]), (int) $m[2], $this->column($m[3]), (int) $m[4]];
            if ($r2 - $r1 > 50 || $c2 - $c1 > 30) {
                continue;
            }
            $value = $lines[$r1][$c1] ?? null;
            for ($r = $r1; $r <= $r2; $r++) {
                for ($c = $c1; $c <= $c2; $c++) {
                    if (isset($lines[$r]) && ($r !== $r1 || $c !== $c1)) {
                        $lines[$r][$c] = $value;
                    }
                }
            }
        }

        return $lines;
    }

    private function column(string $letters): int
    {
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    /**
     * @param  array<int, array<int, mixed>>  $lines
     * @return array{0: list<array<string, mixed>>, 1: ?string}
     */
    private function rows(string $sheet, array $lines): array
    {
        $header = null;
        $columns = [];
        foreach (array_slice($lines, 0, 30, true) as $number => $values) {
            $columns = $this->columns($values);
            if (isset($columns['date'], $columns['title'])) {
                $header = $number;
                break;
            }
        }
        if ($header === null) {
            return [[], 'Keine Überschriften „Datum“ und „Dienst“ (oder Termin, Titel) gefunden – Blatt übersprungen.'];
        }

        $data = array_filter($lines, fn ($n) => $n > $header, ARRAY_FILTER_USE_KEY);
        // Several "Datum" columns (weekday and date under one merged heading): the one holding dates
        $dateColumn = collect($columns['date'])->sortByDesc(fn (int $c) => collect($data)->filter(fn ($v) => $this->date($v[$c] ?? null) !== null)->count())->first();
        $pick = fn (string $field) => $columns[$field][0] ?? null;

        $rows = [];
        $previous = null;
        foreach ($data as $number => $values) {
            $text = fn (?int $column, string $field) => $column === null ? null : $this->text($values[$column] ?? null, self::MAX[$field]);
            $rawDate = $values[$dateColumn] ?? null;
            $date = $this->date($rawDate);
            [$start, $end] = $this->times($values[$pick('start')] ?? null);
            if ($pick('end') !== null && ($ownEnd = $this->times($values[$pick('end')] ?? null)[0])) {
                $end = $ownEnd;
            }
            $title = $text($pick('title'), 'title');

            // Notes, contacts and blank lines under the table: no date and no time
            if ($date === null && $start === null) {
                continue;
            }
            $row = [
                'sheet' => $sheet, 'line' => (int) $number, 'date' => $date, 'start' => $start, 'end' => $start ? $end : null, 'title' => $title,
                'location' => $text($pick('location'), 'location'), 'dress' => $text($pick('dress'), 'dress'),
                'audience' => $text($pick('audience'), 'audience'), 'organizer' => $text($pick('organizer'), 'organizer'), 'note' => null,
            ];
            // A line with a time but no date belongs to the day above, and takes what it leaves empty from there
            if ($date === null && $this->blank($rawDate) && $previous) {
                $row['date'] = $previous['date'];
                foreach (['location', 'dress', 'audience', 'organizer'] as $field) {
                    $row[$field] ??= $previous[$field];
                }
            } elseif ($date === null) {
                $row['note'] = 'Datum nicht erkannt: „'.$this->text($rawDate, 40).'“';
            }
            if ($row['title'] === null) {
                $row['note'] ??= 'Kein Titel (Spalte Dienst/Termin ist leer).';
            }
            $rows[] = $row;
            if ($row['date'] !== null) {
                $previous = $row;
            }
        }

        return [$rows, $rows === [] ? 'Keine Zeilen mit Datum gefunden.' : null];
    }

    /**
     * @param  array<int, mixed>  $values
     * @return array<string, list<int>> field => columns whose heading names it
     */
    private function columns(array $values): array
    {
        $found = [];
        foreach ($values as $index => $value) {
            $heading = is_string($value) ? mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value) ?? '', " :.\t")) : '';
            if ($heading === '') {
                continue;
            }
            foreach (self::HEADERS as $field => $words) {
                if (in_array($heading, $words, true)) {
                    $found[$field][] = $index;
                    break;
                }
            }
        }

        return $found;
    }

    private function blank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    private function text(mixed $value, int $max): ?string
    {
        if ($value instanceof DateTimeInterface) {
            $value = $value->format('d.m.Y');
        }
        if (! is_scalar($value)) {
            return null;
        }
        $text = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    /** Y-m-d from an Excel date or "03.01.2027", "3.1.27", "2027-01-03" (also "So, 03.01.2027") */
    public function date(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            $year = (int) $value->format('Y');

            return $year >= 2000 && $year <= 2100 ? $value->format('Y-m-d') : null;
        }
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);
        if (preg_match('/(\d{4})-(\d{1,2})-(\d{1,2})/', $value, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/(?<!\d)(\d{1,2})\.(\d{1,2})\.(\d{2}|\d{4})(?!\d)/', $value, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($mo, $d, $y) && $y >= 2000 && $y <= 2100 ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }

    /**
     * Start and end as HH:MM from an Excel time, a fraction of a day or text like "19:00", "19.00 Uhr",
     * "19 Uhr", "19:00 - 21:00".
     *
     * @return array{0: ?string, 1: ?string}
     */
    public function times(mixed $value): array
    {
        if ($value instanceof DateTimeInterface) {
            return [$value->format('H:i'), null];
        }
        if ($value instanceof DateInterval) {
            return $value->d === 0 && $value->h < 24 ? [sprintf('%02d:%02d', $value->h, $value->i), null] : [null, null];
        }
        if ((is_float($value) || is_int($value)) && $value >= 0 && $value < 1) {
            $minutes = (int) round($value * 24 * 60);

            return [sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60), null];
        }
        if (! is_string($value)) {
            return [null, null];
        }
        preg_match_all('/(?<!\d)([01]?\d|2[0-3])(?:[:.]([0-5]\d))?(?:\s*Uhr)?(?!\d)/iu', $value, $m, PREG_SET_ORDER);
        $clock = array_values(array_filter(array_map(function (array $match) use ($value) {
            // A bare number only counts as an hour when "Uhr" follows or it is the whole cell ("19")
            if (strlen($match[2] ?? '') === 0) {
                if (! preg_match('/uhr/i', $match[0]) && trim($value) !== $match[1]) {
                    return null;
                }
            }

            return sprintf('%02d:%02d', (int) $match[1], (int) ($match[2] ?? 0));
        }, $m)));

        return [$clock[0] ?? null, $clock[1] ?? null];
    }

    /**
     * @param  list<array<string, mixed>>  $sheets
     * @param  list<array<string, mixed>>  $rows
     */
    private function limited(array $sheets, array $rows): array
    {
        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => 'Mehr als '.self::MAX_ROWS.' Termine in der Datei – bitte aufteilen.']);
        }

        return ['sheets' => $sheets, 'rows' => $rows];
    }

    /** Today in Berlin, for "vergangen" */
    public static function today(): Carbon
    {
        return Carbon::parse(now('Europe/Berlin')->toDateString());
    }
}
