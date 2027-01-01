<?php

use App\Livewire\Profile\PushSettings;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\PushService;
use App\Support\FlashMessages;
use Livewire\Component;
use Livewire\Livewire;

class FlashMessagesProbe extends Component
{
    public ?string $flash = null;

    public string $text = '';

    public function save(): void
    {
        $this->flash = 'Gespeichert.';
    }

    public function quiet(): void {}

    public function render(): string
    {
        return '<div><x-flash :text="$flash" class="mb-3" /></div>';
    }
}

test('a message shows on the page and is announced to the browser; the next action starts without it', function () {
    Livewire::test(FlashMessagesProbe::class)
        ->assertDontSeeHtml('data-flash')
        ->call('save')
        ->assertSeeHtml('data-flash')->assertSeeHtml('mb-3')->assertSee('Gespeichert.')
        ->assertDispatched(FlashMessages::EVENT, text: 'Gespeichert.', failed: false)
        // Typing and refreshing are no actions: the message stays and isn't announced again
        ->set('text', 'x')->assertSee('Gespeichert.')->assertNotDispatched(FlashMessages::EVENT)
        ->call('$refresh')->assertSee('Gespeichert.')->assertNotDispatched(FlashMessages::EVENT)
        ->call('quiet')->assertDontSee('Gespeichert.')->assertNotDispatched(FlashMessages::EVENT);
});

test('a push test that reached no device is shown as a failure, the next one as a success', function () {
    $hanna = User::factory()->create();
    PushSubscription::create(['user_id' => $hanna->id, 'endpoint' => 'https://push.example.com/abc', 'endpoint_hash' => hash('sha256', 'https://push.example.com/abc'), 'public_key' => 'x', 'auth_token' => 'y']);
    $this->mock(PushService::class, function ($mock) {
        $mock->shouldReceive('publicKey')->andReturn('key');
        $mock->shouldReceive('toUser')->twice()->andReturn(0, 1);
    });

    Livewire::actingAs($hanna)->test(PushSettings::class)
        ->call('test')->assertSet('flashFailed', true)->assertSeeHtml('bg-red-50')
        ->assertDispatched(FlashMessages::EVENT, text: 'Kein Gerät hat die Nachricht angenommen.', failed: true)
        ->call('test')->assertSet('flashFailed', false)->assertDontSeeHtml('bg-red-50')->assertSee('Test an 1 Gerät geschickt.');
});
