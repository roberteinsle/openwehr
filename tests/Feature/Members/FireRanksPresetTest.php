<?php

use App\Filament\Pages\OrganizationSettingsPage;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Models\Module;
use App\Models\Setting;
use App\Models\User;
use App\Support\FireRanks;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Modules\Personalverwaltung\src\Services\PersonnelService;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

test('without a Bundesland the standard list applies, as before', function () {
    expect(FireRanks::preset())->toBe('standard')
        ->and(FireRanks::for('male'))->toHaveCount(20)
        ->and(FireRanks::for('male')[0])->toBe('Feuerwehrmann-Anwärter')
        ->and(FireRanks::maxStep())->toBe(19);
});

test('every preset has a source and matching male and female lists', function () {
    expect(FireRanks::PRESETS)->toHaveCount(17); // standard + 16 Länder

    foreach (FireRanks::PRESETS as $key => $preset) {
        expect($preset['label'])->not->toBeEmpty()
            ->and($preset['source'])->not->toBeEmpty()
            ->and($preset['male'])->not->toBeEmpty()
            ->and(count($preset['female']))->toBe(count($preset['male']), $key)
            ->and(array_unique($preset['male']))->toHaveCount(count($preset['male']))
            ->and(array_unique($preset['female']))->toHaveCount(count($preset['female']))
            ->and($preset['candidates'])->toBeIn([0, 1]);

        // The female form differs from the male one at every step
        foreach ($preset['male'] as $i => $male) {
            expect($preset['female'][$i])->not->toBe($male, "$key step $i");
        }
    }
});

test('a chosen Bundesland switches lists, steps and labels', function () {
    FireRanks::choose('nw');

    expect(FireRanks::preset())->toBe('nw')
        ->and(Setting::get(FireRanks::KEY))->toBe('nw')
        ->and(FireRanks::for('female'))->toContain('Unterbrandmeisterin')->not->toContain('Löschmeisterin')
        ->and(FireRanks::stepOf('Unterbrandmeister'))->toBe(4)
        ->and(FireRanks::stepOf('Löschmeister'))->toBeNull()
        ->and(FireRanks::maxStep())->toBe(10)
        ->and(FireRanks::label(4))->toBe('Unterbrandmeister / Unterbrandmeisterin')
        ->and(FireRanks::translate('Hauptfeuerwehrmann', 'male', 'female'))->toBe('Hauptfeuerwehrfrau');

    FireRanks::choose('by');
    expect(FireRanks::for('male')[0])->toBe('Feuerwehranwärter')
        ->and(FireRanks::for('female')[0])->toBe('Feuerwehranwärterin');

    // Standard or an unknown key removes the setting again
    FireRanks::choose('standard');
    expect(FireRanks::preset())->toBe('standard')->and(Setting::where('key', FireRanks::KEY)->exists())->toBeFalse();
    FireRanks::choose('xx');
    expect(FireRanks::preset())->toBe('standard');
});

test('presets without an official source read are marked in the select', function () {
    $options = FireRanks::presets();

    expect($options['standard'])->toBe('Standard (Schleswig-Holstein mit NRW-Ergänzungen)')
        ->and($options['nw'])->toBe('Nordrhein-Westfalen')
        ->and($options['hb'])->toEndWith('(bitte prüfen)');
});

test('Anwärter are recognised with every preset', function (string $rank) {
    FireRanks::choose('nw');

    expect(FireRanks::isCandidate($rank))->toBeTrue();
})->with([
    'Feuerwehrmann-Anwärter', 'Feuerwehrfrau-Anwärterin', 'Feuerwehrmannanwärter', 'Feuerwehrfrauanwärterin',
    'Feuerwehranwärter', 'Feuerwehranwärterin', 'Feuerwehrmann im Praktikum', 'Feuerwehrfrau im Praktikum', 'Anwärter (Jugend)',
]);

test('other ranks are no Anwärter', function () {
    foreach ([null, '', 'Feuerwehrmann', 'Feuerwehrfrau', 'Brandmeisterin', 'Hauptbrandmeister ***'] as $rank) {
        expect(FireRanks::isCandidate($rank))->toBeFalse();
    }
});

test('the admin chooses the Bundesland under Einstellungen', function () {
    Livewire::actingAs($this->admin)->test(OrganizationSettingsPage::class)
        ->assertSet('org_state', 'standard')
        ->set('org_state', 'sn')
        ->call('save')
        ->assertHasNoErrors();

    app()->forgetInstance(FireRanks::class.'.preset');
    expect(FireRanks::preset())->toBe('sn');

    Livewire::actingAs($this->admin)->test(OrganizationSettingsPage::class)
        ->set('org_state', 'xx')
        ->call('save')
        ->assertHasErrors(['org_state']);
});

test('the member form offers the ranks of the chosen Bundesland and keeps an older rank', function () {
    FireRanks::choose('he');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $member = User::factory()->create(['gender' => 'male', 'rank' => 'Hauptfeuerwehrmann ***']);

    Livewire::actingAs($this->admin)->test(EditUser::class, ['record' => $member->getRouteKey()])
        ->assertSee('Hauptfeuerwehrmann *** (bisher)')
        ->fillForm(['rank' => 'Oberlöschmeister'])
        ->call('save')
        ->assertHasNoErrors();

    expect($member->fresh()->rank)->toBe('Oberlöschmeister');
});

test('Befördern follows the chosen Bundesland', function () {
    FireRanks::choose('nw');
    Module::where('key', 'personalverwaltung')->update(['is_active' => true]);
    Cache::forget('modules_active_keys');
    $this->travelTo(Carbon::parse('2027-06-01 12:00', 'Europe/Berlin'));
    $pv = User::factory()->create();
    $pv->moduleAccess()->create(['module' => 'personalverwaltung', 'role' => 'personalverwalter']);
    $hanna = User::factory()->create(['name' => 'Hanna Hydrant', 'gender' => 'female', 'rank' => 'Hauptfeuerwehrfrau']);
    $bernd = User::factory()->create(['name' => 'Bernd Blaulicht', 'gender' => 'male', 'rank' => 'Löschmeister']);

    $result = app(PersonnelService::class)->promote($pv, [$hanna->id, $bernd->id], null, null);

    // NRW: Hauptfeuerwehrfrau → Unterbrandmeisterin; Löschmeister is not on the NRW list, so skipped
    expect($hanna->fresh()->rank)->toBe('Unterbrandmeisterin')
        ->and($result['skipped'])->toBe(['Bernd Blaulicht'])
        ->and($bernd->fresh()->rank)->toBe('Löschmeister');
});
