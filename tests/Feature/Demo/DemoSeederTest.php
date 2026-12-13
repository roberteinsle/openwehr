<?php

use App\Models\Guardian;
use App\Models\Module;
use App\Models\User;
use App\Services\ModuleRegistry;
use App\Support\Demo;
use Database\Seeders\Demo\DemoSeeder;
use Modules\Atemschutz\src\Models\Operation;
use Modules\Atemschutz\src\Models\Wearer;
use Modules\Atemschutz\src\Services\ReadinessService;
use Modules\Einsatzbericht\src\Models\Report;
use Modules\Fahrzeugbuchung\src\Models\Booking;
use Modules\Kalender\src\Models\Event;
use Modules\Uebungsdienste\src\Models\Service;

// Runs the whole demo seeder: a migration that breaks it fails here, not on the demo instance at night
it('seeds the sample Wehr with every demo account and all modules on', function () {
    $this->seed(DemoSeeder::class);

    foreach (Demo::ACCOUNTS as $account) {
        $model = $account['guard'] === 'guardian' ? Guardian::class : User::class;
        expect($model::where('email', $account['email'])->exists())->toBeTrue($account['email']);
    }
    expect(User::where('email', Demo::ACCOUNTS['admin']['email'])->value('is_admin'))->toBeTrue()
        ->and(Module::where('is_active', true)->count())->toBe(count(app(ModuleRegistry::class)->all()))
        ->and(Demo::seeded())->toBeTrue()
        ->and(Booking::count())->toBeGreaterThan(0)
        ->and(Service::whereNotNull('event_id')->count())->toBe(Service::count())
        ->and(Event::where('starts_at', '>', now())->count())->toBeGreaterThan(5)
        ->and(Report::count())->toBeGreaterThan(0);

    // Atemschutz: a pool with ready and not ready Geräteträger, only finished Überwachungen
    $states = app(ReadinessService::class)->forWearers(Wearer::all());
    expect(Wearer::count())->toBeGreaterThan(5)
        ->and(collect($states)->where('ready', true)->count())->toBeGreaterThan(3)
        ->and(collect($states)->where('ready', false)->count())->toBeGreaterThan(0)
        ->and(Operation::count())->toBe(2)
        ->and(Operation::whereNull('ended_at')->exists())->toBeFalse()
        ->and(Operation::whereNotNull('report_id')->count())->toBe(1);

    // Only invented addresses
    expect(User::whereNotNull('email')->where('email', 'not like', '%@example.com')->exists())->toBeFalse()
        ->and(Guardian::where('email', 'not like', '%@example.com')->exists())->toBeFalse();
});

it('lets every demo account open its start page', function () {
    config(['demo.enabled' => true]);
    $this->seed(DemoSeeder::class);

    foreach (Demo::ACCOUNTS as $key => $account) {
        $this->post('/demo/anmelden/'.$key)->assertRedirect();
        $this->get($account['guard'] === 'guardian' ? '/eltern' : '/')->assertOk();
        $this->post('/eltern/abmelden');
    }
});
