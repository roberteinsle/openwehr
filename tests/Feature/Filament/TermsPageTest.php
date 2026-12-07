<?php

use App\Filament\Pages\TermsPage;
use App\Filament\Resources\GroupResource;
use App\Models\Module;
use App\Models\Setting;
use App\Models\User;
use App\Services\ModuleRegistry;
use App\Support\Terms;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Kleiderkammer\src\Filament\Pages\KleiderkammerDashboard;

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
