<?php

namespace Database\Seeders\Demo;

use App\Enums\MemberGender;
use App\Models\Contact;
use App\Models\DressCode;
use App\Models\Group;
use App\Models\Guardian;
use App\Models\MemberFunction;
use App\Models\Module;
use App\Models\Place;
use App\Models\Setting;
use App\Models\User;
use App\Services\ModuleAccess;
use App\Services\ModuleRegistry;
use App\Support\Demo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * The sample Wehr of the public demo (and of local development): FF Musterstadt with invented
 * Kameraden, Abteilungen including a Jugendfeuerwehr with parents, Funktionen, vehicles and data
 * in the modules, all relative to today. Run by demo:reset; locally with
 * `php artisan migrate:fresh && php artisan db:seed --class="Database\Seeders\Demo\DemoSeeder"`.
 *
 * Only invented data: no real Wehr, person, place, licence plate or call sign
 * (tests/Feature/Demo/DemoSeederTest.php runs it, so a schema change that breaks it fails CI).
 */
class DemoSeeder extends Seeder
{
    /** @var array<string, User> by short key */
    public array $users = [];

    /** @var array<string, Group> */
    public array $groups = [];

    /** @var array<string, MemberFunction> */
    public array $functions = [];

    /** @var array<string, Place> */
    public array $places = [];

    /** @var array<string, DressCode> */
    public array $dress = [];

    public function run(): void
    {
        Setting::set('org_name', 'Freiwillige Feuerwehr Musterstadt');
        Setting::set('org_short_name', 'FF Musterstadt');

        $this->modules();
        $this->groupsAndFunctions();
        $this->members();
        $this->guardians();
        $this->roles();
        $this->catalog();
        $this->contacts();

        (new ModuleData($this))->run();

        // Last: only a database filled completely counts as demo database (demo:reset)
        Setting::set(Demo::MARKER, now()->toIso8601String());
    }

    /** Every module on and given to everyone it is meant for */
    private function modules(): void
    {
        foreach (array_keys(app(ModuleRegistry::class)->all()) as $key) {
            Module::updateOrCreate(['key' => $key], ['is_active' => true, 'auto_assign' => true]);
        }
    }

    private function groupsAndFunctions(): void
    {
        $this->groups['aktive'] = Group::create(['name' => 'Einsatzabteilung', 'sort_order' => 1]);
        $this->groups['jf'] = Group::create(['name' => 'Jugendfeuerwehr', 'sort_order' => 2, 'is_youth' => true,
            'guest_group_id' => $this->groups['aktive']->id, 'guest_from_age' => 16, 'transfer_group_id' => $this->groups['aktive']->id, 'transfer_age' => 18]);
        $this->groups['ehren'] = Group::create(['name' => 'Ehrenabteilung', 'sort_order' => 3]);

        $sort = 0;
        $make = fn (string $name, ?MemberFunction $parent = null) => MemberFunction::create(['name' => $name, 'parent_id' => $parent?->id, 'sort_order' => ++$sort]);
        $this->functions['vorstand'] = $make('Vorstand');
        $this->functions['wehrfuehrer'] = $make('Wehrführerin', $this->functions['vorstand']);
        $this->functions['stellv'] = $make('Stellv. Wehrführer', $this->functions['vorstand']);
        $this->functions['kassenwart'] = $make('Kassenwart', $this->functions['vorstand']);
        $this->functions['gruppenfuehrer'] = $make('Gruppenführer');
        $this->functions['maschinist'] = $make('Maschinist');
        $this->functions['agt'] = $make('Atemschutzgeräteträger');
        $this->functions['geraetewart'] = $make('Gerätewart');
        $this->functions['jugendwart'] = $make('Jugendwartin');
        $this->functions['betreuer'] = $make('Betreuer Jugendfeuerwehr');
    }

    private function members(): void
    {
        $f = $this->functions;
        // key => [name, gender, rank, groups, functions, birth year offset (age), with login]
        $people = [
            'hanna' => ['Hanna Hydrant', 'f', 'Hauptbrandmeisterin **', ['aktive'], ['wehrfuehrer', 'gruppenfuehrer', 'agt'], 44],
            'bernd' => ['Bernd Blaulicht', 'm', 'Oberfeuerwehrmann', ['aktive'], ['agt'], 31],
            'klaus' => ['Klaus Kupplung', 'm', 'Hauptlöschmeister **', ['aktive'], ['geraetewart', 'maschinist'], 52],
            'jana' => ['Jana Strahlrohr', 'f', 'Löschmeisterin', ['aktive'], ['jugendwart', 'betreuer', 'agt'], 29],
            'sabine' => ['Sabine Schlauch', 'f', 'Oberbrandmeisterin', ['aktive'], ['stellv', 'gruppenfuehrer'], 47],
            'max' => ['Max Martinshorn', 'm', 'Hauptfeuerwehrmann **', ['aktive'], ['maschinist', 'agt'], 38],
            'olaf' => ['Olaf Oberflur', 'm', 'Brandmeister', ['aktive'], ['gruppenfuehrer', 'kassenwart'], 56],
            'frieda' => ['Frieda Funk', 'f', 'Feuerwehrfrau', ['aktive'], ['agt'], 24],
            'udo' => ['Udo Unterflur', 'm', 'Oberlöschmeister', ['aktive'], ['maschinist'], 49],
            'greta' => ['Greta Gurt', 'f', 'Oberfeuerwehrfrau', ['aktive'], ['agt'], 27],
            'lars' => ['Lars Leiter', 'm', 'Feuerwehrmann', ['aktive'], [], 21],
            'mia' => ['Mia Melder', 'f', 'Feuerwehrfrau-Anwärterin', ['aktive'], [], 19],
            'ralf' => ['Ralf Rettungsschere', 'm', 'Hauptfeuerwehrmann ***', ['aktive'], ['agt', 'betreuer'], 42],
            'tina' => ['Tina Tragkraft', 'f', 'Löschmeisterin', ['aktive'], ['maschinist'], 35],
            'jonas' => ['Jonas Hohlstrahl', 'm', 'Oberfeuerwehrmann', ['aktive'], ['agt'], 26],
            'nele' => ['Nele Nebelstrahl', 'f', 'Feuerwehrfrau', ['aktive'], [], 23],
            'kurt' => ['Kurt Kübelspritze', 'm', 'Erster Hauptbrandmeister', ['ehren'], [], 74],
            'wilma' => ['Wilma Wasserwerfer', 'f', 'Oberlöschmeisterin', ['ehren'], [], 69],
            // Jugendfeuerwehr: the Pumpe children are signed in by their mother, the others have no login
            'paul' => ['Paul Pumpe', 'm', null, ['jf'], [], 14],
            'lena' => ['Lena Pumpe', 'f', null, ['jf'], [], 12],
            'finn' => ['Finn Fackel', 'm', null, ['jf'], [], 16],
            'emma' => ['Emma Einreißhaken', 'f', null, ['jf'], [], 13],
            'ole' => ['Ole Ölbinder', 'm', null, ['jf'], [], 11],
        ];

        $today = now('Europe/Berlin');
        $i = 0;
        foreach ($people as $key => [$name, $gender, $rank, $groups, $functions, $age]) {
            $i++;
            $youth = $groups === ['jf'];
            $user = User::create([
                'name' => $name,
                // Children have no own login: their parents sign in (Eltern-Login)
                'email' => $youth ? null : self::email($name),
                'gender' => $gender === 'f' ? MemberGender::Female : MemberGender::Male,
                'rank' => $rank ?? ($gender === 'f' ? 'Jugendfeuerwehrfrau' : 'Jugendfeuerwehrmann'),
                'birth_date' => $today->copy()->subYears($age)->subDays(17 * $i)->toDateString(),
                'joined_at' => $today->copy()->subYears(max(1, min($age - 10, 3 + $i)))->startOfMonth()->toDateString(),
                'status' => 'active',
                'is_active' => true,
                'is_admin' => $key === 'hanna',
            ]);
            $user->groups()->sync(array_map(fn ($g) => $this->groups[$g]->id, $groups));
            $user->functions()->sync(array_map(fn ($fn) => $f[$fn]->id, $functions));
            $this->users[$key] = $user;
        }
    }

    private function guardians(): void
    {
        foreach (['paul', 'lena'] as $child) {
            Guardian::create(['user_id' => $this->users[$child]->id, 'name' => 'Petra Pumpe', 'email' => 'petra.pumpe@example.com', 'phone' => '0123 4567890']);
        }
        Guardian::create(['user_id' => $this->users['finn']->id, 'name' => 'Frank Fackel', 'email' => 'frank.fackel@example.com']);
        Guardian::create(['user_id' => $this->users['emma']->id, 'name' => 'Erik Einreißhaken', 'email' => 'erik.einreisshaken@example.com']);
        Guardian::create(['user_id' => $this->users['ole']->id, 'name' => 'Olga Ölbinder', 'email' => 'olga.oelbinder@example.com']);
    }

    /** Module roles of the demo accounts and a few more Kameraden */
    private function roles(): void
    {
        $roles = [
            'klaus' => ['kleiderkammer' => 'kleiderwart', 'ausruestung' => 'geraetewart', 'wartung' => 'geraetewart', 'fahrzeuge' => 'fahrzeugwart',
                'maengelmanagement' => 'verantwortlicher', 'schluessel' => 'schluesselwart', 'fahrtenbuch' => 'fahrtenbuchwart'],
            'jana' => ['uebungsdienste' => 'übungsdienstplaner', 'anmeldungen' => 'organisator', 'kalender' => 'terminverwalter', 'aufgaben' => 'aufgabenverteiler'],
            'sabine' => ['fahrzeugbuchung' => 'entscheider', 'mitteilungen' => 'redakteur', 'einsatzbericht' => 'einsatzleiter', 'lehrgaenge' => 'ausbildungsleiter'],
            'olaf' => ['finanzen' => 'kassenwart', 'einsatzbericht' => 'einsatzleiter'],
            'max' => ['atemschutz' => 'atemschutzwart'],
            'udo' => ['wasserkarte' => 'hydrantenwart'],
        ];
        $known = app(ModuleRegistry::class)->all();
        foreach ($roles as $user => $modules) {
            foreach ($modules as $module => $role) {
                if (isset($known[$module])) {
                    ModuleAccess::set($this->users[$user], $module, true, $role);
                }
            }
        }
    }

    /** Shared places and dress codes of the core */
    private function catalog(): void
    {
        $this->places['wache'] = Place::create(['name' => 'Feuerwache Musterstadt', 'address' => 'Feuerwehrstraße 1, 12345 Musterstadt', 'sort_order' => 1]);
        $this->places['uebung'] = Place::create(['name' => 'Übungsgelände Am Bauhof', 'address' => 'Bauhofweg 3, 12345 Musterstadt', 'sort_order' => 2]);
        $this->places['dgh'] = Place::create(['name' => 'Dorfgemeinschaftshaus', 'address' => 'Lindenplatz 5, 12345 Musterstadt', 'sort_order' => 3]);

        foreach (['einsatz' => 'Einsatzkleidung', 'uniform' => 'Dienstuniform', 'sport' => 'Sportkleidung', 'zivil' => 'Zivil'] as $key => $name) {
            $this->dress[$key] = DressCode::create(['name' => $name, 'sort_order' => count($this->dress) + 1]);
        }
    }

    private function contacts(): void
    {
        Contact::create(['role' => 'Wehrführerin', 'name' => 'Hanna Hydrant', 'phone' => '0123 4567801', 'email' => self::email('Hanna Hydrant'), 'sort_order' => 1]);
        Contact::create(['role' => 'Gerätewart', 'name' => 'Klaus Kupplung', 'phone' => '0123 4567802', 'sort_order' => 2]);
        Contact::create(['role' => 'Jugendwartin', 'name' => 'Jana Strahlrohr', 'phone' => '0123 4567803', 'group_id' => $this->groups['jf']->id, 'sort_order' => 3]);
    }

    public static function email(string $name): string
    {
        return str_replace([' ', 'ä', 'ö', 'ü', 'ß'], ['.', 'ae', 'oe', 'ue', 'ss'], mb_strtolower($name)).'@example.com';
    }

    /** A Berlin wall clock time $days from today */
    public static function at(int $days, string $time): Carbon
    {
        return Carbon::parse(now('Europe/Berlin')->addDays($days)->toDateString().' '.$time, 'Europe/Berlin');
    }
}
