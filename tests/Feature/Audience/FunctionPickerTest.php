<?php

use App\Models\MemberFunction;
use App\Models\Module;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Modules\Anmeldungen\src\Livewire\FormEditor;
use Modules\Kalender\src\Livewire\EventForm;
use Modules\Mitteilungen\src\Livewire\Editor;
use Modules\Uebungsdienste\src\Livewire\ServiceForm;
use Modules\Unterweisungen\src\Livewire\Topics;

beforeEach(function () {
    Module::whereIn('key', ['mitteilungen', 'uebungsdienste', 'kalender', 'anmeldungen', 'unterweisungen'])->update(['is_active' => true, 'auto_assign' => true]);
    Cache::flush();

    $this->admin = User::factory()->admin()->create(['name' => 'Anna Admin']);
    $this->fachwarte = MemberFunction::create(['name' => 'Fachwarte', 'sort_order' => 2]);
    $this->geraetewart = MemberFunction::create(['name' => 'Gerätewart', 'parent_id' => $this->fachwarte->id]);
    $this->kleiderwart = MemberFunction::create(['name' => 'Kleiderwart', 'parent_id' => $this->fachwarte->id]);
    $this->vorstand = MemberFunction::create(['name' => 'Vorstand', 'sort_order' => 1]);
    $this->kassenwart = MemberFunction::create(['name' => 'Kassenwart', 'parent_id' => $this->vorstand->id]);
    $this->wettkampf = MemberFunction::create(['name' => 'Wettkampfgruppe', 'sort_order' => 3]);
});

test('the tree groups sub-functions under their function in the order the admin set', function () {
    expect(MemberFunction::tree())->toBe([
        ['id' => $this->vorstand->id, 'name' => 'Vorstand', 'children' => [['id' => $this->kassenwart->id, 'name' => 'Kassenwart']]],
        ['id' => $this->fachwarte->id, 'name' => 'Fachwarte', 'children' => [
            ['id' => $this->geraetewart->id, 'name' => 'Gerätewart'],
            ['id' => $this->kleiderwart->id, 'name' => 'Kleiderwart'],
        ]],
        ['id' => $this->wettkampf->id, 'name' => 'Wettkampfgruppe', 'children' => []],
    ])->and(array_column(MemberFunction::tree(false), 'children'))->toBe([[], [], []]);
});

test('the event form groups functions instead of listing "Function › Sub-function" labels', function () {
    foreach (['Atemschutz', 'Maschinist', 'Sprechfunker'] as $name) {
        MemberFunction::create(['name' => $name, 'parent_id' => $this->wettkampf->id]);
    }

    Livewire::actingAs($this->admin)->test(EventForm::class)
        ->assertSeeInOrder(['Für Funktionen (zusätzlich)', 'Vorstand', 'Kassenwart', 'Fachwarte', 'Gerätewart', 'Kleiderwart', 'Wettkampfgruppe'])
        ->assertDontSee('Fachwarte › Gerätewart')
        ->assertSee('mit allen Unterfunktionen')
        ->assertSee('Funktion suchen')
        ->assertSee('Keine Funktion gefunden.')
        ->set('functionIds', [(string) $this->fachwarte->id, (string) $this->kassenwart->id])
        ->assertSet('functionIds', [(string) $this->fachwarte->id, (string) $this->kassenwart->id]);
});

test('Übungsdienste and Anmeldungen use the same grouped picker', function () {
    Livewire::actingAs($this->admin)->test(ServiceForm::class)
        ->assertSeeInOrder(['Vorstand', 'Kassenwart', 'Fachwarte', 'Gerätewart'])
        ->assertDontSee('Fachwarte › Gerätewart')
        ->assertDontSee('Funktion suchen');

    Livewire::actingAs($this->admin)->test(FormEditor::class)
        ->assertSeeInOrder(['Vorstand', 'Kassenwart', 'Fachwarte', 'Gerätewart'])
        ->assertDontSee('Fachwarte › Gerätewart');
});

test('Mitteilungen and Unterweisungen keep offering whole functions only', function () {
    Livewire::actingAs($this->admin)->test(Editor::class)
        ->assertSeeInOrder(['Vorstand', 'Fachwarte', 'Wettkampfgruppe'])
        ->assertDontSee('Gerätewart')
        ->assertDontSee('mit allen Unterfunktionen');

    Livewire::actingAs($this->admin)->test(Topics::class)
        ->assertSee('Fachwarte')
        ->assertDontSee('Kleiderwart');
});

test('the picker stays away while no function exists', function () {
    MemberFunction::query()->delete();

    Livewire::actingAs($this->admin)->test(EventForm::class)
        ->assertDontSee('Für Funktionen (zusätzlich)');
});
