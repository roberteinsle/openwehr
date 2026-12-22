<?php

use App\Filament\Resources\GroupResource\Pages\EditGroup;
use App\Filament\Resources\GroupResource\Pages\ListGroups;
use App\Models\Group;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(User::factory()->admin()->create());
});

test('groups can be reordered by drag and drop', function () {
    Group::query()->delete();
    $a = Group::create(['name' => 'Aktive', 'sort_order' => 1]);
    $b = Group::create(['name' => 'Jugendfeuerwehr', 'sort_order' => 2]);
    $c = Group::create(['name' => 'Musikzug', 'sort_order' => 3]);

    Livewire::test(ListGroups::class)
        ->call('toggleTableReordering')
        ->call('reorderTable', [(string) $c->id, (string) $a->id, (string) $b->id]);

    expect(Group::orderBy('sort_order')->pluck('name')->all())->toBe(['Musikzug', 'Aktive', 'Jugendfeuerwehr']);
});

test('the group list shows a labelled reorder button', function () {
    Livewire::test(ListGroups::class)
        ->assertSee('Reihenfolge ändern')
        ->call('toggleTableReordering')
        ->assertSee('Fertig');
});

test('an admin sets the Kürzel for the Kalender-Abo; empty means the suggestion by the name', function () {
    $group = Group::create(['name' => 'Löschzug Nord']);
    expect($group->shortName())->toBe('Löschzug Nord')
        ->and(Group::suggestedShortName('Kinderfeuerwehr'))->toBe('KF');

    Livewire::test(EditGroup::class, ['record' => $group->id])
        ->fillForm(['short_name' => 'Viel zu langes Kürzel'])->call('save')->assertHasFormErrors(['short_name'])
        ->fillForm(['short_name' => 'LZN'])->call('save')->assertHasNoFormErrors();
    expect($group->refresh()->shortName())->toBe('LZN');

    Livewire::test(EditGroup::class, ['record' => $group->id])->fillForm(['name' => 'Jugendfeuerwehr', 'short_name' => ''])->call('save');
    expect($group->refresh()->shortName())->toBe('JF');
});
