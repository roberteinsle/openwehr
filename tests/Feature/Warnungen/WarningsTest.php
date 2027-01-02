<?php

use App\Livewire\Dashboard\Home;
use App\Models\MemberFunction;
use App\Models\Module;
use App\Models\User;
use App\Services\MonitorRegistry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Warnungen\src\Filament\Pages\SettingsPage;
use Modules\Warnungen\src\Models\Warning;
use Modules\Warnungen\src\Notifications\SourceFailedNotification;
use Modules\Warnungen\src\Notifications\WarningNotification;
use Modules\Warnungen\src\Services\WarningService;

beforeEach(function () {
    Module::where('key', 'warnungen')->update(['is_active' => true, 'auto_assign' => true]);
    Cache::forget('modules_active_keys');
    Notification::fake();
    Http::preventStrayRequests();
    $this->travelTo(Carbon::parse('2027-07-01 14:00', 'Europe/Berlin'));

    $this->admin = User::factory()->create(['name' => 'Wehrführer Wagner', 'is_admin' => true]);
    $this->hanna = User::factory()->create(['name' => 'Hanna Hydrant']);
    $this->bernd = User::factory()->create(['name' => 'Bernd Blaulicht']);
    $this->service = app(WarningService::class);
});

function ninaItem(string $id, string $severity, string $provider = 'MOWAS', string $msgType = 'Alert', string $headline = 'Großbrand in Musterstadt'): array
{
    return ['id' => $id, 'payload' => ['version' => 1, 'type' => 'ALERT', 'id' => $id, 'data' => [
        'headline' => $headline, 'provider' => $provider, 'severity' => $severity, 'msgType' => $msgType,
    ]], 'i18nTitle' => ['de' => $headline], 'sent' => '2027-07-01T13:50:00+02:00'];
}

function ninaDetail(string $headline, string $severity = 'Severe'): array
{
    return ['identifier' => 'x', 'info' => [[
        'language' => 'de-DE', 'severity' => $severity, 'headline' => $headline,
        'description' => 'Starke Rauchentwicklung.<br/>Fenster und Türen geschlossen halten.',
        'instruction' => 'Meiden Sie das Gebiet.', 'expires' => '2027-07-01T20:00:00+02:00',
        'area' => [['areaDesc' => 'Musterstadt']],
    ]]];
}

function dwdFeature(string $id, string $severity, string $headline = 'Amtliche UNWETTERWARNUNG vor ORKANBÖEN', string $urgency = 'Immediate'): array
{
    return ['type' => 'Feature', 'properties' => [
        'IDENTIFIER' => $id, 'MSGTYPE' => 'Alert', 'SEVERITY' => $severity, 'URGENCY' => $urgency, 'EVENT' => 'ORKANBÖEN',
        'HEADLINE' => $headline, 'DESCRIPTION' => 'Es treten Orkanböen bis 120 km/h auf.', 'INSTRUCTION' => 'Gebäude nicht verlassen.',
        'AREADESC' => 'Gemeinde Musterstadt', 'ONSET' => '2027-07-01T12:00:00Z', 'EXPIRES' => '2027-07-01T22:00:00Z', 'WARNCELLID' => 812345678,
    ]];
}

function odlFeature(float $value, int $status = 1): array
{
    return ['type' => 'FeatureCollection', 'features' => [['type' => 'Feature', 'properties' => [
        'kenn' => '012345678', 'name' => 'Musterstadt', 'site_status' => $status, 'site_status_text' => 'in Betrieb',
        'value' => $value, 'unit' => 'µSv/h', 'end_measure' => '2027-07-01T12:00:00Z',
    ]]]];
}

function warnSettings(array $values): void
{
    WarningService::saveSettings($values);
}

test('NINA: warnings of the Landkreis from the minimum level are shown and told to everyone, once', function () {
    warnSettings(['nina' => true, 'nina_ars' => '01234', 'nina_min_level' => 2]);
    expect(WarningService::settings()['nina_ars'])->toBe('012340000000');

    Http::fake([
        'warnung.bund.de/api31/dashboard/012340000000.json' => Http::response([
            ninaItem('mow.DE-XX-001', 'Severe'),
            ninaItem('mow.DE-XX-002', 'Minor', headline: 'Trinkwasser abkochen'),
        ]),
        'warnung.bund.de/api31/warnings/mow.DE-XX-001.json' => Http::response(ninaDetail('Großbrand in Musterstadt')),
        'warnung.bund.de/api31/warnings/*' => Http::response(ninaDetail('Trinkwasser abkochen', 'Minor')),
    ]);

    $this->service->scan();

    // Both are stored, the Kameraden see only the one from the minimum level on
    expect(Warning::count())->toBe(2)->and(Warning::where('external_id', 'mow.DE-XX-002')->value('hidden_reason'))->toBe('level');
    $warning = Warning::shown()->sole();
    expect(WarningService::current()->pluck('id')->all())->toBe([$warning->id]);
    expect($warning->title)->toBe('Großbrand in Musterstadt')->and($warning->level)->toBe(3)->and($warning->levelLabel())->toBe('Gefahr')
        ->and($warning->description)->toBe("Starke Rauchentwicklung.\nFenster und Türen geschlossen halten.")
        ->and($warning->instruction)->toBe('Meiden Sie das Gebiet.')->and($warning->area)->toBe('Musterstadt')
        ->and($warning->sourceLabel())->toBe('MoWaS')->and($warning->expires_at->toIso8601String())->toBe('2027-07-01T18:00:00+00:00');

    // Push by default for every Kamerad, mail only from level 4
    Notification::assertSentTo([$this->admin, $this->hanna, $this->bernd], WarningNotification::class, fn ($n, $channels) => $channels === ['database']);

    // The next scan tells nobody again
    Notification::fake();
    $this->service->scan();
    Notification::assertNothingSent();
    expect(Warning::count())->toBe(2);
});

test('a warning that rises is told again, one that disappears or is cancelled ends', function () {
    warnSettings(['nina' => true, 'nina_ars' => '012340000000', 'mail_level' => 4]);
    $detail = 'warnung.bund.de/api31/warnings/*';

    Http::fake(['*/dashboard/*' => Http::sequence()
        ->push([ninaItem('mow.1', 'Severe')])
        ->push([ninaItem('mow.1', 'Extreme')])
        ->push([ninaItem('mow.1', 'Extreme', msgType: 'Cancel')]),
        $detail => Http::sequence()->push(ninaDetail('Großbrand in Musterstadt', 'Severe'))->push(ninaDetail('Großbrand in Musterstadt', 'Extreme'))->push(ninaDetail('Großbrand in Musterstadt', 'Extreme')),
    ]);

    $this->service->scan();
    Notification::fake();
    $this->service->scan();

    expect(Warning::sole()->level)->toBe(4);
    Notification::assertSentTo($this->hanna, WarningNotification::class,
        fn ($n, $channels) => $channels === ['mail', 'database'] && str_starts_with($n->toMail($this->hanna)->subject, 'Verschärft: Extreme Gefahr'));

    $this->service->scan();
    expect(Warning::sole()->ended_at)->not->toBeNull()->and(WarningService::current())->toBeEmpty();
});

test('the DWD is shown only from Stufe 3 – directly and inside NINA – and NINA leaves it out while the DWD is asked', function () {
    warnSettings(['nina' => true, 'nina_ars' => '012340000000', 'nina_min_level' => 1]);
    Http::fake([
        '*/dashboard/*' => Http::response([
            ninaItem('dwdmap.1', 'Moderate', 'DWD', headline: 'Amtliche WARNUNG vor STURMBÖEN'),
            ninaItem('dwdmap.2', 'Severe', 'DWD', headline: 'Amtliche UNWETTERWARNUNG vor ORKANBÖEN'),
        ]),
        '*/warnings/*' => Http::response([], 404),
        'maps.dwd.de/*' => Http::response(['type' => 'FeatureCollection', 'features' => [
            dwdFeature('dwd.1', 'Moderate', 'Amtliche WARNUNG vor STURMBÖEN'),
            dwdFeature('dwd.2', 'Severe'),
            dwdFeature('dwd.3', 'Extreme', 'Vorabinformation UNWETTER', 'Future'),
        ]]),
    ]);

    $this->service->scan();
    expect(Warning::shown()->pluck('external_id')->all())->toBe(['dwdmap.2'])->and(Warning::shown()->sole()->levelLabel())->toBe('Unwetterwarnung')
        ->and(Warning::where('external_id', 'dwdmap.1')->value('hidden_reason'))->toBe('level');

    warnSettings(['dwd' => true, 'dwd_warncell' => '812345678']);
    $this->service->scan();

    expect(WarningService::current()->pluck('external_id')->all())->toBe(['dwd.2'])
        ->and(Warning::where('external_id', 'dwdmap.2')->value('hidden_reason'))->toBe('duplicate')
        ->and(Warning::where('external_id', 'dwd.1')->value('hidden_reason'))->toBe('level')
        ->and(Warning::where('external_id', 'dwd.3')->value('hidden_reason'))->toBe('advance');
    Http::assertSent(fn ($request) => str_contains($request->url(), 'maps.dwd.de') && str_contains(urldecode($request->url()), "WARNCELLID='812345678'")
        && str_contains($request->url(), 'Warnungen_Gemeinden'));
    // The same Unwetter again under the DWD's own id is not told a second time
    Notification::assertSentToTimes($this->hanna, WarningNotification::class, 1);
});

test('DWD: a Landkreis keeps every warning of a bulletin, and the next bulletin makes no new ones', function (string $warncell) {
    // All warnings in the Landkreise layer carry the IDENTIFIER of the bulletin
    $feature = function (string $bulletin, string $code, string $severity, string $headline) use ($warncell): array {
        $feature = dwdFeature($bulletin, $severity, $headline);
        unset($feature['properties']['WARNCELLID']);
        $feature['properties'] += ['GC_WARNCELLID' => (int) $warncell, 'EC_II' => $code, 'ALTITUDE' => 1968.50394];

        return $feature;
    };
    $bulletin = fn (string $id) => ['features' => [
        $feature($id, '53', 'Severe', 'Amtliche UNWETTERWARNUNG vor ORKANBÖEN'),
        $feature($id, '22', 'Minor', 'Amtliche WARNUNG vor FROST'),
    ]];
    warnSettings(['dwd' => true, 'dwd_warncell' => $warncell]);
    Http::fake(['maps.dwd.de/*' => Http::sequence()->push($bulletin('bulletin.1'))->push($bulletin('bulletin.2'))->push(['features' => []])]);

    $this->service->scan();
    Http::assertSent(fn ($request) => $request['typeName'] === 'dwd:Warnungen_Landkreise' && $request['CQL_FILTER'] === "GC_WARNCELLID='".$warncell."'");
    expect(Warning::count())->toBe(2)->and(WarningService::current()->pluck('title')->all())->toBe(['Amtliche UNWETTERWARNUNG vor ORKANBÖEN']);

    $this->service->scan();
    expect(Warning::count())->toBe(2)->and(Warning::whereNotNull('ended_at')->count())->toBe(0);
    Notification::assertSentToTimes($this->hanna, WarningNotification::class, 1);

    $this->service->scan();
    expect(Warning::whereNull('ended_at')->count())->toBe(0);
})->with(['Landkreis' => '112345000', 'part of a Landkreis' => '912345001']);

test('ODL: a value over the threshold opens a warning, a value below ends it', function () {
    warnSettings(['odl' => true, 'odl_kenn' => '012345678', 'odl_threshold' => '0,3', 'push' => 'functions', 'function_ids' => []]);
    Http::fake(['www.imis.bfs.de/*' => Http::sequence()->push(odlFeature(0.11))->push(odlFeature(0.42))->push(odlFeature(0.45))->push(odlFeature(0.12))]);

    $this->service->scan();
    expect(Warning::count())->toBe(0)->and(WarningService::status()['odl']['value'])->toBe('0,11 µSv/h (Musterstadt)');

    $this->service->scan();
    $this->service->scan();
    $warning = Warning::sole();
    expect($warning->title)->toBe('Erhöhte Ortsdosisleistung an der Messstelle Musterstadt')->and($warning->description)->toContain('0,45 µSv/h')
        ->and($warning->levelLabel())->toBe('Schwelle überschritten');
    // Push to Funktionen, but none chosen: nobody
    Notification::assertNothingSent();

    $this->service->scan();
    expect($warning->fresh()->ended_at)->not->toBeNull();
});

test('push goes to the chosen Funktionen only, and a Kamerad can switch it off for himself', function () {
    $wf = MemberFunction::create(['name' => 'Wehrführung']);
    $this->bernd->functions()->attach($wf);
    warnSettings(['dwd' => true, 'dwd_warncell' => '812345678', 'push' => 'functions', 'function_ids' => [$wf->id]]);
    Http::fake(['maps.dwd.de/*' => Http::response(['features' => [dwdFeature('dwd.9', 'Severe')]])]);

    $this->actingAs($this->hanna)->get(route('warnungen.index'))->assertOk()->assertSee('Eure Wehr schickt Warnungen gerade nicht an dich per Push');

    $this->service->scan();
    Notification::assertSentTo($this->bernd, WarningNotification::class);
    Notification::assertNotSentTo($this->hanna, WarningNotification::class);

    // Bernd opts out
    $this->actingAs($this->bernd)->post(route('warnungen.notifications'), ['on' => 0])->assertRedirect(route('warnungen.index'));
    expect(WarningService::notifies($this->bernd))->toBeFalse()->and($this->service->recipients())->toBeEmpty();
    $this->actingAs($this->bernd)->get(route('warnungen.index'))->assertSee('Benachrichtigungen einschalten');
    $this->actingAs($this->bernd)->post(route('warnungen.notifications'), ['on' => 1]);
    expect(WarningService::notifies($this->bernd))->toBeTrue();
});

test('a failing source keeps its warnings and is reported to the admins once after an hour', function () {
    warnSettings(['dwd' => true, 'dwd_warncell' => '812345678']);
    Http::fake(['maps.dwd.de/*' => Http::sequence()->push(['features' => [dwdFeature('dwd.1', 'Severe')]])->whenEmpty(Http::response('down', 503))]);

    $this->service->scan();
    Notification::fake();
    $this->service->scan();
    expect(WarningService::current())->toHaveCount(1)->and(WarningService::status()['dwd']['error'])->toContain('HTTP 503');
    Notification::assertNothingSent();

    $this->travel(61)->minutes();
    $this->service->scan();
    $this->service->scan();
    Notification::assertSentToTimes($this->admin, SourceFailedNotification::class, 1);
    Notification::assertNotSentTo($this->hanna, SourceFailedNotification::class);
});

test('the settings refuse wrong keys and a source without its key', function (array $values, string $field) {
    expect(fn () => warnSettings($values))->toThrow(ValidationException::class);
    try {
        warnSettings($values);
    } catch (ValidationException $e) {
        expect(array_keys($e->errors()))->toContain($field);
    }
})->with([
    'NINA without key' => [['nina' => true, 'nina_ars' => ''], 'nina_ars'],
    'short ARS' => [['nina_ars' => '123'], 'nina_ars'],
    'DWD warncell' => [['dwd' => true, 'dwd_warncell' => '12345'], 'dwd_warncell'],
    'ODL without threshold' => [['odl' => true, 'odl_kenn' => '012345678'], 'odl_kenn'],
    'threshold' => [['odl_threshold' => 'viel'], 'odl_threshold'],
    'SQL in the key' => [['nina' => true, 'nina_ars' => "' OR '1'='1"], 'nina_ars'],
]);

test('the start page shows warnings under the Mitteilungen, the monitor field lists them', function () {
    Livewire::actingAs($this->hanna)->test(Home::class)->assertDontSee('Details und Hinweise');

    Warning::create(['source' => 'dwd', 'external_id' => 'dwd.1', 'provider' => 'DWD', 'level' => 3, 'title' => 'Amtliche UNWETTERWARNUNG vor ORKANBÖEN',
        'instruction' => 'Gebäude nicht verlassen.', 'expires_at' => now()->addHours(5)]);
    Warning::create(['source' => 'nina', 'external_id' => 'mow.old', 'level' => 2, 'title' => 'Vorbei', 'ended_at' => now()]);

    Livewire::actingAs($this->hanna)->test(Home::class)->assertSee('Amtliche Warnung')->assertSee('Details und Hinweise')->assertSee('Unwetterwarnung')->assertDontSee('Vorbei');
    $this->actingAs($this->hanna)->get(route('warnungen.index'))->assertOk()->assertSee('Gebäude nicht verlassen.')->assertSee('Vergangene Warnungen');

    $html = (string) app(MonitorRegistry::class)->render('warnungen.aktuell', ['size' => 'half', 'group_ids' => [], 'covered' => []]);
    expect($html)->toContain('ORKANBÖEN')->not->toContain('Vorbei');
});

test('only admins reach the settings page, which saves and asks the sources', function () {
    $this->actingAs($this->hanna)->get(SettingsPage::getUrl(panel: 'admin'))->assertForbidden();
    $this->actingAs($this->admin)->get(SettingsPage::getUrl(panel: 'admin'))->assertOk()->assertSee('NINA');

    Http::fake(['www.imis.bfs.de/*' => Http::response(odlFeature(0.09))]);
    Livewire::actingAs($this->admin)->test(SettingsPage::class)
        ->set('form.odl', true)->set('form.odl_kenn', '012345678')->set('form.odl_threshold', '')->call('save')->assertHasErrors(['form.odl_kenn'])
        ->set('form.odl_threshold', '0,25')->call('save')->assertHasNoErrors()
        ->call('scanNow')->assertSet('scanResult.odl', 'Messwert 0,09 µSv/h, unter der Schwelle');

    expect(WarningService::settings()['odl_threshold'])->toBe(0.25);
});

test('the scan command does nothing without an enabled source or in the demo', function () {
    $this->artisan('warnungen:scan')->assertSuccessful();
    Http::assertNothingSent();

    warnSettings(['dwd' => true, 'dwd_warncell' => '812345678']);
    config(['demo.enabled' => true]);
    $this->artisan('warnungen:scan')->assertSuccessful();
    Http::assertNothingSent();
});

test('the admin sees every message with its time, the Kameraden only those from the chosen levels', function () {
    warnSettings(['dwd' => true, 'dwd_warncell' => '812345678']);
    Http::fake(['maps.dwd.de/*' => Http::response(['features' => [
        dwdFeature('dwd.1', 'Minor', 'Amtliche WARNUNG vor FROST'),
        dwdFeature('dwd.2', 'Extreme', 'Vorabinformation UNWETTER', 'Future'),
    ]])]);
    $this->service->scan();

    Notification::assertNothingSent();
    expect(WarningService::current())->toBeEmpty()->and(WarningService::log())->toHaveCount(2);
    Livewire::actingAs($this->hanna)->test(Home::class)->assertDontSee('FROST');
    $this->actingAs($this->hanna)->get(route('warnungen.index'))->assertOk()->assertDontSee('FROST');
    $html = (string) app(MonitorRegistry::class)->render('warnungen.aktuell', ['size' => 'half', 'group_ids' => [], 'covered' => []]);
    expect($html)->not->toContain('FROST');

    $this->actingAs($this->admin)->get('/admin/warnungen')->assertOk()
        ->assertSee('Alle Meldungen')->assertSee('Amtliche WARNUNG vor FROST')->assertSee('01.07.2027 14:00')
        ->assertSee('unter der gewählten Stufe')->assertSee('Vorabinformation');
    $this->actingAs($this->hanna)->get('/admin/warnungen')->assertForbidden();

    // The admin lowers the DWD level: from the next scan on the Kameraden see the Frost too
    warnSettings(['dwd_min_level' => 1]);
    $this->service->scan();
    expect(WarningService::current()->pluck('external_id')->all())->toBe(['dwd.1']);
    Notification::assertSentTo($this->hanna, WarningNotification::class);
});
