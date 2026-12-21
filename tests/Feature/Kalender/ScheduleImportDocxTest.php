<?php

use App\Models\Group;
use App\Models\MemberFunction;
use App\Models\Module;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Kalender\src\Livewire\ScheduleImportReview;
use Modules\Kalender\src\Models\Event;
use Modules\Kalender\src\Models\ScheduleImport;
use Modules\Kalender\src\Services\ScheduleImportService;
use Modules\Kalender\src\Support\ScheduleReader;
use Modules\Uebungsdienste\src\Models\Service;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__.'/Helpers.php';

/**
 * A minimal Word file: paragraphs, then tables. A cell is a string (lines become paragraphs) or
 * ['text' => …, 'span' => n] / ['text' => …, 'merge' => 'restart'|'continue'].
 *
 * @param  list<string>  $before
 * @param  list<list<list<string|array<string, mixed>>>>  $tables
 */
function wordPlan(array $before, array $tables, array $after = []): string
{
    $w = fn (string $text) => htmlspecialchars($text, ENT_XML1);
    $paragraph = fn (string $text) => '<w:p><w:r><w:t xml:space="preserve">'.$w($text).'</w:t></w:r></w:p>';
    $body = implode('', array_map($paragraph, $before));
    foreach ($tables as $table) {
        $columns = max(array_map(fn ($row) => array_sum(array_map(fn ($c) => is_array($c) ? ($c['span'] ?? 1) : 1, $row)), $table));
        $body .= '<w:tbl><w:tblPr/><w:tblGrid>'.str_repeat('<w:gridCol w:w="3000"/>', $columns).'</w:tblGrid>';
        foreach ($table as $row) {
            $body .= '<w:tr>';
            foreach ($row as $cell) {
                $cell = is_array($cell) ? $cell : ['text' => $cell];
                $props = (isset($cell['span']) ? '<w:gridSpan w:val="'.$cell['span'].'"/>' : '')
                    .(isset($cell['merge']) ? ($cell['merge'] === 'restart' ? '<w:vMerge w:val="restart"/>' : '<w:vMerge/>') : '');
                $lines = explode("\n", $cell['text'] ?? '');
                $body .= '<w:tc><w:tcPr>'.$props.'</w:tcPr>'.implode('', array_map($paragraph, $lines)).'</w:tc>';
            }
            $body .= '</w:tr>';
        }
        $body .= '</w:tbl>';
    }
    $body .= implode('', array_map($paragraph, $after));

    $path = tempnam(sys_get_temp_dir(), 'plan').'.docx';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
    $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body.'<w:sectPr/></w:body></w:document>');
    $zip->close();

    return $path;
}

/**
 * The plan of a Jugendfeuerwehr as it comes from Word: a letter with "Dienstbeginn", one table per half
 * of the page, no heading row, month lines, date | weekday | Dienst with further lines in the cell, ranges
 * for holidays and the Zeltlager. Only invented data (FF Musterstadt).
 */
function jugendPlanDocx(): string
{
    return wordPlan(
        ['An die Mitglieder und Eltern der Jugendfeuerwehr Musterstadt', 'Dienstbeginn ist 18:30! Bitte pünktlich sein.', 'Dienstplan 1/2027'],
        [
            [
                [['text' => 'April', 'span' => 3]],
                ['07.04.2027', 'Mittwoch', "Übungsdienst\nAusarbeitung vom Jugendausschuss"],
                ['10.04.2027', 'Samstag', "Jahreshauptversammlung Gerätehaus Musterstadt\nTreffen 10:45 am Gerätehaus\nKleidung JF-Shirt, dunkle Hose"],
                ['14.04.2027', 'Mittwoch', 'Vorstandssitzung Jugendausschuss 18:00'],
                ['14.04.2027', 'Mittwoch', 'Übungsdienst'],
                ['', '', ''],
                [['text' => 'Mai', 'span' => 3]],
                ['01.05.2027', 'Samstag', 'Maifeuer Musterstadt Treffen 15:00'],
                ['12.05.2027-16.05.2027', 'Mittwoch bis Sonntag', 'Zeltlager (Infos folgen)'],
            ],
            [
                [['text' => 'Juni', 'span' => 3]],
                ['09.06.2027', 'Mittwoch', 'Übungsdienst'],
                ['19.06.2027', 'Samstag', 'Kreiswettbewerb Nachbarstadt / Uhrzeiten folgen'],
                ['03.07.-14.08.2027', 'Ferien', 'Kein Übungsdienst'],
            ],
        ],
        ['Änderungen vorbehalten, Termine vom Kreis folgen.'],
    );
}

function wordUpload(string $path, string $name = 'Dienstplan 1-2027 Mitglieder.docx'): UploadedFile
{
    return new UploadedFile($path, $name, null, null, true);
}

beforeEach(function () {
    Module::whereIn('key', ['kalender', 'uebungsdienste'])->update(['is_active' => true]);
    Cache::forget('modules_active_keys');
    Notification::fake();
    $this->travelTo(Carbon::parse('2027-03-10 12:00', 'Europe/Berlin'));

    $this->admin = User::factory()->admin()->create(['name' => 'Anna Admin']);
    $this->youth = Group::create(['name' => 'Jugendfeuerwehr', 'sort_order' => 1]);
    $this->imports = app(ScheduleImportService::class);
});

test('a Word plan without heading row: date and Dienst column found by their contents, month lines left out', function () {
    $read = (new ScheduleReader)->read(jugendPlanDocx(), 'docx');

    expect(collect($read['sheets'])->pluck('rows', 'name')->all())->toBe(['Tabelle 1' => 6, 'Tabelle 2' => 3])
        ->and($read['sheets'][0]['note'])->toContain('Datum aus Spalte 1, Dienst aus Spalte 3')
        // the second table takes the columns of the first
        ->and($read['sheets'][1]['note'])->toBeNull();
    $rows = collect($read['rows'])->keyBy(fn ($r) => $r['date'].' '.$r['title']);

    // further lines become the details, "Kleidung …" the Anzug, the time in the cell the start
    expect($rows['2027-04-07 Übungsdienst'])->toMatchArray(['start' => '18:30', 'details' => 'Ausarbeitung vom Jugendausschuss', 'end_date' => null])
        ->and($rows['2027-04-10 Jahreshauptversammlung Gerätehaus Musterstadt'])->toMatchArray(['start' => '10:45', 'details' => 'Treffen 10:45 am Gerätehaus', 'dress' => 'JF-Shirt, dunkle Hose'])
        // a time at the end of the title is taken off and is the start; "Dienstbeginn" is not used for it
        ->and($rows['2027-04-14 Vorstandssitzung Jugendausschuss'])->toMatchArray(['start' => '18:00'])
        ->and($rows['2027-04-14 Übungsdienst'])->toMatchArray(['start' => '18:30'])
        ->and($rows['2027-05-01 Maifeuer Musterstadt'])->toMatchArray(['start' => '15:00'])
        // ranges are Termine over several days, without "Dienstbeginn"
        ->and($rows['2027-05-12 Zeltlager (Infos folgen)'])->toMatchArray(['end_date' => '2027-05-16', 'start' => null])
        ->and($rows['2027-07-03 Kein Übungsdienst'])->toMatchArray(['end_date' => '2027-08-14', 'start' => null])
        ->and($rows['2027-06-19 Kreiswettbewerb Nachbarstadt / Uhrzeiten folgen'])->toMatchArray(['start' => null]);
    expect(json_encode($read))->not->toContain('April')->not->toContain('vorbehalten');
});

test('a Word table with heading row and merged cells', function () {
    $path = wordPlan([], [[
        ['Datum', 'Uhrzeit', 'Termin', 'Ort', 'Teilnehmer'],
        ['So, 04.04.2027', '09:30 - 12:00', 'Übungsdienst', ['text' => 'Gerätehaus Musterstadt', 'merge' => 'restart'], 'Jugendfeuerwehr'],
        ['Mi, 07.04.2027', '18:30', 'Erste Hilfe', ['merge' => 'continue'], 'Jugendfeuerwehr'],
        [['text' => 'Osterferien', 'span' => 5]],
        ['21.04.2027', '19 Uhr', 'Elternabend', 'Gerätehaus Musterstadt', 'Eltern'],
    ]]);
    $read = (new ScheduleReader)->read($path, 'docx');
    $rows = collect($read['rows'])->keyBy('title');

    expect($read['rows'])->toHaveCount(3)
        ->and($rows['Übungsdienst'])->toMatchArray(['date' => '2027-04-04', 'start' => '09:30', 'end' => '12:00', 'location' => 'Gerätehaus Musterstadt', 'audience' => 'Jugendfeuerwehr'])
        // the cell merged downwards counts for the line below too
        ->and($rows['Erste Hilfe'])->toMatchArray(['date' => '2027-04-07', 'start' => '18:30', 'location' => 'Gerätehaus Musterstadt'])
        ->and($rows['Elternabend'])->toMatchArray(['start' => '19:00']);
});

test('date ranges in the forms plans use', function () {
    $reader = new ScheduleReader;

    expect($reader->dateRange('30.03.2027-10.04.2027'))->toBe(['2027-03-30', '2027-04-10'])
        ->and($reader->dateRange('30.03.-10.04.2027'))->toBe(['2027-03-30', '2027-04-10'])
        ->and($reader->dateRange('05.-09.05.2027'))->toBe(['2027-05-05', '2027-05-09'])
        ->and($reader->dateRange('05.05.2027 bis 09.05.2027'))->toBe(['2027-05-05', '2027-05-09'])
        ->and($reader->dateRange('09.05.2027'))->toBe(['2027-05-09', null])
        // backwards or longer than a quarter: one day only
        ->and($reader->dateRange('09.05.2027-05.05.2027'))->toBe(['2027-05-09', null])
        ->and($reader->dateRange('01.01.2027-31.12.2027'))->toBe(['2027-01-01', null]);
});

test('applying a Word plan: Übungsdienste with Hinweise, Termine with details and over several days, nobody told', function () {
    $import = $this->imports->upload($this->admin, wordUpload(jugendPlanDocx()));
    expect($import->rows()->count())->toBe(9)
        // a Word plan has no Teilnehmer column: nothing can be taken over before the Zielgruppe is chosen
        ->and($import->rows()->where('status', 'error')->count())->toBe(9);
    $this->imports->setMapping($this->admin, $import, 'audience', '', ['g:'.$this->youth->id]);
    expect($import->rows()->where('status', 'new')->where('include', true)->count())->toBe(9);

    $result = $this->imports->apply($this->admin, $import);
    expect($result['failed'])->toBe(0)->and($result['created'])->toBe(9);
    Notification::assertNothingSent();

    $first = Service::whereDate('date', '2027-04-07')->sole();
    expect($first->starts_at)->toBe('18:30')->and($first->hints)->toBe('Ausarbeitung vom Jugendausschuss')
        ->and($first->announced_at)->toBeNull();
    // "Kein Übungsdienst" in the holidays is a note in the Kalender, not a Dienst
    expect(Service::count())->toBe(3)
        ->and(Event::where('title', 'Kein Übungsdienst')->sole()->type)->toBe('sonstiges');

    expect($first->group_ids)->toBe([$this->youth->id]);
    $camp = Event::where('title', 'Zeltlager (Infos folgen)')->sole();
    expect($camp->groups()->pluck('groups.id')->all())->toBe([$this->youth->id])
        ->and($camp->all_day)->toBeTrue()
        ->and($camp->starts_at->copy()->setTimezone('Europe/Berlin')->toDateString())->toBe('2027-05-12')
        ->and($camp->ends_at->copy()->setTimezone('Europe/Berlin')->toDateString())->toBe('2027-05-17');
    $meeting = Event::where('title', 'Jahreshauptversammlung Gerätehaus Musterstadt')->sole();
    expect($meeting->starts_at->copy()->setTimezone('Europe/Berlin')->format('H:i'))->toBe('10:45')
        ->and($meeting->description)->toBe('Treffen 10:45 am Gerätehaus');
});

test('Zielgruppe per row in the list: choose rows, set; the rest stays by Teilnehmer', function () {
    $import = $this->imports->upload($this->admin, wordUpload(jugendPlanDocx()));
    $board = MemberFunction::create(['name' => 'Jugendausschuss']);
    $rows = $import->rows()->get()->keyBy(fn ($r) => $r->date->toDateString().' '.$r->title);
    $sitting = $rows['2027-04-14 Vorstandssitzung Jugendausschuss'];
    $meeting = $rows['2027-04-10 Jahreshauptversammlung Gerätehaus Musterstadt'];

    $page = Livewire::actingAs($this->admin)->test(ScheduleImportReview::class, ['import' => $import])
        ->assertSee('fehlt')
        // the sitting is only for the Jugendausschuss, the Jahreshauptversammlung for the whole Wehr
        ->set('selected', [$sitting->id])->set('bulkAudience', ['f:'.$board->id])->call('setAudience')
        ->assertSee('Zielgruppe für 1 Zeilen gesetzt')->assertSet('selected', [])
        ->set('selected', [$meeting->id])->set('bulkAudience', [ScheduleImportService::ALL])->call('setAudience');
    expect($sitting->refresh()->status)->toBe('new')->and($sitting->include)->toBeTrue()
        ->and($sitting->audience_ids)->toBe(['f:'.$board->id])
        ->and($meeting->refresh()->status)->toBe('new');

    // "Ohne Zielgruppe" + "Alle in dieser Ansicht auswählen" takes the remaining seven
    $page->set('filter', 'audience')->call('selectVisible')->assertCount('selected', 7)
        ->set('bulkAudience', ['g:'.$this->youth->id])->call('setAudience')->assertSee('Zielgruppe für 7 Zeilen gesetzt');
    expect($import->rows()->where('status', 'error')->count())->toBe(0);

    $this->imports->apply($this->admin, $import);
    expect(Event::where('title', 'Vorstandssitzung Jugendausschuss')->sole()->functions()->pluck('member_functions.id')->all())->toBe([$board->id])
        ->and(Event::where('title', 'Vorstandssitzung Jugendausschuss')->sole()->groups()->count())->toBe(0)
        ->and(Event::where('title', 'Jahreshauptversammlung Gerätehaus Musterstadt')->sole()->groups()->count())->toBe(0)
        ->and(Service::whereDate('date', '2027-04-07')->sole()->group_ids)->toBe([$this->youth->id]);

    // a row can go back to the Teilnehmer value (none here: then it is missing again)
    $draft = $this->imports->upload($this->admin, wordUpload(jugendPlanDocx()));
    $row = $draft->rows()->orderBy('id')->first();
    $this->imports->setRowsAudience($this->admin, $draft, [$row->id], ['g:'.$this->youth->id]);
    $this->imports->setRowsAudience($this->admin, $draft, [$row->id], []);
    expect($row->refresh()->audience_ids)->toBeNull();
});

test('Termine imported without Zielgruppe get one afterwards in the list, per Termin, without anyone being told', function () {
    $import = $this->imports->upload($this->admin, wordUpload(jugendPlanDocx()));
    $this->imports->setMapping($this->admin, $import, 'audience', '', ['g:'.$this->youth->id]);
    $this->imports->setMapping($this->admin, $import, 'title', 'Übungsdienst', 'type:uebung');
    $this->imports->apply($this->admin, $import);
    // as imports did before the Zielgruppe was required: Termine open to everyone
    Event::all()->each(fn (Event $e) => $e->groups()->sync([]));
    $board = MemberFunction::create(['name' => 'Jugendausschuss']);
    $sitting = $import->rows()->where('title', 'Vorstandssitzung Jugendausschuss')->sole();

    expect($this->imports->withoutAudience($import->refresh()))->toHaveCount(9);
    $page = Livewire::actingAs($this->admin)->test(ScheduleImportReview::class, ['import' => $import])
        ->assertSee('9 Termine dieses Imports haben keine Zielgruppe')
        ->set('selected', [$sitting->id])->set('bulkAudience', ['f:'.$board->id])->call('setAudience')
        ->assertSee('1 Termine haben jetzt diese Zielgruppe');
    expect($this->imports->withoutAudience($import))->toHaveCount(8);

    $page->set('filter', 'audience')->call('selectVisible')->assertCount('selected', 8)
        ->set('bulkAudience', ['g:'.$this->youth->id])->call('setAudience')->assertSee('8 Termine haben jetzt diese Zielgruppe');
    expect($this->imports->withoutAudience($import))->toHaveCount(0)
        ->and(Event::where('title', 'Vorstandssitzung Jugendausschuss')->sole()->functions()->pluck('member_functions.id')->all())->toBe([$board->id])
        ->and(Event::where('title', 'Übungsdienst')->first()->groups()->pluck('groups.id')->all())->toBe([$this->youth->id]);
    Notification::assertNothingSent();

    // nothing chosen is refused after "Übernehmen"; "Rückgängig" still sees the Termine as untouched
    expect(fn () => $this->imports->setRowsAudience($this->admin, $import, [$sitting->id], []))->toThrow(ValidationException::class);
    expect($this->imports->undo($this->admin, $import)['removed'])->toBe(9);
    expect(fn () => $this->imports->setRowsAudience($this->admin, $import->refresh(), [$sitting->id], ['g:'.$this->youth->id]))->toThrow(HttpException::class);
});

test('a range can be corrected in the review', function () {
    $import = $this->imports->upload($this->admin, wordUpload(jugendPlanDocx()));
    $row = $import->rows()->where('title', 'Zeltlager (Infos folgen)')->sole();

    expect($row->dateLabel())->toContain('12.05.2027')->toContain('16.05.2027');
    $this->imports->updateRow($this->admin, $import, $row->id, ['date' => '2027-05-12', 'end_date' => '2027-05-15', 'title' => 'Zeltlager']);
    expect($row->refresh()->end_date->toDateString())->toBe('2027-05-15');

    expect(fn () => $this->imports->updateRow($this->admin, $import, $row->id, ['date' => '2027-05-12', 'end_date' => '2027-05-10', 'title' => 'Zeltlager']))
        ->toThrow(ValidationException::class);
});

test('Word files that are no plan are refused', function () {
    $noTable = wordPlan(['Liebe Eltern,', 'der Dienstplan folgt.'], []);
    expect(fn () => $this->imports->upload($this->admin, wordUpload($noTable)))->toThrow(ValidationException::class);

    $broken = tempnam(sys_get_temp_dir(), 'plan').'.docx';
    file_put_contents($broken, 'kein Word-Dokument');
    expect(fn () => $this->imports->upload($this->admin, wordUpload($broken)))->toThrow(ValidationException::class);

    // a table without any dates
    $names = wordPlan([], [[['Name', 'Funktion'], ['Hanna Hydrant', 'Jugendwartin']]]);
    expect(fn () => $this->imports->upload($this->admin, wordUpload($names)))->toThrow(ValidationException::class);
    expect(ScheduleImport::count())->toBe(0);
});
