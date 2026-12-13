<?php

use App\Filament\Pages\TermsPage;
use App\Filament\Resources\GroupResource;
use App\Models\Group;
use App\Models\Module;
use App\Models\Setting;
use App\Models\User;
use App\Services\ModuleRegistry;
use App\Services\SetupChecklist;
use App\Support\Terms;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Modules\Kleiderkammer\src\Filament\Pages\KleiderkammerDashboard;
use Modules\Personalverwaltung\src\Models\ChangeRequest;
use Modules\Personalverwaltung\src\Models\HistoryEntry;
use Modules\Schichtplan\src\Livewire\PlanEditor;
use Modules\Schichtplan\src\Services\PlanService;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->admin = User::factory()->admin()->create();
});

test('only admins open the Begriffe page', function () {
    $this->actingAs(User::factory()->create())->get('/admin/begriffe')->assertForbidden();
    $this->actingAs($this->admin)->get(TermsPage::getUrl())->assertOk()->assertSee('Modulnamen')->assertSee('Österreich');
});

test('without settings the names from the code apply', function () {
    $registry = app(ModuleRegistry::class);

    expect($registry->get('kleiderkammer')['name'])->toBe('Kleiderkammer')
        ->and(Terms::word('abteilung'))->toBe('Abteilung')
        ->and(Terms::preset())->toBe('de')
        ->and(GroupResource::getNavigationLabel())->toBe('Abteilungen');
});

test('the Austria preset fills the form and renames modules everywhere', function () {
    Livewire::actingAs($this->admin)
        ->test(TermsPage::class)
        ->fillForm(['preset' => 'at'])
        ->assertSchemaStateSet(['modules.kleiderkammer' => 'Bekleidung', 'modules.uebungsdienste' => 'Übungsplaner', 'modules.fahrzeuge' => 'Fuhrpark', 'words.abteilung' => 'Sachgebiet'])
        ->call('save')
        ->assertHasNoFormErrors();

    $registry = app(ModuleRegistry::class);
    expect($registry->get('kleiderkammer')['name'])->toBe('Bekleidung')
        ->and($registry->get('kleiderkammer')['default_name'])->toBe('Kleiderkammer')
        ->and($registry->all()['uebungsdienste']['name'])->toBe('Übungsplaner')
        ->and($registry->get('kalender')['name'])->toBe('Kalender & Termine')
        ->and($registry->defaultNames()['kleiderkammer'])->toBe('Kleiderkammer')
        ->and(Terms::preset())->toBe('at')
        ->and(GroupResource::getModelLabel())->toBe('Sachgebiet')
        ->and(GroupResource::getPluralModelLabel())->toBe('Sachgebiete');

    // Only what differs from the code is stored
    $stored = json_decode(Setting::where('key', Terms::KEY)->value('value'), true);
    expect($stored['modules'])->toBe(['fahrzeuge' => 'Fuhrpark', 'kleiderkammer' => 'Bekleidung', 'uebungsdienste' => 'Übungsplaner']);

    // Start page, admin menu and the module's admin dashboard use the new name
    Module::where('key', 'kleiderkammer')->update(['is_active' => true]);
    $this->actingAs($this->admin)->get('/')->assertOk()->assertSee('Bekleidung');
    $html = $this->get(KleiderkammerDashboard::getUrl())->assertOk()->assertSee('Bekleidung')->getContent();
    preg_match_all('/fi-sidebar-group-label[^>]*>\s*([^<]+?)\s*</', $html, $groups);
    expect($groups[1])->toContain('Bekleidung')->not->toContain('Kleiderkammer');
    $this->get('/admin/abteilungen')->assertOk()->assertSee('Sachgebiete');
});

test('a single name can be changed and cleared again', function () {
    Livewire::actingAs($this->admin)
        ->test(TermsPage::class)
        ->fillForm(['modules.verbandbuch' => '  Unfallbuch  '])
        ->call('save')
        ->assertHasNoFormErrors();
    expect(app(ModuleRegistry::class)->get('verbandbuch')['name'])->toBe('Unfallbuch');

    Livewire::actingAs($this->admin)
        ->test(TermsPage::class)
        ->assertSchemaStateSet(['modules.verbandbuch' => 'Unfallbuch'])
        ->fillForm(['modules.verbandbuch' => ''])
        ->call('save');
    expect(app(ModuleRegistry::class)->get('verbandbuch')['name'])->toBe('Verbandbuch & Vorfälle');
});

test('names are limited in length and unknown keys are dropped', function () {
    Terms::save('xx', ['kleiderkammer' => str_repeat('a', 100), 'unknown' => 'Foo'], ['kleiderkammer' => 'Kleiderkammer'], ['abteilung' => 'Sachgebiet', 'evil' => 'x']);

    $stored = json_decode(Setting::where('key', Terms::KEY)->value('value'), true);
    expect($stored['preset'])->toBe('de')
        ->and(mb_strlen($stored['modules']['kleiderkammer']))->toBe(Terms::MAX_LENGTH)
        ->and($stored['modules'])->not->toHaveKey('unknown')
        ->and($stored['words'])->toBe(['abteilung' => 'Sachgebiet']);
});

test('the word for Abteilung reaches the app, the modules and their messages', function () {
    Terms::save('at', [], [], ['abteilung' => 'Sachgebiet', 'abteilungen' => 'Sachgebiete']);
    $member = User::factory()->create();
    $member->groups()->attach(Group::factory()->create(['name' => 'Aktive']));

    // Profil of the Kamerad and the Kalender's Dienstplan (module page)
    $this->actingAs($member)->get('/personalakte')->assertOk()->assertSee('Sachgebiete')->assertDontSee('>Abteilungen<', false);
    Module::where('key', 'kalender')->update(['is_active' => true]);
    Cache::forget('modules_active_keys');
    $this->actingAs($this->admin)->get(route('kalender.roster'))->assertOk()->assertSee('Alle Sachgebiete')->assertDontSee('Alle Abteilungen');

    // Lists and labels in modules, admin pages and checks
    expect(HistoryEntry::headings()['group'])->toBe('Sachgebiete')
        ->and(HistoryEntry::kinds()['group'])->toBe('Sachgebiet')
        ->and(array_keys(HistoryEntry::headings()))->toBe(array_keys(HistoryEntry::HEADINGS))
        ->and(ChangeRequest::topics()['laufbahn'])->toBe('Dienstgrad, Sachgebiet, Funktion')
        ->and(collect(app(SetupChecklist::class)->steps())->firstWhere('key', 'groups')['label'])->toBe('Sachgebiete anlegen');
    $this->get('/admin/kameraden/neu')->assertOk()->assertSee('Sachgebiete');
});

test('the Schichtplan editor labels its filter with the Wehr\'s word', function () {
    Terms::save('at', [], [], ['abteilung' => 'Sachgebiet', 'abteilungen' => 'Sachgebiete']);
    Module::where('key', 'schichtplan')->update(['is_active' => true]);
    Cache::forget('modules_active_keys');
    $planer = User::factory()->create();
    $planer->moduleAccess()->create(['module' => 'schichtplan', 'role' => 'schichtplaner']);
    $start = now()->addMonth()->setTime(14, 0);
    $plan = app(PlanService::class)->create(['title' => 'Sommerfest', 'location' => 'Festplatz', 'starts_at' => $start, 'ends_at' => $start->copy()->addHours(2), 'shift_minutes' => 60], $planer);

    Livewire::actingAs($planer)->test(PlanEditor::class, ['plan' => $plan])
        ->assertSeeHtml('text-gray-700">Sachgebiet')->assertDontSeeHtml('text-gray-700">Abteilung');
});

test('the Blade directive escapes the stored word', function () {
    Terms::save('de', [], [], ['abteilung' => '<b>Zug</b>']);

    expect(Blade::render("@term('abteilung')"))->toBe('&lt;b&gt;Zug&lt;/b&gt;');
});
