<?php

use App\Models\AppError;
use App\Models\Module;
use App\Models\User;
use App\Services\AddressSuggestions;
use App\Services\Geocoder;
use App\Services\ServiceSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Modules\Einsatzbericht\src\Livewire\ReportEditor;
use Modules\Einsatzbericht\src\Services\ReportService;
use Modules\Objektplaene\src\Livewire\ObjectForm;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-05-10 20:00', 'Europe/Berlin'));
    app(ServiceSettings::class)->saveGoogleMapsKey('AIza-test');
    Http::fake([
        'maps.googleapis.com/*' => Http::response(['status' => 'OK', 'results' => [['geometry' => ['location' => ['lat' => 51.2, 'lng' => 10.3]]]]]),
        'places.googleapis.com/v1/places:autocomplete' => Http::response(['suggestions' => [['placePrediction' => ['placeId' => 'ChIJ-haupt-5', 'text' => ['text' => 'Hauptstraße 5'],
            'structuredFormat' => ['mainText' => ['text' => 'Hauptstraße 5'], 'secondaryText' => ['text' => 'Musterstadt, Deutschland']]]]]]),
        'places.googleapis.com/v1/places/*' => Http::response(['formattedAddress' => 'Hauptstraße 5, 12345 Musterstadt', 'location' => ['latitude' => 51.2, 'longitude' => 10.3]]),
    ]);
});

test('over the daily limit nothing goes to Google, the admins see it once, and midnight in Berlin starts anew', function () {
    config(['services.google.daily.geocoding' => 2]);
    $geocoder = app(Geocoder::class);

    expect($geocoder->locate('Weg 1'))->not->toBeNull()->and($geocoder->locate('Weg 2'))->not->toBeNull()
        ->and($geocoder->limitReached())->toBeFalse()
        ->and($geocoder->locate('Weg 3'))->toBeNull()->and($geocoder->locate('Weg 4'))->toBeNull()
        ->and($geocoder->limitReached())->toBeTrue();
    Http::assertSentCount(2);
    expect(AppError::where('message', 'like', 'Tageslimit für Google erreicht%')->sole()->count)->toBe(1);

    $this->travelTo(Carbon::parse('2027-05-11 00:01', 'Europe/Berlin'));
    expect($geocoder->locate('Weg 5'))->not->toBeNull();
});

test('one Kamerad uses at most half, so others and alarms still get through', function () {
    config(['services.google.daily.geocoding' => 4]);
    $geocoder = app(Geocoder::class);
    $this->actingAs(User::factory()->create());
    foreach (range(1, 5) as $i) {
        $geocoder->locate("Weg {$i}");
    }
    Http::assertSentCount(2);
    expect($geocoder->limitReached())->toBeTrue()->and(AppError::count())->toBe(0);

    $this->actingAs(User::factory()->create());
    expect($geocoder->limitReached())->toBeFalse()->and($geocoder->locate('Weg 6'))->not->toBeNull();
    auth()->logout();
    expect($geocoder->locate('Weg 7'))->not->toBeNull();
});

test('suggestions: known ones cost nothing, over the limit there are none', function () {
    config(['services.google.daily.autocomplete' => 1]);
    $suggestions = app(AddressSuggestions::class);

    expect($suggestions->suggest('Hauptstr', 's'))->toHaveCount(1)->and($suggestions->suggest('Hauptstr', 's'))->toHaveCount(1)
        ->and($suggestions->suggest('Schulweg', 's'))->toBe([]);
    Http::assertSentCount(1);
});

test('the Einsatzbericht takes the text of the suggestion when its details are over the limit', function () {
    config(['services.google.daily.details' => 0]);
    Module::where('key', 'einsatzbericht')->update(['is_active' => true]);
    Cache::forget('modules_active_keys');
    $leader = User::factory()->admin()->create();
    $report = app(ReportService::class)->create($leader);

    Livewire::actingAs($leader)->test(ReportEditor::class, ['report' => $report])
        ->set('form.address', 'Hauptstr')->call('chooseAddress', 'ChIJ-haupt-5')
        ->assertSet('form.address', 'Hauptstraße 5, Musterstadt');
});

test('the Objektplan form says that the limit is reached', function () {
    config(['services.google.daily.geocoding' => 0]);
    Module::where('key', 'objektplaene')->update(['is_active' => true]);
    Cache::forget('modules_active_keys');

    Livewire::actingAs(User::factory()->admin()->create())->test(ObjectForm::class)
        ->set('form.address', 'Weg 1')->call('locateAddress')->assertSee('Das Tageslimit für die Adresssuche ist erreicht');
});
