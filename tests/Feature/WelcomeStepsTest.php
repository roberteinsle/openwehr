<?php

use App\Models\PushSubscription;
use App\Models\User;
use App\Support\WelcomeSteps;

beforeEach(function () {
    $this->hanna = User::factory()->create(['name' => 'Hanna Hydrant']);
});

test('the Willkommen page counts what is done and marks the next open step', function () {
    $this->actingAs($this->hanna)->get(route('welcome'))
        ->assertOk()
        ->assertSee('0 von '.WelcomeSteps::for($this->hanna)->total().' erledigt')
        ->assertSee('aria-current="step"', false)
        ->assertSee('Später weitermachen')
        ->assertDontSee('data-welcome-complete', false);

    $this->hanna->forceFill(['app_installed_at' => now()])->save();
    $steps = WelcomeSteps::for($this->hanna->fresh());

    expect($steps->done())->toBe(1)->and($steps->next())->toBe(0);
    $this->actingAs($this->hanna->fresh())->get(route('welcome'))->assertSee('1 von '.$steps->total().' erledigt');
});

test('the last open step is announced, then the page says that everything is set up', function () {
    config(['demo.enabled' => true]); // no passkey step, that one needs a real device
    finishStepsExceptPush($this->hanna);

    $this->actingAs($this->hanna->fresh())->get(route('welcome'))->assertSee('Letzten Schritt erledigen');

    PushSubscription::create(['user_id' => $this->hanna->id, 'endpoint' => 'https://push.example.com/1', 'endpoint_hash' => hash('sha256', 'https://push.example.com/1'), 'public_key' => 'key', 'auth_token' => 'auth']);

    $this->actingAs($this->hanna->fresh())->get(route('welcome'))
        ->assertSee('data-welcome-complete', false)
        ->assertSee('Alles eingerichtet, Hanna Hydrant!')
        ->assertDontSee('Später weitermachen');
    $this->get(route('profile'))->assertOk()->assertDontSee('data-welcome-hint', false);
    $this->get(route('home'))->assertOk()->assertDontSee('data-welcome-hint', false);
});

test('the Profil always leads back while steps are open, the start page only after a visit', function () {
    $this->actingAs($this->hanna)->get(route('profile'))->assertOk()->assertSee('data-welcome-hint', false)->assertSee(route('welcome'), false);
    $this->get(route('home'))->assertOk()->assertDontSee('data-welcome-hint', false);

    $this->get(route('welcome'))->assertOk();
    $this->get(route('home'))->assertOk()->assertSee('data-welcome-hint', false);
});

function finishStepsExceptPush(User $user): void
{
    $user->forceFill(['app_installed_at' => now(), 'avatar_updated_at' => now()])->save();
}
