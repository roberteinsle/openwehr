<?php

use App\Filament\Pages\OrganizationSettingsPage;
use App\Models\Group;
use App\Models\Guardian;
use App\Models\Setting;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

const IMPRINT = 'https://www.ff-musterstadt.de/impressum';
const PRIVACY = 'https://www.ff-musterstadt.de/datenschutz';

test('without addresses no page shows an empty link', function () {
    $this->get(route('auth.magic-link.form'))->assertOk()->assertDontSee('data-legal-links', false);
});

test('Impressum and Datenschutz are linked before the login, for Kameraden and for parents', function () {
    Setting::set('org_imprint_url', IMPRINT);
    Setting::set('org_privacy_url', PRIVACY);

    $this->get(route('auth.magic-link.form'))->assertOk()->assertSee(IMPRINT)->assertSee(PRIVACY);
    $this->actingAs(User::factory()->create())->get(route('home'))->assertOk()->assertSee(IMPRINT)->assertSee(PRIVACY);

    auth('web')->logout();
    $child = User::factory()->create(['name' => 'Finn Fackel', 'email' => null]);
    $child->groups()->attach(Group::create(['name' => 'Jugendfeuerwehr', 'is_youth' => true]));
    $guardian = Guardian::create(['user_id' => $child->id, 'name' => 'Petra Fackel', 'email' => 'petra@example.com']);
    $this->actingAs($guardian, 'guardian')
        ->followingRedirects()->get(route('parents.index'))->assertOk()->assertSee(PRIVACY);
});

test('an admin enters the addresses, only as web addresses', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(OrganizationSettingsPage::class)
        ->set('org_privacy_url', 'javascript:alert(1)')->call('save')->assertHasErrors('org_privacy_url')
        ->set('org_privacy_url', PRIVACY)->set('org_imprint_url', IMPRINT)->call('save')->assertHasNoErrors();
    expect(Setting::get('org_privacy_url'))->toBe(PRIVACY)->and(Setting::get('org_imprint_url'))->toBe(IMPRINT);

    Livewire::test(OrganizationSettingsPage::class)->assertSet('org_privacy_url', PRIVACY)
        ->set('org_privacy_url', '')->call('save')->assertHasNoErrors();
    expect(Setting::get('org_privacy_url'))->toBeNull();
});

test('every page offers a way past the menu', function () {
    $this->actingAs(User::factory()->create())->get(route('home'))->assertSee('href="#inhalt"', false)->assertSee('id="inhalt"', false);
});
