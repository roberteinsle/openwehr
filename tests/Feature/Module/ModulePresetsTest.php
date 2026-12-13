<?php

use App\Filament\Pages\ManageModules;
use App\Models\ActivityLog;
use App\Models\Module;
use App\Models\User;
use App\Services\ModuleRegistry;
use App\Services\SetupChecklist;
use App\Support\ModulePresets;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    foreach (array_keys(app(ModuleRegistry::class)->all()) as $key) {
        Module::updateOrCreate(['key' => $key], ['is_active' => false, 'auto_assign' => false]);
    }
});

test('every preset names only registered modules, and the big one all of them', function () {
    $registered = array_keys(app(ModuleRegistry::class)->all());

    foreach (array_keys(ModulePresets::all()) as $preset) {
        expect(ModulePresets::all()[$preset]['modules'] ?? [])->each->toBeIn($registered);
    }
    expect(ModulePresets::modules('gross'))->toEqualCanonicalizing($registered)
        ->and(ModulePresets::modules('klein'))->toBe(['kalender', 'mitteilungen', 'fahrzeugbuchung', 'maengelmanagement'])
        ->and(ModulePresets::modules('ergaenzend'))->not->toContain('personalverwaltung', 'einsatzbericht', 'lehrgaenge')
        ->and(ModulePresets::modules('mittel'))->toContain('personalverwaltung', 'einsatzbericht', 'lehrgaenge');
});

test('applying a preset switches its modules on for everyone and leaves the rest alone', function () {
    $admin = User::factory()->admin()->create();
    $kamerad = User::factory()->create();
    Module::whereKey('schichtplan')->update(['is_active' => true]);
    Module::whereKey('kalender')->update(['is_active' => true, 'auto_assign' => false]);
    // a Kamerad an admin took the module from earlier
    DB::table('module_blocks')->insert(['user_id' => $kamerad->id, 'module' => 'maengelmanagement', 'created_at' => now(), 'updated_at' => now()]);

    Livewire::actingAs($admin)->test(ManageModules::class)
        ->callAction('preset', ['preset' => 'klein'])
        ->assertHasNoActionErrors()
        ->assertNotified('3 Module eingeschaltet');

    expect(Module::where('is_active', true)->pluck('key')->all())
        ->toEqualCanonicalizing(['kalender', 'mitteilungen', 'fahrzeugbuchung', 'maengelmanagement', 'schichtplan'])
        // already on: settings kept; newly on: free for everyone
        ->and(Module::find('kalender')->auto_assign)->toBeFalse()
        ->and(Module::find('fahrzeugbuchung')->auto_assign)->toBeTrue()
        ->and($kamerad->fresh()->canUseModule('fahrzeugbuchung'))->toBeTrue()
        // an admin's block stays
        ->and($kamerad->fresh()->canUseModule('maengelmanagement'))->toBeFalse()
        // recorded and counted as "Module auswählen" in the setup checklist
        ->and(ActivityLog::where('subject_type', Module::class)->where('user_id', $admin->id)->count())->toBe(3)
        ->and(collect(app(SetupChecklist::class)->steps())->firstWhere('key', 'modules')['done'])->toBeTrue();
});

test('the dialog shows what will be switched on, and a second run changes nothing', function () {
    $admin = User::factory()->admin()->create();
    Module::whereKey('kalender')->update(['is_active' => true]);

    expect(ModulePresets::names(ModulePresets::missing('klein')))->toBe(['Fahrzeugbuchung', 'Mängelmanagement', 'Mitteilungen']);

    $page = Livewire::actingAs($admin)->test(ManageModules::class);
    $page->callAction('preset', ['preset' => 'ergaenzend'])->assertNotified();
    expect(Module::find('atemschutz')->is_active)->toBeTrue()
        ->and(Module::find('personalverwaltung')->is_active)->toBeFalse();

    $page->callAction('preset', ['preset' => 'ergaenzend'])
        ->assertNotified('Alle Module dieser Vorlage waren schon eingeschaltet.');
});

test('a preset is required and unknown presets are refused', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)->test(ManageModules::class)
        ->callAction('preset', ['preset' => null])
        ->assertHasActionErrors(['preset' => 'required']);

    Livewire::actingAs($admin)->test(ManageModules::class)
        ->callAction('preset', ['preset' => 'riesig'])
        ->assertHasActionErrors(['preset']);

    expect(Module::where('is_active', true)->exists())->toBeFalse();
});

test('only admins reach the modules page', function () {
    $this->actingAs(User::factory()->create())->get(ManageModules::getUrl())->assertForbidden();
});
