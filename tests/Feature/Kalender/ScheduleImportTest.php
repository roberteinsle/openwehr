<?php

use App\Models\DressCode;
use App\Models\Group;
use App\Models\MemberFunction;
use App\Models\Module;
use App\Models\Place;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Kalender\src\Livewire\ScheduleImportReview;
use Modules\Kalender\src\Livewire\ScheduleImports;
use Modules\Kalender\src\Models\Event;
use Modules\Kalender\src\Models\ScheduleImport;
use Modules\Kalender\src\Services\EventService;
use Modules\Kalender\src\Services\ScheduleImportService;
use Modules\Kalender\src\Support\ScheduleReader;
use Modules\Uebungsdienste\src\Models\Service;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__.'/Helpers.php';

/** Excel's day number for a date */
function excelDay(string $date): float
{
    return Carbon::parse($date, 'UTC')->getTimestamp() / 86400 + 25569;
}

/** Excel's fraction of a day for "19:30" */
function excelTime(string $time): float
{
    [$h, $m] = array_map('intval', explode(':', $time));

    return ($h * 60 + $m) / 1440;
}

/**
 * A Dienstplan like Wehren keep it: title lines, "Datum" heading over weekday and date, Excel dates and
 * times, merged cells, a line without date, notes and a contact under the table – and a second sheet
 * that repeats a Termin. Only invented data (FF Musterstadt).
 */
function dienstplanXlsx(): string
{
    $path = tempnam(sys_get_temp_dir(), 'plan').'.xlsx';
    $options = new Options;
    $options->mergeCells(0, 3, 1, 3);               // "Datum" over weekday and date
    foreach ([0, 1, 4, 5, 6, 7] as $column) {
        $options->mergeCells($column, 6, $column, 7); // Maifeuer: one block for set-up and fire
    }
    $options->mergeCells(0, 11, 7, 11);             // a note over the whole width
    $writer = new Writer($options);
    $writer->openToFile($path);
    $date = (new Style)->setFormat('dd.mm.yyyy');
    $time = (new Style)->setFormat('hh:mm');
    $line = fn (array $values) => Row::fromValuesWithStyles($values, null, [1 => $date, 2 => $time]);

    $writer->getCurrentSheet()->setName('Mitglieder');
    $writer->addRow(Row::fromValues(['FF Musterstadt – Dienstplan 2027']));
    $writer->addRow(Row::fromValues(['Mitglieder']));
    $writer->addRow(Row::fromValues(['Datum', null, 'Zeit', 'Dienst', 'Ort', 'Anzug', 'Teilnehmer', 'Ausführender']));
    $writer->addRow($line(['So', excelDay('2027-04-04'), excelTime('09:30'), 'Übungsdienst', 'Gerätehaus Musterstadt', 'Einsatzkleidung', 'Aktive', 'Vorstand']));
    $writer->addRow($line(['Fr', excelDay('2027-04-16'), null, 'Kameradschaftsabend', 'Musterstadt', 'Privat', 'Alle Mitglieder', 'Festausschuss']));
    $writer->addRow($line(['Sa', excelDay('2027-04-24'), excelTime('15:00'), 'Aufbau Maifeuer', 'Festwiese Musterstadt', 'Arbeitsanzug', 'Aktive + Jugendfeuerwehr', 'Festausschuss']));
    $writer->addRow($line([null, null, excelTime('19:00'), 'Maifeuer', null, null, null, null]));
    $writer->addRow($line(['So', excelDay('2027-04-25'), excelTime('09:00'), 'Abbau Maifeuer', 'Festwiese Musterstadt', 'Arbeitsanzug', 'Aktive', 'Festausschuss']));
    $writer->addRow($line(['So', excelDay('2027-01-10'), excelTime('09:30'), 'Übungsdienst', 'Gerätehaus Musterstadt', 'Einsatzkleidung', 'Aktive', 'Vorstand']));
    $writer->addRow(Row::fromValues([]));
    $writer->addRow(Row::fromValues(['Abmelden ist Pflicht! Abmeldung 24 Std. vorher.']));
    $writer->addRow(Row::fromValues([null, null, null, 'Wehrführer', 'Bernd Blaulicht', 'Tel.: 0151 - 0000000']));

    $writer->addNewSheetAndMakeItCurrent()->setName('Vorstand');
    $writer->addRow(Row::fromValues(['Datum', 'Zeit', 'Termin', 'Ort', 'Teilnehmer']));
    $writer->addRow(Row::fromValues(['04.04.2027', '9:30 Uhr', 'Übungsdienst', 'Gerätehaus Musterstadt', 'Aktive']));
    $writer->addRow(Row::fromValues(['Di, 13.04.2027', '19.00 - 21.30 Uhr', 'Vorstandssitzung', 'Gerätehaus Musterstadt', 'Vorstand']));
    $writer->close();

    return $path;
}

/** "Alle Mitglieder" (Kameradschaftsabend) is meant for the whole Wehr: say so, nothing is "alle" by itself */
function forEveryone(ScheduleImport $import): ScheduleImport
{
    app(ScheduleImportService::class)->setMapping(User::where('is_admin', true)->firstOrFail(), $import, 'audience', 'Alle Mitglieder', [ScheduleImportService::ALL]);

    return $import->refresh();
}

function dienstplanUpload(?string $path = null, string $name = 'dienstplan-2027.xlsx'): UploadedFile
{
    return new UploadedFile($path ?? dienstplanXlsx(), $name, null, null, true);
}

beforeEach(function () {
    Module::whereIn('key', ['kalender', 'uebungsdienste'])->update(['is_active' => true]);
    Cache::forget('modules_active_keys');
    Notification::fake();
    $this->travelTo(Carbon::parse('2027-03-10 12:00', 'Europe/Berlin'));

    $this->admin = User::factory()->admin()->create(['name' => 'Anna Admin']);
    $this->active = Group::create(['name' => 'Aktive', 'sort_order' => 1]);
    $this->youth = Group::create(['name' => 'Jugendfeuerwehr', 'sort_order' => 2]);
    $this->board = MemberFunction::create(['name' => 'Vorstand']);
    $this->turnout = DressCode::create(['name' => 'Einsatzkleidung', 'sort_order' => 1]);
    $this->station = Place::create(['name' => 'Gerätehaus Musterstadt', 'address' => 'Hauptstraße 1, 12345 Musterstadt', 'sort_order' => 1]);
    $this->hanna = kalenderUser(null, ['name' => 'Hanna Hydrant']);
    $this->hanna->groups()->attach($this->active);
    $this->imports = app(ScheduleImportService::class);
});

test('the reader finds the table by its headings, follows merged cells and leaves notes and contacts out', function () {
    $read = (new ScheduleReader)->read(dienstplanXlsx(), 'xlsx');

    expect(collect($read['sheets'])->pluck('rows', 'name')->all())->toBe(['Mitglieder' => 6, 'Vorstand' => 2]);
    $rows = collect($read['rows'])->reject(fn ($r) => $r['date'] === '2027-01-10')->keyBy(fn ($r) => $r['sheet'].' '.$r['title']);
    expect($rows['Mitglieder Übungsdienst'])->toMatchArray(['date' => '2027-04-04', 'start' => '09:30', 'location' => 'Gerätehaus Musterstadt', 'dress' => 'Einsatzkleidung', 'audience' => 'Aktive', 'organizer' => 'Vorstand'])
        ->and($rows['Mitglieder Kameradschaftsabend'])->toMatchArray(['date' => '2027-04-16', 'start' => null])
        // the line without date belongs to the day above and takes over the merged Ort, Anzug, Teilnehmer
        ->and($rows['Mitglieder Maifeuer'])->toMatchArray(['date' => '2027-04-24', 'start' => '19:00', 'location' => 'Festwiese Musterstadt', 'audience' => 'Aktive + Jugendfeuerwehr'])
        ->and($rows['Vorstand Vorstandssitzung'])->toMatchArray(['date' => '2027-04-13', 'start' => '19:00', 'end' => '21:30', 'audience' => 'Vorstand'])
        ->and($rows['Vorstand Übungsdienst'])->toMatchArray(['date' => '2027-04-04', 'start' => '09:30']);
    // The contact and the note under the table are not kept at all
    expect(collect($read['rows'])->pluck('title')->all())->not->toContain('Wehrführer')
        ->and(json_encode($read))->not->toContain('Blaulicht')->not->toContain('Abmelden');
});

test('a crafted Excel file whose rows claim a huge number of columns is refused before it is read', function (string $spans) {
    $path = dienstplanXlsx();
    $zip = new ZipArchive;
    $zip->open($path);
    $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    $crafted = preg_replace('/<row r="1"( spans="[^"]*")?/', '<row r="1" spans="'.$spans.'"', $sheet, 1, $count);
    expect($count)->toBe(1);
    $zip->addFromString('xl/worksheets/sheet1.xml', $crafted);
    $zip->close();

    expect(fn () => app(ScheduleReader::class)->read($path, 'xlsx'))->toThrow(ValidationException::class, 'nicht als Excel-Tabelle');
})->with(['1:2000000000', '1:16385', '1:-5', '1:&#50;000000000']);

test('times and dates in the forms plans use', function () {
    $reader = new ScheduleReader;

    expect($reader->times('19:00'))->toBe(['19:00', null])
        ->and($reader->times('19.30 Uhr'))->toBe(['19:30', null])
        ->and($reader->times('ca. 9 Uhr'))->toBe(['09:00', null])
        ->and($reader->times('18:00 - 21:00'))->toBe(['18:00', '21:00'])
        ->and($reader->times('24 Std. vorher'))->toBe([null, null])
        ->and($reader->times(0.8125))->toBe(['19:30', null])
        ->and($reader->date('So, 03.01.2027'))->toBe('2027-01-03')
        ->and($reader->date('3.1.27'))->toBe('2027-01-03')
        ->and($reader->date('2027-02-30'))->toBeNull()
        ->and($reader->date('Abmelden ist Pflicht'))->toBeNull();
});

test('uploading only makes a draft: statuses, guessed mappings, nothing in the Kalender or Übungsdienstplaner', function () {
    $import = $this->imports->upload($this->admin, dienstplanUpload());

    // no Zielgruppe for "Alle Mitglieder" yet: the row can't be taken over until one is chosen
    $party = fn () => $import->rows()->where('title', 'Kameradschaftsabend')->sole();
    expect($party())->status->toBe('error')->include->toBeFalse()->note->toContain('Zielgruppe');
    forEveryone($import);

    expect(Event::count())->toBe(0)->and(Service::count())->toBe(0)
        ->and($import->status)->toBe('draft');
    $rows = $import->rows()->get()->keyBy(fn ($r) => $r->sheet.' '.$r->title.' '.$r->date->toDateString());
    expect($rows['Mitglieder Übungsdienst 2027-04-04'])->status->toBe('new')->include->toBeTrue()
        ->and($rows['Vorstand Übungsdienst 2027-04-04'])->status->toBe('duplicate')->include->toBeFalse()
        ->and($rows['Mitglieder Übungsdienst 2027-01-10'])->status->toBe('past')->include->toBeFalse()
        ->and($rows['Mitglieder Kameradschaftsabend 2027-04-16'])->status->toBe('new')->note->toContain('ganztägig');

    $mappings = $import->refresh()->mappings;
    expect($mappings['title']['übungsdienst'])->toBe('target:uebungsdienste')
        ->and($mappings['title']['vorstandssitzung'])->toBe('type:dienst')
        ->and($mappings['title']['kameradschaftsabend'])->toBe('type:veranstaltung')
        ->and($mappings['audience']['aktive'])->toBe(['g:'.$this->active->id])
        ->and($mappings['audience']['aktive + jugendfeuerwehr'])->toBe(['g:'.$this->active->id, 'g:'.$this->youth->id])
        ->and($mappings['audience']['vorstand'])->toBe(['f:'.$this->board->id])
        ->and($mappings['audience']['alle mitglieder'])->toBe([ScheduleImportService::ALL])
        ->and($mappings['dress']['einsatzkleidung'])->toBe([$this->turnout->id])
        ->and($mappings['dress']['privat'])->toBe([]);
});

test('applying creates Termine and Übungsdienste without any notification, Übungsdienste stay unannounced', function () {
    $import = forEveryone($this->imports->upload($this->admin, dienstplanUpload()));
    $result = $this->imports->apply($this->admin, $import);

    expect($result)->toBe(['created' => 6, 'failed' => 0]);
    Notification::assertNothingSent();

    $service = Service::sole();
    expect($service->date->toDateString())->toBe('2027-04-04')
        ->and($service->starts_at)->toBe('09:30')
        ->and($service->announced_at)->toBeNull()
        ->and($service->group_ids)->toBe([$this->active->id])
        ->and($service->place_id)->toBe($this->station->id)
        ->and($service->dress_code_ids)->toBe([$this->turnout->id])
        ->and($service->organizer)->toBe('Vorstand');

    $party = Event::where('title', 'Kameradschaftsabend')->sole();
    expect($party->all_day)->toBeTrue()->and($party->type)->toBe('veranstaltung')
        ->and($party->description)->toBe(ScheduleImportService::NO_TIME_NOTE)
        ->and($party->groups()->count())->toBe(0);
    $fire = Event::where('title', 'Maifeuer')->sole();
    expect($fire->starts_at->copy()->setTimezone('Europe/Berlin')->format('Y-m-d H:i'))->toBe('2027-04-24 19:00')
        ->and($fire->ends_at->copy()->setTimezone('Europe/Berlin')->format('H:i'))->toBe('21:00')
        ->and($fire->groups()->pluck('groups.id')->sort()->values()->all())->toBe([$this->active->id, $this->youth->id]);
    $board = Event::where('title', 'Vorstandssitzung')->sole();
    expect($board->type)->toBe('dienst')->and($board->functions()->pluck('member_functions.id')->all())->toBe([$this->board->id])
        ->and($board->ends_at->copy()->setTimezone('Europe/Berlin')->format('H:i'))->toBe('21:30');
    // The Kalender shows the Übungsdienst through the planner's own Termin
    expect(Event::where('managed_by', 'uebungsdienste')->count())->toBe(1)
        ->and($import->refresh()->status)->toBe('applied')
        ->and(json_decode((string) Setting::get(ScheduleImportService::MAPPINGS_SETTING), true)['title']['vorstandssitzung'])->toBe('type:dienst');

    // Applied is applied: no second run, no more changes
    expect(fn () => $this->imports->apply($this->admin, $import))->toThrow(ValidationException::class);
});

test('importing the same plan again marks everything as already there', function () {
    $this->imports->apply($this->admin, forEveryone($this->imports->upload($this->admin, dienstplanUpload())));
    // the choice "Alle Kameraden" is remembered for the next plan
    $again = $this->imports->upload($this->admin, dienstplanUpload());
    expect($again->mappings['audience']['alle mitglieder'])->toBe([ScheduleImportService::ALL]);

    $rows = $again->rows()->where('sheet', 'Mitglieder')->where('date', '>=', '2027-04-01')->get();
    expect($rows->pluck('status')->unique()->all())->toBe(['exists'])
        ->and($rows->where('include', true))->toHaveCount(0);

    $this->imports->apply($this->admin, $again);
    expect(Event::count())->toBe(6)->and(Service::count())->toBe(1);
});

test('what a row becomes: per Dienst name for all of them, or for a single row; corrections are rechecked', function () {
    $import = $this->imports->upload($this->admin, dienstplanUpload());
    $rows = fn () => $import->rows()->get()->keyBy(fn ($r) => $r->sheet.' '.$r->title.' '.$r->date->toDateString());

    $this->imports->setMapping($this->admin, $import, 'title', 'Übungsdienst', 'type:uebung');
    $this->imports->setMapping($this->admin, $import, 'audience', 'alle mitglieder', ['g:'.$this->active->id, 'g:99999']);
    $party = $rows()['Mitglieder Kameradschaftsabend 2027-04-16'];
    $this->imports->updateRow($this->admin, $import, $party->id, ['date' => '2027-04-17', 'start' => '19:00', 'end' => '', 'title' => 'Kameradschaftsabend', 'location' => 'Musterstadt', 'target' => 'type:dienst']);
    // the Vorstand copy of the Übungsdienst at another time is no duplicate any more
    $copy = $rows()['Vorstand Übungsdienst 2027-04-04'];
    $this->imports->updateRow($this->admin, $import, $copy->id, ['date' => '2027-04-04', 'start' => '18:00', 'title' => 'Übungsdienst', 'target' => '']);
    expect($rows()['Vorstand Übungsdienst 2027-04-04'])->status->toBe('new')->include->toBeTrue();
    $this->imports->setInclude($this->admin, $import, $copy->id, false);

    expect(fn () => $this->imports->updateRow($this->admin, $import, $party->id, ['date' => '2027-02-30', 'start' => '7 Uhr', 'title' => '']))
        ->toThrow(ValidationException::class);
    expect($import->refresh()->mappings['audience']['alle mitglieder'])->toBe(['g:'.$this->active->id]);

    $this->imports->apply($this->admin, $import);
    expect(Service::count())->toBe(0)
        ->and(Event::where('title', 'Übungsdienst')->sole()->type)->toBe('uebung');
    $saved = Event::where('title', 'Kameradschaftsabend')->sole();
    expect($saved->type)->toBe('dienst')->and($saved->all_day)->toBeFalse()
        ->and($saved->starts_at->copy()->setTimezone('Europe/Berlin')->format('Y-m-d H:i'))->toBe('2027-04-17 19:00')
        ->and($saved->groups()->pluck('groups.id')->all())->toBe([$this->active->id]);
});

test('undo removes what nobody worked on and keeps Termine with Rückmeldungen', function () {
    $import = forEveryone($this->imports->upload($this->admin, dienstplanUpload()));
    $this->imports->apply($this->admin, $import);
    $party = Event::where('title', 'Kameradschaftsabend')->sole();
    $party->update(['rsvp' => true]);
    app(EventService::class)->respond($party, $this->hanna, 'yes');

    expect($this->imports->undo($this->admin, $import))->toBe(['removed' => 5, 'kept' => 1]);
    expect(Event::pluck('title')->all())->toBe(['Kameradschaftsabend'])
        ->and(Service::count())->toBe(0)
        ->and($import->refresh()->status)->toBe('undone');
    Notification::assertNothingSent();
});

test('a Terminverwalter without Übungsdienste planning gets Termine only', function () {
    $manager = kalenderUser('terminverwalter', ['name' => 'Tina Termin']);
    $import = $this->imports->upload($manager, dienstplanUpload());

    expect($this->imports->targetOptions($manager))->not->toHaveKey('target:uebungsdienste')
        ->and($import->refresh()->mappings['title']['übungsdienst'])->toBe('type:uebung');
    $this->imports->apply($manager, $import);
    expect(Service::count())->toBe(0)->and(Event::where('title', 'Übungsdienst')->count())->toBe(1);
});

test('only Terminverwalter and admins import', function () {
    $this->actingAs($this->hanna)->get(route('kalender.import'))->assertForbidden();
    expect(fn () => $this->imports->upload($this->hanna, dienstplanUpload()))->toThrow(HttpException::class);

    $import = $this->imports->upload($this->admin, dienstplanUpload());
    $this->actingAs($this->hanna)->get(route('kalender.import.show', $import))->assertForbidden();
    Livewire::actingAs($this->hanna)->test(ScheduleImportReview::class, ['import' => $import])->assertForbidden();
});

test('CSV with semicolons, as Excel saves it in Germany', function () {
    $path = tempnam(sys_get_temp_dir(), 'plan').'.csv';
    file_put_contents($path, "Datum;Uhrzeit;Termin;Ort;Zielgruppe\n03.05.2027;19:00;Übungsdienst;Gerätehaus Musterstadt;Jugendfeuerwehr\n08.05.2027;;Ausflug;Musterstadt;Jugendfeuerwehr\n;;Änderungen vorbehalten;;\n");

    $import = $this->imports->upload($this->admin, dienstplanUpload($path, 'jf-2027.csv'));
    expect($import->rows()->count())->toBe(2)
        ->and($import->refresh()->mappings['audience']['jugendfeuerwehr'])->toBe(['g:'.$this->youth->id]);
    $this->imports->apply($this->admin, $import);
    // A Dienst of the Jugendfeuerwehr belongs to it
    expect(Service::sole()->owner_group_id)->toBe($this->youth->id);
});

test('a file without the headings is refused', function () {
    $path = tempnam(sys_get_temp_dir(), 'plan').'.csv';
    file_put_contents($path, "a;b;c\n1;2;3\n");

    expect(fn () => $this->imports->upload($this->admin, dienstplanUpload($path, 'liste.csv')))->toThrow(ValidationException::class);
    expect(ScheduleImport::count())->toBe(0);
});

test('the pages: upload, check with "Wird zu", apply, undo', function () {
    $form = Livewire::actingAs($this->admin)->test(ScheduleImports::class);
    // Livewire's temporary upload loses its meta file under a frozen clock: upload at real time
    $now = Carbon::now();
    Carbon::setTestNow();
    $form->set('file', UploadedFile::fake()->createWithContent('dienstplan-2027.xlsx', (string) file_get_contents(dienstplanXlsx())));
    Carbon::setTestNow($now);
    $form->call('importPlan')->assertHasNoErrors()
        ->assertRedirect(route('kalender.import.show', ScheduleImport::sole()));
    $import = ScheduleImport::sole();
    $party = $import->rows()->where('title', 'Kameradschaftsabend')->sole();

    $this->actingAs($this->admin)->get(route('kalender.import'))->assertOk()->assertSee('dienstplan-2027.xlsx');
    $this->actingAs($this->admin)->get(route('kalender.import.show', $import))->assertOk()
        ->assertSee('Noch ist nichts angelegt')->assertSee('Wird zu')->assertSee('Übungsdienstplaner')->assertSee('doppelt in der Datei');

    Livewire::actingAs($this->admin)->test(ScheduleImportReview::class, ['import' => $import])
        ->call('setRowTarget', $party->id, 'type:dienst')
        ->call('toggleAudience', 'aktive', 'g:'.$this->youth->id)
        ->call('toggleAudience', 'alle mitglieder', ScheduleImportService::ALL)
        ->call('apply')->assertSee('6 übernommen')->assertSee('Es wurde niemand benachrichtigt')->assertSee('Zum Übungsdienstplaner')
        ->call('undo')->assertSee('6 entfernt');

    Notification::assertNothingSent();
    expect(Event::count())->toBe(0)->and($import->refresh()->mappings['audience']['aktive'])->toBe(['g:'.$this->active->id, 'g:'.$this->youth->id]);
});
