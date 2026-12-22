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

test('without a Bundesland Schleswig-Holstein applies', function () {
    expect(FireRanks::preset())->toBe('sh')
        ->and(FireRanks::for('male'))->toHaveCount(17)
        ->and(FireRanks::for('male')[0])->toBe('Feuerwehrmann-Anwärter')
        ->and(FireRanks::for('male'))->not->toContain('Unterbrandmeister')
        ->and(FireRanks::maxStep())->toBe(16);
});

test('every preset has a source and matching male and female lists', function () {
    expect(FireRanks::PRESETS)->toHaveCount(24);

    foreach (FireRanks::PRESETS as $key => $preset) {
        expect($preset['label'])->not->toBeEmpty()
            ->and($preset['source'])->not->toBeEmpty()
            ->and($preset['male'])->not->toBeEmpty()
            ->and(count($preset['female']))->toBe(count($preset['male']), $key)
            ->and(array_unique($preset['male']))->toHaveCount(count($preset['male']))
            ->and(array_unique($preset['female']))->toHaveCount(count($preset['female']))
            ->and($preset['candidates'])->toBeIn([0, 1]);

        // Side ladders and special ranks (Austria) included, no rank stands on two ladders
        $male = FireRanks::ranksOf($preset, 'male');
        $female = FireRanks::ranksOf($preset, 'female');
        expect(count($female))->toBe(count($male), $key)
            ->and(array_unique([...$male, ...$female]))->toHaveCount(2 * count($male), $key);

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

    // The default or an unknown key removes the setting again
    FireRanks::choose('sh');
    expect(FireRanks::preset())->toBe('sh')->and(Setting::where('key', FireRanks::KEY)->exists())->toBeFalse();
    FireRanks::choose('xx');
    expect(FireRanks::preset())->toBe('sh');
});

test('presets without an official source read are marked in the select', function () {
    $options = FireRanks::presets();

    expect($options['sh'])->toBe('Schleswig-Holstein')
        ->and($options['nw'])->toBe('Nordrhein-Westfalen')
        ->and($options['hb'])->toEndWith('(bitte prüfen)');
});

test('Anwärter are recognised with every preset', function (string $rank) {
    FireRanks::choose('nw');

    expect(FireRanks::isCandidate($rank))->toBeTrue();
})->with([
    'Feuerwehrmann-Anwärter', 'Feuerwehrfrau-Anwärterin', 'Feuerwehrmannanwärter', 'Feuerwehrfrauanwärterin',
    'Feuerwehranwärter', 'Feuerwehranwärterin', 'Feuerwehrmann im Praktikum', 'Feuerwehrfrau im Praktikum', 'Anwärter (Jugend)',
    'Probefeuerwehrmann', 'Probefeuerwehrfrau',
]);

test('other ranks are no Anwärter', function () {
    foreach ([null, '', 'Feuerwehrmann', 'Feuerwehrfrau', 'Brandmeisterin', 'Hauptbrandmeister ***'] as $rank) {
        expect(FireRanks::isCandidate($rank))->toBeFalse();
    }
});

test('the admin chooses the Bundesland under Einstellungen', function () {
    Livewire::actingAs($this->admin)->test(OrganizationSettingsPage::class)
        ->assertSet('org_state', 'sh')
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

test('Austrian presets offer Verwaltung and special ranks beside the main ladder', function () {
    FireRanks::choose('at-noe');

    expect(FireRanks::presets()['at-noe'])->toBe('Österreich: Niederösterreich')
        ->and(FireRanks::for('male'))->toContain('Probefeuerwehrmann', 'Landesbranddirektor', 'Verwaltungsmeister', 'Sachbearbeiter', 'Feuerwehrarzt')
        ->and(FireRanks::for('female'))->toContain('Verwaltungsrätin', 'Feuerwehrärztin')
        ->and(FireRanks::translate('Verwalter', 'male', 'female'))->toBe('Verwalterin')
        ->and(FireRanks::label(FireRanks::next(FireRanks::stepOf('Verwaltungsmeister')), 'male'))->toBe('Oberverwaltungsmeister')
        // Never from one ladder into the next, and special ranks have no order
        ->and(FireRanks::next(FireRanks::stepOf('Landesbranddirektor')))->toBeNull()
        ->and(FireRanks::next(FireRanks::stepOf('Verwaltungsrat')))->toBeNull()
        ->and(FireRanks::next(FireRanks::stepOf('Sachbearbeiter')))->toBeNull()
        ->and(FireRanks::next(FireRanks::maxStep()))->toBeNull();

    $sorted = collect(['Feuerwehrarzt', 'Frei', 'Verwalter', 'Feuerwehrmann', 'Brandinspektor'])->sortBy(fn ($r) => FireRanks::sortKey($r))->values()->all();
    expect($sorted)->toBe(['Brandinspektor', 'Feuerwehrmann', 'Verwalter', 'Feuerwehrarzt', 'Frei']);
});

test('Befördern stays on the ladder but may switch to another on purpose', function () {
    FireRanks::choose('at-noe');
    Module::where('key', 'personalverwaltung')->update(['is_active' => true]);
    Cache::forget('modules_active_keys');
    $pv = User::factory()->create();
    $pv->moduleAccess()->create(['module' => 'personalverwaltung', 'role' => 'personalverwalter']);
    $hanna = User::factory()->create(['name' => 'Hanna Hydrant', 'gender' => 'female', 'rank' => 'Verwaltungsmeisterin']);
    $bernd = User::factory()->create(['name' => 'Bernd Blaulicht', 'gender' => 'male', 'rank' => 'Feuerwehrarzt']);
    $service = app(PersonnelService::class);

    $result = $service->promote($pv, [$hanna->id, $bernd->id], null, null);
    expect($hanna->fresh()->rank)->toBe('Oberverwaltungsmeisterin')
        ->and($result['skipped'])->toBe(['Bernd Blaulicht']);

    // From the Verwaltungsdienst to a Charge: a lower position in the list, but another ladder
    $service->promote($pv, [$hanna->id], FireRanks::stepOf('Löschmeister'), null);
    expect($hanna->fresh()->rank)->toBe('Löschmeisterin');

    // Down the same ladder is still no Beförderung
    expect($service->promote($pv, [$hanna->id], FireRanks::stepOf('Feuerwehrmann'), null)['skipped'])->toBe(['Hanna Hydrant']);
});
