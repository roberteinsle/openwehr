<?php

use App\Console\Commands\DemoReset;
use App\Models\Guardian;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\User;
use App\Services\PushService;
use App\Support\Demo;
use Illuminate\Support\Facades\Http;

function demoAccounts(): void
{
    User::factory()->create(['name' => 'Hanna Hydrant', 'email' => 'hanna.hydrant@example.com', 'is_admin' => true]);
    User::factory()->create(['name' => 'Bernd Blaulicht', 'email' => 'bernd.blaulicht@example.com']);
    $child = User::factory()->create(['name' => 'Paul Pumpe', 'email' => null]);
    Guardian::create(['user_id' => $child->id, 'name' => 'Petra Pumpe', 'email' => 'petra.pumpe@example.com']);
}

it('has no demo login outside the demo mode', function () {
    demoAccounts();

    $this->post('/demo/anmelden/admin')->assertNotFound();
    $this->assertGuest();
    $this->get('/anmelden')->assertOk()->assertDontSee('Als Wehrführung (Admin) ansehen')->assertDontSee('Demo von openwehr');
});

it('shows the demo accounts instead of the mail form', function () {
    config(['demo.enabled' => true]);

    $this->get('/anmelden')->assertOk()
        ->assertSee('Demo von openwehr')
        ->assertSee('Als Wehrführung (Admin) ansehen')
        ->assertSee('Als Elternteil ansehen')
        ->assertDontSee('wire:model="email"', false);
});

it('signs a visitor in as a demo Kamerad by button', function () {
    config(['demo.enabled' => true]);
    demoAccounts();

    $this->post('/demo/anmelden/kamerad')->assertRedirect(route('home'));

    $this->assertAuthenticatedAs(User::where('email', 'bernd.blaulicht@example.com')->first());
    $this->get('/')->assertOk()->assertSee('Demo von openwehr');
});

it('signs a visitor in as the demo parent with the guardian guard', function () {
    config(['demo.enabled' => true]);
    demoAccounts();

    $this->post('/demo/anmelden/eltern')->assertRedirect(route('parents.index'));

    $this->assertAuthenticated('guardian');
    $this->assertGuest('web');
});

it('refuses unknown accounts and accounts a visitor deactivated', function () {
    config(['demo.enabled' => true]);
    demoAccounts();
    User::where('email', 'bernd.blaulicht@example.com')->update(['status' => 'inactive', 'is_active' => false]);

    $this->post('/demo/anmelden/hacker')->assertNotFound();
    $this->post('/demo/anmelden/kamerad')->assertRedirect(route('auth.magic-link.form'))->assertSessionHasErrors('demo');
    $this->assertGuest();
});

it('keeps everything on the server while the demo runs', function () {
    config(['demo.enabled' => true, 'demo.upload_kb' => 500]);
    Demo::apply();

    expect(config('mail.default'))->toBe('array')
        ->and(config('livewire.temporary_file_upload.rules'))->toContain('max:500');
    expect(Http::get('https://example.com/irgendwas')->status())->toBe(503);

    $user = User::factory()->create();
    PushSubscription::create(['user_id' => $user->id, 'endpoint' => 'https://push.example.com/1', 'endpoint_hash' => hash('sha256', 'https://push.example.com/1'), 'public_key' => 'x', 'auth_token' => 'y']);
    expect(app(PushService::class)->toUser($user, 'Titel', 'Text'))->toBe(0);
});

it('resets nothing outside the demo mode', function () {
    $this->artisan('demo:reset')->assertFailed();
});

it('wipes no database the demo seeder did not fill', function () {
    config(['demo.enabled' => true]);
    User::factory()->create(['email' => 'echt@ff-musterstadt.de']);

    $this->artisan('demo:reset')->assertFailed();
    expect(User::where('email', 'echt@ff-musterstadt.de')->exists())->toBeTrue();
});

it('resets a demo database and seeds an empty one with --if-empty only', function () {
    config(['demo.enabled' => true]);
    $calls = 0;
    // The real refresh would drop the tables of the test run
    $this->app->instance(DemoReset::class, new class($calls) extends DemoReset
    {
        public function __construct(private int &$calls)
        {
            parent::__construct();
        }

        protected function refresh(): void
        {
            $this->calls++;
        }
    });

    $this->artisan('demo:reset --if-empty')->assertSuccessful();
    expect($calls)->toBe(1);

    User::factory()->create();
    $this->artisan('demo:reset --if-empty')->assertSuccessful();
    expect($calls)->toBe(1);

    Setting::set(Demo::MARKER, now()->toIso8601String());
    $this->artisan('demo:reset')->assertSuccessful();
    expect($calls)->toBe(2);
});

it('links the operator imprint in the demo banner when one is set', function () {
    config(['demo.enabled' => true]);
    $this->get('/anmelden')->assertDontSee('Impressum &amp; Datenschutz', false);

    config(['demo.legal_url' => 'https://www.ff-musterstadt.de/impressum']);
    $this->get('/anmelden')->assertSee('href="https://www.ff-musterstadt.de/impressum"', false);
});
