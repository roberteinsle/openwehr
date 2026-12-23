<?php

namespace Modules\Kalender\src\Support;

use DateInterval;
use DateTimeInterface;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;
use XMLReader;
use ZipArchive;

/**
 * Reads a Dienstplan as Wehren keep it in Excel: on every sheet a header row with "Datum" and "Dienst"
 * (or Termin, Titel …), the columns found by their names, not their place. Handles what such plans do:
 * the weekday in its own column, times as Excel times or "19.00 Uhr", "19:00 - 21:00", merged cells
 * (Ort or Anzug for several lines), a line without date that belongs to the day above ("19:00 Osterfeuer"
 * under "15:00 Aufbau Osterfeuer"), notes and contacts under the table (lines without date and time are
 * left out, nothing of them is kept).
 *
 * Word files (.docx, as Jugendfeuerwehren often write their plan) are read table by table: merged cells
 * (gridSpan, vMerge) filled like Excel's, a table without heading row takes the columns of the table
 * before it or – for the first – finds the date and the Dienst column by their contents. Further lines of
 * a Dienst cell become the details ("Kleidung …" the Anzug), a time in it the start, a range
 * "05.05.2027-09.05.2027" a Termin over several days, and "Dienstbeginn ist 19:00" in the text around the
 * tables the start of the Dienste without own time.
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
    private const MAX = ['title' => 150, 'details' => 1000, 'location' => 255, 'dress' => 100, 'audience' => 150, 'organizer' => 100];

    /** word/document.xml larger than this is refused (a two-page plan has some 100 KB) */
    public const MAX_DOCX_XML = 10 * 1024 * 1024;

    /** Excel's last column (XFD); a row claiming more is no real plan */
    public const MAX_COLUMNS = 16384;

    /** Columns kept per row, the rest is empty formatting */
    private const MAX_COLUMNS_READ = 256;

    /** A range "30.03.2027-10.04.2027" may span at most this many days */
    public const MAX_RANGE_DAYS = 90;

    private const WORD = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    /**
     * @return array{sheets: list<array{name: string, rows: int, note: ?string}>, rows: list<array{sheet: string, line: int, date: ?string, end_date: ?string, start: ?string, end: ?string, title: ?string, details: ?string, location: ?string, dress: ?string, audience: ?string, organizer: ?string, note: ?string}>}
     */
    public function read(string $path, string $extension): array
    {
        $extension = mb_strtolower($extension);
        if ($extension === 'csv' || $extension === 'txt') {
            return $this->readCsv($path);
        }
        if ($extension === 'docx') {
            return $this->readDocx($path);
        }
        if ($extension !== 'xlsx') {
            throw ValidationException::withMessages(['file' => 'Bitte eine Excel-Datei (.xlsx), Word-Datei (.docx) oder CSV-Datei hochladen.']);
        }

        $this->assertSaneSpans($path);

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

    /**
     * OpenSpout 4 trusts the "spans" of a row and fills that many cells, so a tiny crafted file could use up all
     * memory (GHSA-84qc-g7hh-cwgg, fixed in version 5 only, which Filament doesn't allow yet). Refuse such a file
     * before OpenSpout sees it; every part is checked, because the workbook decides which ones are sheets.
     */
    private function assertSaneSpans(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return; // OpenSpout refuses it with the usual message
        }
        $parts = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $parts[] = (string) $zip->getNameIndex($i);
        }
        $zip->close();

        $errors = libxml_use_internal_errors(true);
        try {
            foreach ($parts as $part) {
                $xml = new XMLReader;
                if (! @$xml->open('zip://'.realpath($path).'#'.$part, null, LIBXML_NONET)) {
                    continue;
                }
                while (@$xml->read()) {
                    if ($xml->nodeType !== XMLReader::ELEMENT || $xml->localName !== 'row') {
                        continue;
                    }
                    $last = (int) (explode(':', (string) $xml->getAttribute('spans'))[1] ?? 0);
                    if ($last < 0 || $last > self::MAX_COLUMNS) {
                        throw ValidationException::withMessages(['file' => 'Die Datei lässt sich nicht als Excel-Tabelle lesen.']);
                    }
                }
                $xml->close();
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($errors);
        }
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

    /** @return array{sheets: list<array{name: string, rows: int, note: ?string}>, rows: list<array<string, mixed>>} */
    private function readDocx(string $path): array
    {
        $unreadable = fn () => ValidationException::withMessages(['file' => 'Die Datei lässt sich nicht als Word-Dokument lesen.']);
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw $unreadable();
        }
        try {
            $stat = $zip->statName('word/document.xml');
            if ($stat === false || $stat['size'] > self::MAX_DOCX_XML) {
                throw $unreadable();
            }
            $xml = $zip->getFromName('word/document.xml');
        } finally {
            $zip->close();
        }
        $dom = new DOMDocument;
        // No network, no DTD: a document from outside never loads anything
        if (! is_string($xml) || $xml === '' || ! @$dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT)) {
            throw $unreadable();
        }
        $body = $dom->getElementsByTagNameNS(self::WORD, 'body')->item(0);
        if (! $body instanceof DOMElement) {
            throw $unreadable();
        }

        $tables = [];
        $text = '';
        $this->walkBody($body, $tables, $text);
        $defaultStart = $this->defaultStart($text);

        $sheets = [];
        $rows = [];
        $columns = null;
        foreach ($tables as $index => $lines) {
            $name = 'Tabelle '.($index + 1);
            [$found, $note, $columns] = $this->rows($name, $lines, $columns, guess: true);
            if ($defaultStart) {
                foreach ($found as &$row) {
                    if ($row['start'] === null && $row['end_date'] === null && $row['title'] !== null && str_contains(mb_strtolower($row['title']), 'dienst')) {
                        $row['start'] = $defaultStart;
                    }
                }
                unset($row);
            }
            $sheets[] = ['name' => $name, 'rows' => count($found), 'note' => $note];
            $rows = [...$rows, ...$found];
            if (count($rows) > self::MAX_ROWS) {
                break;
            }
        }
        if ($tables === []) {
            $sheets[] = ['name' => 'Dokument', 'rows' => 0, 'note' => 'Keine Tabelle gefunden – der Dienstplan muss als Word-Tabelle angelegt sein.'];
        }

        return $this->limited($sheets, $rows);
    }

    /**
     * Collects the top-level tables (also inside content controls) and the text of the paragraphs around them.
     *
     * @param  list<array<int, list<?string>>>  $tables
     */
    private function walkBody(DOMElement $parent, array &$tables, string &$text): void
    {
        foreach ($parent->childNodes as $node) {
            if (! $node instanceof DOMElement || $node->namespaceURI !== self::WORD) {
                continue;
            }
            if ($node->localName === 'tbl' && count($tables) < 50) {
                $tables[] = $this->table($node);
            } elseif ($node->localName === 'p' && mb_strlen($text) < 20000) {
                $text .= $this->paragraph($node)."\n";
            } elseif (in_array($node->localName, ['sdt', 'sdtContent'], true)) {
                $this->walkBody($node, $tables, $text);
            }
        }
    }

    /**
     * One Word table as lines of cell texts by grid column; paragraphs of a cell are kept as lines. A cell
     * spanning columns fills them all, a cell merged downwards ("vMerge") repeats the one above.
     *
     * @return array<int, list<?string>> line number (from 1) => values
     */
    private function table(DOMElement $table): array
    {
        $lines = [];
        $number = 0;
        foreach ($table->childNodes as $tr) {
            if (! $tr instanceof DOMElement || $tr->localName !== 'tr') {
                continue;
            }
            $number++;
            if ($number > self::MAX_ROWS * 2) {
                break;
            }
            $values = [];
            $column = 0;
            foreach ($tr->childNodes as $tc) {
                if (! $tc instanceof DOMElement || $tc->localName !== 'tc') {
                    continue;
                }
                $span = 1;
                $merge = null;
                foreach ($tc->childNodes as $pr) {
                    if ($pr instanceof DOMElement && $pr->localName === 'tcPr') {
                        foreach ($pr->childNodes as $prop) {
                            if ($prop instanceof DOMElement && $prop->localName === 'gridSpan') {
                                $span = max(1, min(30, (int) $prop->getAttributeNS(self::WORD, 'val')));
                            } elseif ($prop instanceof DOMElement && $prop->localName === 'vMerge') {
                                $merge = $prop->getAttributeNS(self::WORD, 'val') === 'restart' ? 'restart' : 'continue';
                            }
                        }
                    }
                }
                $paragraphs = [];
                foreach ($tc->childNodes as $p) {
                    if ($p instanceof DOMElement && $p->localName === 'p') {
                        $paragraphs[] = $this->paragraph($p);
                    }
                }
                $value = trim(implode("\n", $paragraphs));
                if ($merge === 'continue') {
                    $value = $lines[$number - 1][$column] ?? '';
                }
                for ($i = 0; $i < $span && $column < 60; $i++) {
                    $values[$column++] = $value === '' ? null : $value;
                }
            }
            $lines[$number] = $values;
        }

        return $lines;
    }

    /** Text of a paragraph: runs, tabs as spaces, line breaks as new lines */
    private function paragraph(DOMElement $p): string
    {
        $text = '';
        foreach ($p->getElementsByTagNameNS(self::WORD, '*') as $node) {
            $text .= match ($node->localName) {
                't' => $node->textContent,
                'tab' => ' ',
                'br', 'cr' => "\n",
                default => '',
            };
        }

        return $text;
    }

    /** "Dienstbeginn ist 19:00!" in the text around the tables: the start of the Dienste without own time */
    private function defaultStart(string $text): ?string
    {
        if (! preg_match('/(?:dienstbeginn|beginn (?:der|unserer|aller) (?:übungs)?dienste|(?:übungs)?dienste beginnen)\D{0,20}?((?:[01]?\d|2[0-3])[:.][0-5]\d)/iu', $text, $m)) {
            return null;
        }

        return $this->times($m[1])[0];
    }

    /** @return list<mixed> */
    private function values(Row $row): array
    {
        $values = [];
        foreach ($row->getCells() as $index => $cell) {
            // Many very wide rows would fill the memory as well; no plan needs that many columns
            if ($index >= self::MAX_COLUMNS_READ) {
                break;
            }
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
     * @param  ?array<string, list<int>>  $previous  columns of the table before (Word), for a table without heading row
     * @param  bool  $guess  without heading row: take $previous or find date and Dienst column by their contents
     * @return array{0: list<array<string, mixed>>, 1: ?string, 2: ?array<string, list<int>>}
     */
    private function rows(string $sheet, array $lines, ?array $previous = null, bool $guess = false): array
    {
        $header = null;
        $columns = [];
        $note = null;
        foreach (array_slice($lines, 0, 30, true) as $number => $values) {
            $columns = $this->columns($values);
            if (isset($columns['date'], $columns['title'])) {
                $header = $number;
                break;
            }
        }
        if ($header === null && $guess) {
            $header = PHP_INT_MIN;
            $columns = $previous ?? $this->guessColumns($lines);
            if ($columns === null) {
                return [[], 'Keine Spalte mit Datum gefunden – Tabelle übersprungen.', $previous];
            }
            $note = $previous === null
                ? 'Ohne Überschriftenzeile: Datum aus Spalte '.($columns['date'][0] + 1).', Dienst aus Spalte '.($columns['title'][0] + 1).' genommen.'
                : null;
        }
        if ($header === null) {
            return [[], 'Keine Überschriften „Datum“ und „Dienst“ (oder Termin, Titel) gefunden – Blatt übersprungen.', $previous];
        }

        $data = array_filter($lines, fn ($n) => $n > $header, ARRAY_FILTER_USE_KEY);
        // Several "Datum" columns (weekday and date under one merged heading): the one holding dates
        $dateColumn = collect($columns['date'])->sortByDesc(fn (int $c) => collect($data)->filter(fn ($v) => $this->date($v[$c] ?? null) !== null)->count())->first();
        $pick = fn (string $field) => $columns[$field][0] ?? null;

        $rows = [];
        $last = null;
        foreach ($data as $number => $values) {
            $text = fn (?int $column, string $field) => $column === null ? null : $this->text($values[$column] ?? null, self::MAX[$field]);
            $rawDate = $values[$dateColumn] ?? null;
            [$date, $endDate] = $this->dateRange($rawDate);
            [$start, $end] = $this->times($values[$pick('start')] ?? null);
            if ($pick('end') !== null && ($ownEnd = $this->times($values[$pick('end')] ?? null)[0])) {
                $end = $ownEnd;
            }
            [$title, $details, $dress, $titleStart, $titleEnd] = $this->titleCell($values[$pick('title')] ?? null);
            if ($start === null && $titleStart !== null && $date !== null) {
                [$start, $end] = [$titleStart, $end ?? $titleEnd];
            }

            // Notes, contacts, month headings and blank lines: no date and no time
            if ($date === null && $start === null) {
                continue;
            }
            $row = [
                'sheet' => $sheet, 'line' => (int) $number, 'date' => $date, 'end_date' => $endDate, 'start' => $start, 'end' => $start ? $end : null,
                'title' => $title, 'details' => $details,
                'location' => $text($pick('location'), 'location'), 'dress' => $text($pick('dress'), 'dress') ?? $dress,
                'audience' => $text($pick('audience'), 'audience'), 'organizer' => $text($pick('organizer'), 'organizer'), 'note' => null,
            ];
            // A line with a time but no date belongs to the day above, and takes what it leaves empty from there
            if ($date === null && $this->blank($rawDate) && $last) {
                $row['date'] = $last['date'];
                foreach (['location', 'dress', 'audience', 'organizer'] as $field) {
                    $row[$field] ??= $last[$field];
                }
            } elseif ($date === null) {
                $row['note'] = 'Datum nicht erkannt: „'.$this->text($rawDate, 40).'“';
            }
            if ($row['title'] === null) {
                $row['note'] ??= 'Kein Titel (Spalte Dienst/Termin ist leer).';
            }
            $rows[] = $row;
            if ($row['date'] !== null) {
                $last = $row;
            }
        }

        return [$rows, $note ?? ($rows === [] ? 'Keine Zeilen mit Datum gefunden.' : null), $columns];
    }

    /**
     * Date and Dienst column of a table without heading row: the column with the most dates, and of the
     * others the one with the most text (not the weekday next to the date).
     *
     * @param  array<int, array<int, mixed>>  $lines
     * @return ?array<string, list<int>>
     */
    private function guessColumns(array $lines): ?array
    {
        $dates = [];
        $length = [];
        $filled = 0;
        foreach ($lines as $values) {
            foreach ($values as $column => $value) {
                if ($this->date($value) !== null) {
                    $dates[$column] = ($dates[$column] ?? 0) + 1;
                }
                $length[$column] = ($length[$column] ?? 0) + mb_strlen((string) $this->text($value, 1000));
            }
            $filled += collect($values)->contains(fn ($v) => ! $this->blank($v)) ? 1 : 0;
        }
        arsort($dates);
        $dateColumn = array_key_first($dates);
        if ($dateColumn === null || $dates[$dateColumn] < max(1, (int) ceil($filled * 0.3))) {
            return null;
        }
        unset($length[$dateColumn]);
        arsort($length);
        $titleColumn = array_key_first($length);

        return $titleColumn === null || $length[$titleColumn] === 0 ? null : ['date' => [$dateColumn], 'title' => [$titleColumn]];
    }

    /**
     * The Dienst cell: first line the title (a time at its end taken off), further lines the details,
     * a line "Kleidung …"/"Anzug …" the Anzug; the first time in the cell is the start, "19:00-21:00" also the end.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string, 3: ?string, 4: ?string} title, details, dress, start, end
     */
    private function titleCell(mixed $value): array
    {
        if (! is_string($value)) {
            return [$this->text($value, self::MAX['title']), null, null, null, null];
        }
        $lines = array_values(array_filter(array_map(fn ($l) => trim(preg_replace('/\s+/u', ' ', $l) ?? ''), preg_split('/\R/u', $value) ?: []), fn ($l) => $l !== ''));
        if ($lines === []) {
            return [null, null, null, null, null];
        }
        $start = $end = null;
        $clock = '(?:[01]?\d|2[0-3])[:.][0-5]\d';
        if (preg_match('/(?<![\d.])('.$clock.')\s*(?:uhr\s*)?(?:-|–|bis)\s*('.$clock.')(?![\d.])/iu', $value, $m)) {
            [$start, $end] = [$this->times($m[1])[0], $this->times($m[2])[0]];
        } elseif (preg_match('/(?<![\d.])('.$clock.')(?![\d.])/u', $value, $m)) {
            $start = $this->times($m[1])[0];
        }

        $title = array_shift($lines);
        $short = trim((string) preg_replace('/[\s,–-]*(?:(?:treffen|beginn|ab|um)\s*)*(?:um\s*)?'.$clock.'(?:\s*(?:uhr\s*)?(?:-|–|bis)\s*'.$clock.')?\s*(?:uhr)?[\s!.]*$/iu', '', $title));
        $title = $short !== '' ? $short : $title;
        $dress = null;
        $details = [];
        foreach ($lines as $line) {
            if ($dress === null && preg_match('/^(?:kleidung|anzug|dienstkleidung|anzugsordnung)\s*:?\s*(.+)$/iu', $line, $m)) {
                $dress = mb_substr(trim($m[1]), 0, self::MAX['dress']);
            } else {
                $details[] = $line;
            }
        }

        return [mb_substr($title, 0, self::MAX['title']), $details === [] ? null : mb_substr(implode("\n", $details), 0, self::MAX['details']), $dress, $start, $end];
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
     * First and – for a range like "30.03.2027-10.04.2027", "05.-09.05.2027" or "30.03.-10.04.2027" – last day.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public function dateRange(mixed $value): array
    {
        $first = $this->date($value);
        if ($first === null || ! is_string($value)) {
            return [$first, null];
        }
        $value = trim($value);
        $last = null;
        if (preg_match('/(?<!\d)\d{1,2}\.\d{1,2}\.(?:\d{4}|\d{2})?\s*(?:-|–|bis)\s*(\d{1,2}\.\d{1,2}\.(?:\d{4}|\d{2}))(?!\d)/u', $value, $m)) {
            $last = $this->date($m[1]);
            // "30.03.-10.04.2027": the first day takes the year of the last
            if ($last && ! preg_match('/^\D*\d{1,2}\.\d{1,2}\.\d{2}/u', $value) && preg_match('/^\D*(\d{1,2})\.(\d{1,2})\./u', $value, $f)) {
                $first = checkdate((int) $f[2], (int) $f[1], (int) substr($last, 0, 4)) ? sprintf('%s-%02d-%02d', substr($last, 0, 4), $f[2], $f[1]) : $first;
            }
        } elseif (preg_match('/(?<![\d.])(\d{1,2})\.\s*(?:-|–|bis)\s*(\d{1,2}\.\d{1,2}\.(?:\d{4}|\d{2}))(?!\d)/u', $value, $m)) {
            $last = $this->date($m[2]);
            $first = $last && checkdate((int) substr($last, 5, 2), (int) $m[1], (int) substr($last, 0, 4)) ? substr($last, 0, 8).sprintf('%02d', $m[1]) : $first;
        }
        if ($last === null || $last <= $first || Carbon::parse($first)->diffInDays(Carbon::parse($last)) > self::MAX_RANGE_DAYS) {
            return [$first, null];
        }

        return [$first, $last];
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
