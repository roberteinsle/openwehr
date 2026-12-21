<?php

namespace Modules\Kalender\src\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One line of an uploaded Dienstplan. Written with query-builder inserts and updates only (a plan has a
 * hundred lines, the activity log gets the Termine they become, not the draft).
 *
 * @property int $id
 * @property int $import_id
 * @property ?string $sheet
 * @property int $line
 * @property ?Carbon $date
 * @property ?Carbon $end_date last day of a range, null = one day
 * @property ?string $start
 * @property ?string $end
 * @property ?string $title
 * @property ?string $details further lines of the Dienst cell
 * @property ?string $location
 * @property ?string $dress
 * @property ?string $audience
 * @property ?list<string> $audience_ids own Zielgruppe of this row, null = by the Teilnehmer value
 * @property ?string $organizer
 * @property ?string $target own choice "type:<Terminart>" or "target:<key>", null = by the title's mapping
 * @property bool $include
 * @property string $status new | exists | duplicate | past | error | created | failed
 * @property ?string $note
 * @property ?string $result_ref
 */
class ScheduleImportRow extends Model
{
    public const STATUSES = [
        'new' => 'neu', 'exists' => 'schon vorhanden', 'duplicate' => 'doppelt in der Datei', 'past' => 'vergangen',
        'error' => 'Fehler', 'created' => 'übernommen', 'failed' => 'nicht übernommen', 'removed' => 'entfernt', 'kept' => 'behalten',
    ];

    protected $table = 'kal_import_rows';

    protected $fillable = ['import_id', 'sheet', 'line', 'date', 'end_date', 'start', 'end', 'title', 'details', 'location', 'dress', 'audience', 'audience_ids', 'organizer', 'target', 'include', 'status', 'note', 'result_ref'];

    protected function casts(): array
    {
        return ['date' => 'date', 'end_date' => 'date', 'audience_ids' => 'array', 'include' => 'boolean', 'line' => 'integer'];
    }

    /** @return BelongsTo<ScheduleImport, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(ScheduleImport::class, 'import_id');
    }

    /** "Sa, 27.03.2027", a range "Mi, 05.05.2027 – So, 09.05.2027" */
    public function dateLabel(): string
    {
        $label = fn (Carbon $d) => $d->locale('de')->translatedFormat('D, d.m.Y');

        return $this->date ? $label($this->date).($this->end_date ? ' – '.$label($this->end_date) : '') : '–';
    }

    /** "19:00–21:00", "19:00" or "ganztägig" */
    public function timeLabel(): string
    {
        return $this->start ? $this->start.($this->end ? '–'.$this->end : '') : 'ganztägig';
    }
}
