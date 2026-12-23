<?php

use App\Filament\YouthNavigation;
use App\Models\Group;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;

/** @return array<string, array<int, string>> top-level labels of the core menu with their sub-menu */
function adminCoreMenu(): array
{
    Filament::setCurrentPanel('admin');
    $core = collect(Filament::getNavigation())->first(fn (NavigationGroup $group) => blank($group->getLabel()));

    return collect($core->getItems())->mapWithKeys(fn (NavigationItem $item) => [
        $item->getLabel() => collect($item->getChildItems())->map(fn (NavigationItem $child) => $child->getLabel())->values()->all(),
    ])->all();
}

test('the admin menu keeps the pages of the Jugendfeuerwehr apart from those of the whole Wehr', function () {
    Group::create(['name' => 'Jugendfeuerwehr']);
    $this->actingAs(User::factory()->create(['is_admin' => true]));

    $menu = adminCoreMenu();

    expect($menu['Kameraden'])->toEqualCanonicalizing(['Abteilungen', 'Funktionen', 'Ansprechpartner', 'Push-Erreichbarkeit', 'Zugang Kameraden'])
        ->and($menu[YouthNavigation::LABEL])->toBe(['Eltern', 'Altersübergänge', 'Zugang Jugend']);
    // Right below Kameraden
    $labels = array_keys($menu);
    expect(array_search(YouthNavigation::LABEL, $labels))->toBe(array_search('Kameraden', $labels) + 1);
});

test('without a Jugendabteilung there is no menu Jugend and Eltern stands under Kameraden', function () {
    Group::query()->update(['is_youth' => false]);
    $this->actingAs(User::factory()->create(['is_admin' => true]));

    $menu = adminCoreMenu();

    expect($menu)->not->toHaveKey(YouthNavigation::LABEL)
        ->and($menu['Kameraden'])->toContain('Eltern')->not->toContain('Altersübergänge')->not->toContain('Zugang Jugend');
});

test('module managers do not see the menu Jugend', function () {
    Group::create(['name' => 'Jugendfeuerwehr']);
    $this->actingAs(User::factory()->create());

    expect(YouthNavigation::isShown())->toBeFalse();
});
