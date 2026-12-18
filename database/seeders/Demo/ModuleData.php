<?php

namespace Database\Seeders\Demo;

use Illuminate\Support\Carbon;
use Modules\Atemschutz\src\Models\Operation;
use Modules\Atemschutz\src\Models\Reading;
use Modules\Atemschutz\src\Models\Team;
use Modules\Atemschutz\src\Models\Training;
use Modules\Atemschutz\src\Models\Warning;
use Modules\Atemschutz\src\Models\Wearer;
use Modules\Aufgaben\src\Models\Task;
use Modules\Ausruestung\src\Models\Category as EquipmentCategory;
use Modules\Ausruestung\src\Models\Equipment;
use Modules\Einsatzbericht\src\Models\CrewMember;
use Modules\Einsatzbericht\src\Models\Report;
use Modules\Einsatzbericht\src\Models\ReportVehicle;
use Modules\Fahrtenbuch\src\Models\Trip;
use Modules\Fahrzeugbuchung\src\Models\Booking;
use Modules\Fahrzeugbuchung\src\Models\Vehicle;
use Modules\Fahrzeuge\src\Models\Deadline;
use Modules\Fahrzeuge\src\Models\Profile;
use Modules\Finanzen\src\Models\CostCenter;
use Modules\Finanzen\src\Models\Entry;
use Modules\Kalender\src\Models\Event;
use Modules\Kalender\src\Models\Response;
use Modules\Kalender\src\Services\EventService;
use Modules\Kleiderkammer\src\Models\ItemCategory;
use Modules\Kleiderkammer\src\Models\ItemType;
use Modules\Kleiderkammer\src\Models\Size;
use Modules\Kleiderkammer\src\Models\Stock;
use Modules\Lehrgaenge\src\Models\Course;
use Modules\Lehrgaenge\src\Models\Record;
use Modules\Maengelmanagement\src\Models\Defect;
use Modules\Mitteilungen\src\Models\Announcement;
use Modules\Schluessel\src\Models\Key;
use Modules\Uebungsdienste\src\Models\Service;
use Modules\Uebungsdienste\src\Services\CalendarLink;
use Modules\Warnungen\src\Models\Warning as OfficialWarning;
use Modules\Warnungen\src\Services\WarningService;
use Modules\Wasserkarte\src\Models\Source;

/**
 * The module part of the demo Wehr. Seeded directly (not through the services), so no notification is
 * created for data that only pretends to have a history.
 */
class ModuleData
{
    /** @var array<string, Vehicle> */
    private array $vehicles = [];

    public function __construct(private readonly DemoSeeder $demo) {}

    public function run(): void
    {
        $this->vehicles();
        $this->bookings();
        $this->calendar();
        $this->exerciseServices();
        $this->announcements();
        $this->defects();
        $this->reports();
        $this->breathingApparatus();
        $this->courses();
        $this->clothing();
        $this->equipment();
        $this->water();
        $this->keys();
        $this->finance();
        $this->trips();
        $this->tasks();
        $this->warnings();
    }

    private function u(string $key): int
    {
        return $this->demo->users[$key]->id;
    }

    private function vehicles(): void
    {
        // Invented call signs and plates in the style of the region-free examples (CLAUDE.md)
        $fleet = [
            'hlf' => ['HLF 20', 'HLF', '#dc2626', 'Hilfeleistungslöschgruppenfahrzeug', 'Florian Musterstadt 1/44-1', 'MS-FW 112', 'loesch', 'C', 2016, 9, 2000, 'ready'],
            'tsf' => ['TSF-W', 'TSF', '#ea580c', 'Tragkraftspritzenfahrzeug Wasser', 'Florian Musterstadt 1/48-1', 'MS-FW 113', 'loesch', 'C1', 2009, 6, 750, 'limited'],
            'mtw' => ['MTW', 'MTW', '#2563eb', 'Mannschaftstransportwagen', 'Florian Musterstadt 1/19-1', 'MS-FW 119', 'transport', 'B', 2019, 9, null, 'ready'],
            'anh' => ['JF-Anhänger', 'Anh', '#16a34a', 'Anhänger der Jugendfeuerwehr', null, 'MS-FW 120', 'anhaenger', 'BE', 2014, null, null, 'ready'],
        ];
        $sort = 0;
        foreach ($fleet as $key => [$name, $short, $color, $description, $call, $plate, $category, $class, $year, $crew, $water, $status]) {
            $vehicle = Vehicle::create(['name' => $name, 'short_name' => $short, 'color' => $color, 'description' => $description,
                'type' => $key === 'anh' ? 'trailer' : 'truck', 'is_active' => true, 'sort_order' => ++$sort]);
            Profile::create(['vehicle_id' => $vehicle->id, 'call_sign' => $call, 'license_plate' => $plate, 'category' => $category,
                'license_class' => $class, 'year_built' => $year, 'crew' => $crew, 'water_liters' => $water,
                'mileage_km' => $key === 'anh' ? null : 12000 + 9000 * $sort, 'mileage_on' => now()->subDays(3)->toDateString(),
                'status' => $status, 'status_note' => $status === 'limited' ? 'Blaulicht hinten links defekt, Mangel gemeldet' : null,
                'status_changed_at' => now()->subDays(2)]);
            $this->vehicles[$key] = $vehicle;
        }

        $today = now('Europe/Berlin')->startOfDay();
        Deadline::create(['vehicle_id' => $this->vehicles['hlf']->id, 'title' => 'Hauptuntersuchung (HU)', 'interval_months' => 12,
            'due_on' => $today->copy()->addDays(20)->toDateString(), 'lead_days' => 30, 'is_active' => true]);
        Deadline::create(['vehicle_id' => $this->vehicles['tsf']->id, 'title' => 'Prüfung der Tragkraftspritze', 'interval_months' => 12,
            'due_on' => $today->copy()->subDays(5)->toDateString(), 'lead_days' => 30, 'is_active' => true]);
        Deadline::create(['vehicle_id' => $this->vehicles['mtw']->id, 'title' => 'Hauptuntersuchung (HU)', 'interval_months' => 24,
            'due_on' => $today->copy()->addMonths(9)->toDateString(), 'lead_days' => 30, 'is_active' => true]);
    }

    private function bookings(): void
    {
        $at = DemoSeeder::at(...);
        $bookings = [
            ['mtw', 'jana', 2, '17:00', 2, '21:00', 'Jugendfeuerwehr: Ausflug zur Kreisfeuerwehrzentrale', 'Kreisfeuerwehrzentrale'],
            ['mtw', 'sabine', 5, '08:00', 5, '16:00', 'Lehrgang Truppführer: Fahrt zur Feuerwehrschule', 'Feuerwehrschule'],
            ['anh', 'jana', 9, '09:00', 11, '18:00', 'Zeltlager der Jugendfeuerwehr', 'Zeltplatz am See'],
            ['hlf', 'klaus', 1, '10:00', 1, '12:00', 'Werkstatt: Reifenwechsel', 'Werkstatt Musterstadt'],
            ['mtw', 'bernd', -4, '18:00', -4, '22:00', 'Kameradschaftsabend: Fahrdienst', null],
        ];
        foreach ($bookings as [$vehicle, $user, $fromDay, $fromTime, $toDay, $toTime, $purpose, $destination]) {
            Booking::create(['vehicle_id' => $this->vehicles[$vehicle]->id, 'user_id' => $this->u($user),
                'starts_at' => $at($fromDay, $fromTime)->utc(), 'ends_at' => $at($toDay, $toTime)->utc(),
                'purpose' => $purpose, 'destination' => $destination, 'status' => 'confirmed']);
        }
    }

    private function calendar(): void
    {
        $events = app(EventService::class);
        $all = [];
        $aktive = [$this->demo->groups['aktive']->id];
        $jf = [$this->demo->groups['jf']->id];
        $at = DemoSeeder::at(...);
        $hanna = $this->demo->users['hanna'];

        $items = [
            ['Jahreshauptversammlung', 'veranstaltung', 24, '19:00', '22:00', 'dgh', 'uniform', $all, true, 'Bericht der Wehrführung, Wahlen, Ehrungen. Anschließend Imbiss.'],
            ['Dienstbesprechung Gruppenführer', 'dienst', 6, '19:30', '21:00', 'wache', 'zivil', $aktive, false, null],
            ['Brandschutzerziehung in der Kita', 'veranstaltung', 12, '09:30', '11:30', 'wache', 'uniform', $aktive, true, 'Wir zeigen den Kindern das HLF. Zwei Helfer gesucht.'],
            ['Arbeitsdienst: Gerätehaus aufräumen', 'arbeitsdienst', 16, '10:00', '13:00', 'wache', 'zivil', $all, true, null],
            ['Kameradschaftsabend', 'veranstaltung', -4, '19:00', '23:00', 'dgh', 'zivil', $all, false, null],
            ['Elternabend Jugendfeuerwehr', 'veranstaltung', 8, '19:00', '20:30', 'wache', 'zivil', $jf, true, 'Infos zum Zeltlager und zur Leistungsspange.'],
        ];
        foreach ($items as [$title, $type, $day, $from, $to, $place, $dress, $groups, $rsvp, $description]) {
            $event = $events->create([
                'title' => $title, 'type' => $type, 'starts_at' => $at($day, $from), 'ends_at' => $at($day, $to), 'all_day' => false,
                'location' => null, 'place_id' => $this->demo->places[$place]->id, 'dress_code_ids' => [$this->demo->dress[$dress]->id],
                'description' => $description, 'rsvp' => $rsvp, 'organizer' => 'Wehrführung',
            ], $groups, $hanna, parentGroupIds: $groups === $jf ? $jf : [])->first();

            if ($rsvp && $day > 0) {
                foreach (['sabine' => 'yes', 'max' => 'yes', 'frieda' => 'maybe', 'olaf' => 'no', 'tina' => 'yes'] as $user => $status) {
                    if ($groups === $jf) {
                        break;
                    }
                    Response::updateOrCreate(['event_id' => $event->id, 'user_id' => $this->u($user)], ['status' => $status, 'own_status' => $status]);
                }
            }
        }
    }

    private function exerciseServices(): void
    {
        $link = app(CalendarLink::class);
        $today = now('Europe/Berlin')->startOfDay();
        $topics = ['Atemschutz: Innenangriff im Brandübungscontainer', 'Technische Hilfe: Verkehrsunfall mit eingeklemmter Person', 'Wasserförderung über lange Wegstrecken',
            'Erste Hilfe und Reanimation', 'Absturzsicherung', 'Fahrzeugkunde HLF 20', 'Sprechfunk und Lagemeldungen', 'Gefahrgut: Erkennen und Absperren',
            'Leitern: Steckleiter und Schiebleiter', 'Unterweisung UVV und Einsatzhygiene'];
        $jfTopics = ['Knoten und Stiche', 'Schlauchkunde', 'Orientierungsmarsch', 'Leistungsspange: Staffellauf', 'Erste Hilfe für Jugendliche', 'Fahrzeugkunde'];
        $people = [['sabine', 'max'], ['hanna', 'ralf'], ['olaf', 'udo'], ['greta', 'jonas'], ['tina', 'klaus']];

        // Every second Thursday for the Einsatzabteilung, from six weeks ago to three months ahead
        $first = $today->copy()->subWeeks(6)->next(Carbon::THURSDAY);
        for ($i = 0; $first->copy()->addWeeks(2 * $i)->lte($today->copy()->addMonths(3)); $i++) {
            $date = $first->copy()->addWeeks(2 * $i);
            // A few coming Dienste still without topic and responsible people, to show the planning
            $open = $date->gt($today->copy()->addMonths(2));
            $service = Service::create(['date' => $date->toDateString(), 'starts_at' => '19:30', 'ends_at' => '21:30',
                'place_id' => $this->demo->places[$i % 3 === 2 ? 'uebung' : 'wache']->id, 'dress_code_ids' => [$this->demo->dress['einsatz']->id],
                'group_ids' => [$this->demo->groups['aktive']->id], 'owner_group_id' => $this->demo->groups['aktive']->id,
                'topic' => $open ? null : $topics[$i % count($topics)], 'organizer' => 'Wehrführung', 'rsvp' => true, 'rsvp_days' => 1]);
            if (! $open) {
                $service->responsible()->sync(array_map(fn ($k) => $this->u($k), $people[$i % count($people)]));
            }
            $service->forceFill(['announced_at' => now()])->saveQuietly();
            $link->sync($service);
        }

        // Every Friday for the Jugendfeuerwehr, four weeks back and eight ahead
        $first = $today->copy()->subWeeks(4)->next(Carbon::FRIDAY);
        for ($i = 0; $i < 12; $i++) {
            $date = $first->copy()->addWeeks($i);
            $service = Service::create(['date' => $date->toDateString(), 'starts_at' => '18:00', 'ends_at' => '19:30',
                'place_id' => $this->demo->places['wache']->id, 'dress_code_ids' => [$this->demo->dress['sport']->id],
                'group_ids' => [$this->demo->groups['jf']->id], 'owner_group_id' => $this->demo->groups['jf']->id,
                'topic' => $jfTopics[$i % count($jfTopics)], 'organizer' => 'Jugendfeuerwehr', 'rsvp' => true, 'rsvp_days' => 2,
                'hints' => $i % 3 === 0 ? 'Bitte **Getränk** und wetterfeste Kleidung mitbringen.' : null]);
            $service->responsible()->sync([$this->u('jana'), $this->u('ralf')]);
            $service->forceFill(['announced_at' => now()])->saveQuietly();
            $link->sync($service);
        }

        // Some attendance for the past Dienste, so Dienstbeteiligung and Stundennachweis show something
        Event::where('managed_by', 'uebungsdienste')->where('starts_at', '<', now())->get()->each(function (Event $event, int $n) {
            foreach (['hanna', 'bernd', 'sabine', 'max', 'frieda', 'greta', 'jonas', 'klaus', 'tina', 'jana', 'ralf'] as $i => $user) {
                if (($i + $n) % 4 === 3) {
                    continue;
                }
                Response::updateOrCreate(['event_id' => $event->id, 'user_id' => $this->u($user)], ['status' => 'yes', 'own_status' => 'yes', 'attended' => true]);
            }
        });
    }

    private function announcements(): void
    {
        $hanna = $this->u('hanna');
        $a = Announcement::create(['title' => 'Willkommen in der Demo der FF Musterstadt', 'created_by' => $hanna, 'important' => true, 'on_monitor' => true,
            'visible_from' => now()->subDays(2),
            'body' => "Schön, dass du openwehr ausprobierst! Alle Personen, Fahrzeuge und Termine sind **erfunden**.\n\nProbier ruhig alles aus: Fahrzeug buchen, auf Termine antworten, einen Mangel melden. In der Nacht wird alles zurückgesetzt."]);
        $b = Announcement::create(['title' => 'Neue Einsatzjacken sind da', 'created_by' => $this->u('klaus'), 'visible_from' => now()->subDays(5),
            'body' => "Die neuen Einsatzjacken können ab sofort in der Kleiderkammer anprobiert werden.\n\nBitte meldet euch bei Klaus für einen Termin."]);
        $c = Announcement::create(['title' => 'Bitte lesen: Neue Alarm- und Ausrückeordnung', 'created_by' => $hanna, 'needs_ack' => true,
            'visible_from' => now()->subDay(),
            'body' => "Ab dem 1. des nächsten Monats gilt die neue Alarm- und Ausrückeordnung.\n\n- Das HLF rückt immer zuerst aus\n- Der TSF-W folgt mit mindestens sechs Kameraden\n\nBitte bestätigt kurz, dass ihr sie gelesen habt."]);
        $c->groups()->sync([$this->demo->groups['aktive']->id]);
        $d = Announcement::create(['title' => 'Zeltlager: Anmeldung läuft', 'created_by' => $this->u('jana'), 'visible_from' => now()->subDays(3),
            'body' => 'Die Anmeldung für das Zeltlager der Jugendfeuerwehr ist offen. Infos gibt es beim Elternabend.']);
        $d->groups()->sync([$this->demo->groups['jf']->id]);
        $d->parentGroups()->sync([$this->demo->groups['jf']->id]);
        unset($a, $b);
    }

    private function defects(): void
    {
        Defect::create(['vehicle_id' => $this->vehicles['tsf']->id, 'title' => 'Blaulicht hinten links ohne Funktion', 'urgency' => 'high', 'status' => 'in_progress',
            'description' => 'Beim Fahrzeugcheck aufgefallen: Rundumkennleuchte hinten links bleibt dunkel.', 'reporter_id' => $this->u('max'), 'assigned_to' => $this->u('klaus')]);
        Defect::create(['location' => 'Umkleide', 'title' => 'Spind 14 lässt sich nicht abschließen', 'urgency' => 'low', 'status' => 'open',
            'description' => 'Schloss klemmt.', 'reporter_id' => $this->u('greta')]);
        Defect::create(['vehicle_id' => $this->vehicles['hlf']->id, 'title' => 'Handlampe im Geräteraum G3 lädt nicht', 'urgency' => 'medium', 'status' => 'open',
            'description' => 'Ladehalterung zeigt kein Licht.', 'reporter_id' => $this->u('bernd')]);
        Defect::create(['location' => 'Fahrzeughalle', 'title' => 'Tor 2 schließt nur langsam', 'urgency' => 'medium', 'status' => 'resolved',
            'description' => 'Torantrieb wurde vom Hausmeister geschmiert.', 'reporter_id' => $this->u('udo'), 'assigned_to' => $this->u('klaus'), 'resolved_at' => now()->subDays(6)]);
    }

    private function reports(): void
    {
        $year = now('Europe/Berlin')->year;
        $reports = [
            [-40, 'B 2', 'brand_mittel', 'Schuppenbrand', 'Gartenweg 12, 12345 Musterstadt', 'released', ['hlf', 'tsf'], 'Holzschuppen in Vollbrand, Übergreifen auf Wohnhaus verhindert.', 'Brandbekämpfung mit zwei C-Rohren unter Atemschutz, Nachlöscharbeiten.'],
            [-21, 'TH 1', 'th', 'Baum auf Straße', 'Waldstraße, 12345 Musterstadt', 'released', ['hlf'], 'Umgestürzter Baum blockiert die Fahrbahn.', 'Baum mit Motorsäge zerkleinert und Fahrbahn geräumt.'],
            [-9, 'BMA', 'fehlalarm', 'Brandmeldeanlage', 'Industriestraße 7, 12345 Musterstadt', 'closed', ['hlf'], 'Auslösung durch Wasserdampf in der Küche.', 'Erkundung, Anlage zurückgestellt.'],
            [-2, 'TH 0', 'th', 'Ölspur', 'Hauptstraße, 12345 Musterstadt', 'closed', ['tsf'], 'Ölspur über ca. 300 m.', 'Ölbindemittel aufgebracht, Straßenmeisterei informiert.'],
        ];
        $crews = [['hanna', 'einsatzleiter'], ['max', 'maschinist'], ['bernd', 'angriffstrupp'], ['frieda', 'angriffstrupp'], ['jonas', 'wassertrupp'], ['greta', 'wassertrupp']];
        foreach ($reports as $n => [$day, $keyword, $category, $object, $address, $status, $vehicles, $situation, $measures]) {
            $alarmed = now()->addDays($day)->setTime(14 + $n, 12);
            $report = Report::create(['number' => $year.'/'.str_pad((string) ($n + 1), 3, '0', STR_PAD_LEFT), 'keyword' => $keyword, 'category' => $category,
                'status' => $status, 'alarmed_at' => $alarmed, 'departed_at' => $alarmed->copy()->addMinutes(4), 'arrived_at' => $alarmed->copy()->addMinutes(9),
                'ended_at' => $alarmed->copy()->addMinutes(95), 'ready_at' => $alarmed->copy()->addMinutes(130), 'address' => $address, 'object' => $object,
                'situation' => $situation, 'measures' => $measures, 'commander_id' => $this->u('hanna'), 'created_by' => $this->u('hanna'),
                'closed_at' => $alarmed->copy()->addDay(), 'closed_by' => $this->u('hanna'),
                'released_at' => $status === 'released' ? $alarmed->copy()->addDays(2) : null, 'released_by' => $status === 'released' ? $this->u('hanna') : null,
                'source' => 'manual']);
            foreach ($vehicles as $i => $key) {
                $rv = ReportVehicle::create(['report_id' => $report->id, 'vehicle_id' => $this->vehicles[$key]->id, 'name' => $this->vehicles[$key]->name, 'sort_order' => $i]);
                foreach ($i === 0 ? $crews : [['udo', 'maschinist'], ['lars', 'melder']] as [$user, $function]) {
                    CrewMember::create(['report_id' => $report->id, 'report_vehicle_id' => $rv->id, 'user_id' => $this->u($user), 'function' => $function,
                        'breathing_apparatus' => $category === 'brand_mittel' && $function === 'angriffstrupp']);
                }
            }
        }
    }

    /**
     * Atemschutz pool and two finished Überwachungen (dates only, no medical findings, like the module itself).
     * No running Überwachung: its clock would run all day and raise warnings for every visitor.
     */
    private function breathingApparatus(): void
    {
        $today = now('Europe/Berlin')->startOfDay();
        $date = fn (int $days) => $today->copy()->addDays($days)->toDateString();

        // key => [G26.3 valid until (days from today), Unterweisung (days ago), Belastungsübung (days ago), CSA-Träger, RFID chip]
        $pool = [
            'hanna' => [700, 60, 90, false, '04A1B2C3D4'],
            'bernd' => [500, 60, 120, false, '04A1B2C3D5'],
            'jana' => [400, 60, 150, false, '04A1B2C3D6'],
            'max' => [900, 60, 30, true, '04A1B2C3D7'],
            'frieda' => [800, 60, 45, true, '04A1B2C3D8'],
            'greta' => [20, 60, 200, false, null],   // G26.3 runs out soon (yellow)
            'jonas' => [600, 60, 340, false, null],  // Belastungsübung due in under 30 days (yellow)
            'ralf' => [300, 420, 100, false, null],  // Unterweisung older than 12 months (red)
        ];
        foreach ($pool as $key => [$g263, $instruction, $exercise, $csa, $chip]) {
            Wearer::create(['user_id' => $this->u($key), 'is_agt' => true, 'agt_qualified_on' => $date(-365 * 5), 'g263_examined_on' => $date($g263 - 365 * 3),
                'g263_valid_until' => $date($g263), 'rfid_uid' => $chip, 'is_active' => true, 'is_csa' => $csa, 'csa_qualified_on' => $csa ? $date(-365 * 2) : null]);
            Training::create(['user_id' => $this->u($key), 'kind' => 'unterweisung', 'done_on' => $date(-$instruction), 'created_by' => $this->u('max')]);
            Training::create(['user_id' => $this->u($key), 'kind' => 'belastungsuebung', 'done_on' => $date(-$exercise), 'minutes' => 25, 'created_by' => $this->u('max')]);
            if ($csa) {
                Training::create(['user_id' => $this->u($key), 'kind' => 'csa_uebung', 'done_on' => $date(-80), 'minutes' => 30, 'csa' => true, 'created_by' => $this->u('max')]);
            }
        }

        // The Einsatz of the Schuppenbrand (first report) with its Angriffstrupp, and an Übung two weeks ago
        $report = Report::where('category', 'brand_mittel')->first();
        $fire = $report?->arrived_at?->copy()->addMinutes(3) ?? now()->subDays(40);
        $this->monitoring('Schuppenbrand Gartenweg', 'einsatz', $report?->id, $fire, [
            ['Angriffstrupp', 'Brandbekämpfung Schuppen, C-Rohr', [['bernd', 300], ['frieda', 290]], [0 => 'start', 9 => 'check', 14 => 'target', 19 => 'check', 27 => 'end'], 'check_1'],
        ]);
        $this->monitoring('Übung Brandübungscontainer', 'uebung', null, now('Europe/Berlin')->subDays(14)->setTime(19, 40), [
            ['Angriffstrupp 1', 'Menschenrettung 1. OG', [['jana', 300], ['jonas', 300]], [0 => 'start', 10 => 'check', 13 => 'target', 20 => 'check', 26 => 'end'], null],
            ['Angriffstrupp 2', 'Brandbekämpfung Erdgeschoss', [['max', 290], ['greta', 280]], [0 => 'start', 11 => 'check', 16 => 'target', 22 => 'end'], 'check_2'],
        ]);
    }

    /**
     * A finished Überwachung. Teams: [name, task, [[user, start bar] …], [minute => reading kind], acknowledged warning or null];
     * the pressure falls about 7 bar a minute (40 l/min from 6.8 l).
     *
     * @param  list<array{0: string, 1: string, 2: list<array{0: string, 1: int}>, 3: array<int, string>, 4: ?string}>  $teams
     */
    private function monitoring(string $title, string $kind, ?int $reportId, Carbon $start, array $teams): void
    {
        $by = $this->u('max');
        $end = $start->copy();
        $operation = Operation::create(['title' => $title, 'kind' => $kind, 'report_id' => $reportId, 'started_at' => $start, 'started_by' => $by]);

        foreach ($teams as $n => [$name, $task, $members, $readings, $warning]) {
            $started = $start->copy()->addMinutes(4 + 3 * $n);
            $minutes = array_keys($readings);
            $team = Team::create(['operation_id' => $operation->id, 'name' => $name, 'task' => $task, 'status' => 'done', 'cylinder_liters' => 6.8,
                'consumption_lpm' => 40, 'reserve_bar' => 55, 'started_at' => $started]);
            $rows = [];
            foreach ($members as $i => [$user, $bar]) {
                $rows[] = $team->members()->create(['user_id' => $this->u($user), 'name' => $this->demo->users[$user]->name,
                    'is_leader' => $i === 0, 'start_pressure' => $bar, 'end_pressure' => $bar - 7 * max($minutes) - 5 * $i]);
            }
            $target = null;
            foreach ($readings as $minute => $reading) {
                foreach ($rows as $i => $member) {
                    Reading::create(['team_id' => $team->id, 'team_member_id' => $member->id, 'pressure' => $member->start_pressure - 7 * $minute - ($minute > 0 ? 5 * $i : 0),
                        'kind' => $reading, 'recorded_at' => $started->copy()->addMinutes($minute), 'recorded_by' => $by]);
                }
                if ($reading === 'target') {
                    $target = [$started->copy()->addMinutes($minute), min(array_map(fn ($m, $i) => $m->start_pressure - 7 * $minute - 5 * $i, $rows, array_keys($rows)))];
                }
            }
            $done = $started->copy()->addMinutes(max($minutes));
            $team->update(['target_reached_at' => $target[0] ?? null, 'target_pressure' => $target[1] ?? null,
                'withdrawn_at' => $done->copy()->subMinutes(6), 'ended_at' => $done]);
            if ($warning !== null) {
                $at = $started->copy()->addMinutes($warning === 'check_1' ? 8 : 15);
                Warning::create(['team_id' => $team->id, 'kind' => $warning, 'message' => 'Druckkontrolle nach '.substr($warning, -1).'/3 der Zeit fällig',
                    'raised_at' => $at, 'acknowledged_at' => $at->copy()->addMinute(), 'acknowledged_by' => $by]);
            }
            $end = $end->max($done);
        }

        $operation->update(['ended_at' => $end->copy()->addMinutes(2), 'ended_by' => $by]);
    }

    private function courses(): void
    {
        $courses = [];
        foreach (['Truppmann Teil 1', 'Truppführer', 'Sprechfunker', 'Atemschutzgeräteträger', 'Maschinist', 'Gruppenführer', 'Motorsägenführer', 'Erste Hilfe'] as $name) {
            $courses[$name] = Course::create(['name' => $name, 'is_standard' => true, 'listed' => true, 'repeat_months' => $name === 'Erste Hilfe' ? 24 : null]);
        }
        $done = [
            'hanna' => ['Truppmann Teil 1', 'Truppführer', 'Sprechfunker', 'Atemschutzgeräteträger', 'Gruppenführer'],
            'bernd' => ['Truppmann Teil 1', 'Sprechfunker', 'Atemschutzgeräteträger'],
            'klaus' => ['Truppmann Teil 1', 'Truppführer', 'Maschinist', 'Motorsägenführer'],
            'jana' => ['Truppmann Teil 1', 'Truppführer', 'Atemschutzgeräteträger', 'Erste Hilfe'],
            'sabine' => ['Truppmann Teil 1', 'Truppführer', 'Sprechfunker', 'Gruppenführer'],
            'max' => ['Truppmann Teil 1', 'Atemschutzgeräteträger', 'Maschinist'],
            'frieda' => ['Truppmann Teil 1', 'Atemschutzgeräteträger'],
            'greta' => ['Truppmann Teil 1', 'Sprechfunker', 'Atemschutzgeräteträger'],
        ];
        $n = 0;
        foreach ($done as $user => $names) {
            foreach ($names as $name) {
                Record::create(['user_id' => $this->u($user), 'course_id' => $courses[$name]->id, 'status' => 'completed', 'entered_manually' => true,
                    'completed_on' => now()->subMonths(6 + 7 * $n++ % 90)->toDateString()]);
            }
        }
        Record::create(['user_id' => $this->u('bernd'), 'course_id' => $courses['Truppführer']->id, 'status' => 'requested']);
        Record::create(['user_id' => $this->u('lars'), 'course_id' => $courses['Sprechfunker']->id, 'status' => 'confirmed', 'starts_on' => now()->addWeeks(3)->toDateString(), 'confirmed_at' => now()]);
    }

    private function clothing(): void
    {
        $protective = ItemCategory::create(['name' => 'Schutzkleidung', 'sort_order' => 1]);
        $uniform = ItemCategory::create(['name' => 'Uniform', 'sort_order' => 2]);
        $types = [
            ['Einsatzjacke', $protective, 'EJA', true, ['S', 'M', 'L', 'XL', 'XXL'], 0, 28900],
            ['Einsatzhose', $protective, 'EHO', true, ['46', '48', '50', '52', '54', '56'], 0, 19900],
            ['Feuerwehrhelm', $protective, 'HLM', true, ['M', 'L'], 0, 24500],
            ['Handschuhe', $protective, 'HAN', false, ['S', 'M', 'L', 'XL'], 6, 3900],
            ['Diensthemd', $uniform, 'DHE', false, ['S', 'M', 'L', 'XL', 'XXL'], 3, 2900],
            ['T-Shirt Jugendfeuerwehr', $uniform, 'JTS', false, ['134', '146', '158', 'S', 'M'], 8, 1200],
        ];
        foreach ($types as $sort => [$name, $category, $prefix, $tracked, $sizes, $quantity, $price]) {
            $type = ItemType::create(['name' => $name, 'category_id' => $category->id, 'code_prefix' => $prefix, 'is_tracked' => $tracked,
                'has_size' => true, 'is_washable' => $tracked, 'sort_order' => $sort, 'price_net_cents' => $price]);
            foreach ($sizes as $i => $size) {
                $row = Size::create(['item_type_id' => $type->id, 'name' => $size, 'sort_order' => $i]);
                if (! $tracked) {
                    Stock::create(['item_type_id' => $type->id, 'size_id' => $row->id, 'quantity' => $quantity + $i % 3]);
                }
            }
        }
    }

    private function equipment(): void
    {
        $categories = [
            'pa' => EquipmentCategory::create(['name' => 'Atemschutzgeräte', 'inspection_interval_months' => 12, 'lifetime_years' => 15, 'sort_order' => 1]),
            'leiter' => EquipmentCategory::create(['name' => 'Leitern', 'inspection_interval_months' => 12, 'sort_order' => 2]),
            'schlauch' => EquipmentCategory::create(['name' => 'Druckschläuche', 'inspection_interval_months' => 12, 'sort_order' => 3]),
            'gurt' => EquipmentCategory::create(['name' => 'Feuerwehrhaltegurte', 'inspection_interval_months' => 12, 'lifetime_years' => 10, 'sort_order' => 4]),
        ];
        $items = [
            ['PA-01', 'Pressluftatmer 1', 'pa', 40], ['PA-02', 'Pressluftatmer 2', 'pa', 40], ['PA-03', 'Pressluftatmer 3', 'pa', -3], ['PA-04', 'Pressluftatmer 4', 'pa', 120],
            ['LT-01', 'Steckleiter Teil 1–4', 'leiter', 15], ['LT-02', 'Schiebleiter', 'leiter', 200],
            ['SC-C-01', 'C-Schlauch 15 m', 'schlauch', 60], ['SC-C-02', 'C-Schlauch 15 m', 'schlauch', 60], ['SC-B-01', 'B-Schlauch 20 m', 'schlauch', -10],
            ['HG-01', 'Feuerwehrhaltegurt Gr. 2', 'gurt', 90],
        ];
        foreach ($items as [$code, $name, $category, $nextInDays]) {
            Equipment::create(['code' => $code, 'name' => $name, 'category_id' => $categories[$category]->id, 'status' => 'available',
                'commissioned_at' => now()->subYears(4)->toDateString(), 'inspection_interval_months' => 12,
                'next_inspection_at' => now()->addDays($nextInDays)->toDateString()]);
        }
    }

    private function water(): void
    {
        // Around a neutral point in the middle of Germany; the numbers, notes and states are invented
        $sources = [
            ['H-001', 'unterflur', 51.1660, 10.4510, 'Hauptstraße / Ecke Schulweg', 'available', 1600],
            ['H-002', 'unterflur', 51.1672, 10.4545, 'Gartenweg 4', 'available', 1200],
            ['H-003', 'ueberflur', 51.1648, 10.4488, 'Industriestraße 7', 'defective', 2400],
            ['H-004', 'unterflur', 51.1681, 10.4497, 'Lindenplatz', 'available', 800],
            ['T-001', 'teich', 51.1695, 10.4560, 'Löschteich am Sportplatz', 'available', null],
            ['Z-001', 'behaelter', 51.1638, 10.4530, 'Zisterne Neubaugebiet', 'locked', null],
        ];
        foreach ($sources as [$number, $kind, $lat, $lng, $location, $status, $flow]) {
            Source::create(['number' => $number, 'kind' => $kind, 'latitude' => $lat, 'longitude' => $lng, 'location' => $location, 'status' => $status,
                'status_note' => $status === 'defective' ? 'Deckel festgerostet' : ($status === 'locked' ? 'Bauarbeiten bis Monatsende' : null),
                'flow_lpm' => $flow, 'capacity_m3' => $kind === 'teich' ? 300 : ($kind === 'behaelter' ? 100 : null),
                'inspection_interval_months' => 12, 'last_inspected_on' => now()->subMonths(8)->toDateString(),
                'next_inspection_on' => now()->addMonths(4)->toDateString(), 'is_active' => true]);
        }
    }

    /** Aufgaben around the Elternabend of the Jugendfeuerwehr: open, due soon, overdue and done */
    private function tasks(): void
    {
        $evening = Event::where('title', 'Elternabend Jugendfeuerwehr')->first();
        $occasion = $evening ? ['occasion' => 'kalender:'.$evening->id, 'occasion_title' => 'Elternabend Jugendfeuerwehr (Termin, '.$evening->starts_at->setTimezone('Europe/Berlin')->format('d.m.Y').')'] : [];
        $today = now('Europe/Berlin')->startOfDay();

        $items = [
            ['Präsentation Zeltlager für den Elternabend vorbereiten', 'Programm, Packliste und Kosten auf drei Folien.', 7, ['jana'], 'hanna', $occasion],
            ['Getränke für den Elternabend besorgen', 'Wasser, Saft und Kaffee für etwa 30 Personen.', 2, ['max', 'bernd'], 'jana', $occasion],
            ['Zelte auf Vollständigkeit prüfen', 'Heringe, Stangen und Planen zählen, Fehlendes auf die Liste.', 10, ['klaus'], 'jana', []],
            ['Erste-Hilfe-Tasche der Jugendfeuerwehr auffüllen', null, -2, ['sabine'], 'jana', []],
        ];
        foreach ($items as [$title, $description, $days, $assignees, $by, $extra]) {
            $task = Task::create(['title' => $title, 'description' => $description, 'due_on' => $today->copy()->addDays($days), 'created_by' => $this->u($by), ...$extra]);
            $task->assignees()->sync(array_map(fn ($u) => $this->u($u), $assignees));
        }

        $done = Task::create(['title' => 'Zeltplatz reservieren', 'due_on' => $today->copy()->subDays(5), 'created_by' => $this->u('hanna')]);
        $done->forceFill(['done_at' => now()->subDays(6), 'done_by' => $this->u('jana'), 'done_note' => 'Platz 4 am See ist bestätigt.'])->save();
        $done->assignees()->sync([$this->u('jana') => ['done_at' => now()->subDays(6), 'done_note' => 'Platz 4 am See ist bestätigt.']]);

        // Half done: Max has bought the water, Bernd's part is still open
        Task::where('title', 'Getränke für den Elternabend besorgen')->first()?->assignees()->updateExistingPivot($this->u('max'), ['done_at' => now()->subDay(), 'done_note' => 'Wasser und Saft stehen im Schulungsraum.']);
    }

    /** Warnungen: one Unwetter in force (the start page tile), one over; the scan never runs in the demo */
    private function warnings(): void
    {
        WarningService::saveSettings(['nina' => true, 'nina_ars' => '012340000000', 'dwd' => true, 'dwd_warncell' => '812345678']);

        OfficialWarning::create(['source' => 'dwd', 'external_id' => 'demo.dwd.1', 'provider' => 'DWD', 'level' => 3,
            'title' => 'Amtliche UNWETTERWARNUNG vor SCHWEREM GEWITTER mit HEFTIGEM STARKREGEN',
            'description' => 'Es treten Gewitter mit heftigem Starkregen um 30 l/m² pro Stunde, Sturmböen bis 85 km/h und kleinkörnigem Hagel auf.',
            'instruction' => 'Schließen Sie Fenster und Türen, sichern Sie Gegenstände im Freien. Halten Sie Abstand von Bäumen und Gebäuden. Meiden Sie Keller und Unterführungen.',
            'area' => 'Gemeinde Musterstadt', 'starts_at' => now()->subHour(), 'expires_at' => now()->addHours(6), 'notified_level' => 3]);
        OfficialWarning::create(['source' => 'nina', 'external_id' => 'demo.mow.1', 'provider' => 'MOWAS', 'level' => 2,
            'title' => 'Rauchentwicklung im Gewerbegebiet Musterstadt',
            'description' => 'Wegen eines Brandes kommt es zu starker Rauchentwicklung.', 'instruction' => 'Fenster und Türen geschlossen halten.',
            'area' => 'Landkreis Musterkreis', 'starts_at' => now()->subDays(4), 'ended_at' => now()->subDays(4)->addHours(3), 'notified_level' => 2]);
    }

    private function keys(): void
    {
        Key::create(['code' => 'S-01', 'name' => 'Feuerwache Haupteingang', 'kind' => 'schluessel', 'place_id' => $this->demo->places['wache']->id, 'storage' => 'Schlüsselkasten Wache']);
        Key::create(['code' => 'S-02', 'name' => 'Dorfgemeinschaftshaus', 'kind' => 'schluessel', 'place_id' => $this->demo->places['dgh']->id, 'storage' => 'Schlüsselkasten Wache']);
        Key::create(['code' => 'T-01', 'name' => 'Transponder Tor 1', 'kind' => 'transponder', 'place_id' => $this->demo->places['wache']->id]);
        Key::create(['code' => 'F-01', 'name' => 'Fahrzeugschlüssel MTW (Ersatz)', 'kind' => 'schluessel', 'vehicle_id' => $this->vehicles['mtw']->id, 'storage' => 'Tresor']);
    }

    private function finance(): void
    {
        $year = now('Europe/Berlin')->year;
        $kamerad = CostCenter::create(['name' => 'Kameradschaftskasse', 'code' => 'KK', 'is_active' => true, 'sort_order' => 1]);
        $jugend = CostCenter::create(['name' => 'Jugendfeuerwehr', 'code' => 'JF', 'is_active' => true, 'sort_order' => 2]);
        $entries = [
            ['income', 'paid', $kamerad, 'Spende Sommerfest', 45000, -60, 'olaf'],
            ['expense', 'paid', $kamerad, 'Getränke Kameradschaftsabend', 18640, -4, 'olaf'],
            ['expense', 'approved', $jugend, 'Material Zeltlager', 23500, -3, 'jana'],
            ['expense', 'submitted', $jugend, 'Fahrtkosten Ausflug', 4200, -1, 'jana'],
        ];
        foreach ($entries as $n => [$kind, $status, $center, $title, $cents, $day, $by]) {
            Entry::create(['year' => $year, 'number' => $n + 1, 'kind' => $kind, 'status' => $status, 'cost_center_id' => $center->id, 'title' => $title,
                'amount_cents' => $cents, 'booked_on' => now()->addDays($day)->toDateString(), 'submitted_by' => $this->u($by),
                'decided_by' => $status === 'submitted' ? null : $this->u('olaf'), 'decided_at' => $status === 'submitted' ? null : now()->addDays($day),
                'paid_by' => $status === 'paid' ? $this->u('olaf') : null, 'paid_at' => $status === 'paid' ? now()->addDays($day) : null]);
        }
    }

    private function trips(): void
    {
        // Continues from the Kilometerstand of each vehicle (Fahrzeuge profile)
        $km = ['hlf' => 21000, 'tsf' => 30000, 'mtw' => 39000];
        foreach ([[-12, 'hlf', 'max', 'uebung', 'Übungsgelände Am Bauhof'], [-9, 'hlf', 'udo', 'einsatz', 'Industriestraße 7'], [-4, 'mtw', 'bernd', 'veranstaltung', 'Dorfgemeinschaftshaus'], [-2, 'tsf', 'tina', 'einsatz', 'Hauptstraße']] as [$day, $vehicle, $driver, $purpose, $destination]) {
            $start = now()->addDays($day)->setTime(18, 0);
            $distance = 6 + abs($day);
            Trip::create(['vehicle_id' => $this->vehicles[$vehicle]->id, 'driver_id' => $this->u($driver), 'started_at' => $start, 'ended_at' => $start->copy()->addHours(2),
                'start_km' => $km[$vehicle] - 200, 'end_km' => $km[$vehicle] - 200 + $distance, 'origin' => 'Feuerwache Musterstadt', 'destination' => $destination, 'purpose' => $purpose,
                'created_by' => $this->u($driver)]);
            $km[$vehicle] += $distance;
        }
    }
}
