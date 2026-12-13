<?php

use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Livewire\Auth\LoginForm;
use App\Livewire\Profile\Passkeys;
use App\Models\ActivityLog;
use App\Models\User;
use App\Notifications\PasskeyAddedNotification;
use App\Services\Impersonation;
use App\Services\PasskeyService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Support\WebAuthn;
use Livewire\Livewire;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Support\FakeAuthenticator;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialRequestOptions;

function passkeyDevice(): FakeAuthenticator
{
    return new FakeAuthenticator(config('passkeys.allowed_origins')[0], config('passkeys.relying_party_id'));
}

/** The options as the browser gets them, read back from the session */
function passkeySessionOptions(string $key, string $class): array
{
    return WebAuthn::toBrowserArray(WebAuthn::fromJson(session($key), $class));
}

/** Adds a passkey through the Personalakte, as the Kamerad would in the browser */
function addPasskey(User $user, FakeAuthenticator $device, string $name = 'Handy')
{
    $component = Livewire::actingAs($user)->test(Passkeys::class)->set('name', $name)->call('options');
    $credential = $device->register(passkeySessionOptions(PasskeyService::REGISTER_OPTIONS, PublicKeyCredentialCreationOptions::class));

    return $component->call('store', $credential);
}

/** Signs in on /anmelden with "Mit Passkey anmelden" */
function passkeyLogin(FakeAuthenticator $device, ?callable $tamper = null)
{
    $component = Livewire::test(LoginForm::class)->call('passkeyOptions');
    $credential = $device->login(passkeySessionOptions(PasskeyService::LOGIN_OPTIONS, PublicKeyCredentialRequestOptions::class));
    if ($tamper) {
        $credential = $tamper($credential);
    }

    return $component->call('passkeyLogin', $credential);
}

function signOut(): void
{
    Auth::guard('web')->logout();
    session()->flush();
}

beforeEach(function () {
    Notification::fake();
    $this->hanna = User::factory()->create(['name' => 'Hanna Hydrant', 'email' => 'hanna@example.com', 'last_login_at' => now()->subDay()]);
});

test('a Kamerad adds a passkey in the Personalakte and gets a mail about it', function () {
    addPasskey($this->hanna, passkeyDevice(), 'Mein Handy')->assertHasNoErrors();

    $passkey = $this->hanna->passkeys()->sole();
    expect($passkey->name)->toBe('Mein Handy')
        ->and($passkey->credential)->not->toHaveKey('privateKey');
    Notification::assertSentTo($this->hanna, PasskeyAddedNotification::class);
    expect(ActivityLog::where('event', 'passkey_added')->where('subject_id', $this->hanna->id)->exists())->toBeTrue();

    Livewire::actingAs($this->hanna)->test(Passkeys::class)->assertSee('Mein Handy');
});

test('signing in with the passkey logs the Kamerad in like the magic link', function () {
    $device = passkeyDevice();
    addPasskey($this->hanna, $device);
    signOut();

    passkeyLogin($device)->assertHasNoErrors()->assertRedirect(route('home'));

    expect(Auth::guard('web')->id())->toBe($this->hanna->id)
        ->and($this->hanna->fresh()->last_login_at->isToday())->toBeTrue()
        ->and($this->hanna->passkeys()->sole()->last_used_at)->not->toBeNull()
        ->and(ActivityLog::where('event', 'login')->where('subject_label', 'Hanna Hydrant (Passkey)')->exists())->toBeTrue();
});

test('the admin area accepts the passkey login, because it uses the app login', function () {
    $admin = User::factory()->create(['is_admin' => true, 'last_login_at' => now()->subDay()]);
    $device = passkeyDevice();
    addPasskey($admin, $device);
    signOut();

    passkeyLogin($device)->assertHasNoErrors();

    $this->get('/admin')->assertOk();
});

test('a replayed answer does not sign in again', function () {
    $device = passkeyDevice();
    addPasskey($this->hanna, $device);
    signOut();

    $component = Livewire::test(LoginForm::class)->call('passkeyOptions');
    $credential = $device->login(passkeySessionOptions(PasskeyService::LOGIN_OPTIONS, PublicKeyCredentialRequestOptions::class));
    $component->call('passkeyLogin', $credential)->assertHasNoErrors();
    signOut();

    // Same answer again: the challenge was used up
    Livewire::test(LoginForm::class)->call('passkeyLogin', $credential)->assertHasErrors('passkey');
    // Same answer against a fresh challenge: the signed challenge doesn't match
    Livewire::test(LoginForm::class)->call('passkeyOptions')->call('passkeyLogin', $credential)->assertHasErrors('passkey');

    expect(Auth::guard('web')->check())->toBeFalse();
});

test('an answer for a forged challenge, a manipulated signature or an unknown passkey is refused', function () {
    $device = passkeyDevice();
    addPasskey($this->hanna, $device);
    signOut();

    $forged = Livewire::test(LoginForm::class)->call('passkeyOptions');
    $credential = $device->login([], Base64UrlSafe::encodeUnpadded(random_bytes(32)));
    $forged->call('passkeyLogin', $credential)->assertHasErrors('passkey');

    passkeyLogin($device, function (array $credential) {
        $credential['response']['signature'] = Base64UrlSafe::encodeUnpadded(random_bytes(70));

        return $credential;
    })->assertHasErrors('passkey');

    passkeyLogin(passkeyDevice())->assertHasErrors('passkey');

    expect(Auth::guard('web')->check())->toBeFalse()
        ->and(ActivityLog::where('event', 'login_failed')->count())->toBe(3);
});

test('a passkey of another Kamerad cannot be used with a foreign user handle', function () {
    $device = passkeyDevice();
    addPasskey($this->hanna, $device);
    signOut();
    $device->userHandle = 'someone-else';

    passkeyLogin($device)->assertHasErrors('passkey');
    expect(Auth::guard('web')->check())->toBeFalse();
});

test('inactive Kameraden do not get in with their passkey', function () {
    $device = passkeyDevice();
    addPasskey($this->hanna, $device);
    signOut();
    $this->hanna->update(['status' => 'left']);

    passkeyLogin($device)->assertHasErrors('passkey');
    expect(Auth::guard('web')->check())->toBeFalse();
});

test('broken or hostile answers are refused without a server error', function (mixed $credential) {
    Livewire::test(LoginForm::class)->call('passkeyOptions')->call('passkeyLogin', $credential)->assertHasErrors('passkey');

    expect(Auth::guard('web')->check())->toBeFalse();
})->with([
    'nothing' => [null],
    'text' => ["' OR '1'='1"],
    'sql in the id' => [['id' => "' OR 1=1 --", 'rawId' => "'; DROP TABLE users; --", 'type' => 'public-key', 'response' => ['clientDataJSON' => '1\' UNION SELECT NULL--']]],
    'url encoded' => [['id' => '%27%20OR%20%271%27%3D%271', 'rawId' => '%27', 'type' => 'public-key', 'response' => []]],
    'wrong type' => [['id' => 'abc', 'rawId' => 'abc', 'type' => 'password', 'response' => []]],
]);

test('passkey sign-in attempts are rate limited per IP', function () {
    config(['passkeys.login_per_minute' => 3]);
    foreach (range(1, 3) as $i) {
        Livewire::test(LoginForm::class)->call('passkeyOptions')->call('passkeyLogin', ['id' => 'x'])->assertHasErrors('passkey');
    }

    $refused = Livewire::test(LoginForm::class)->call('passkeyLogin', ['id' => 'x'])->assertHasErrors('passkey');
    expect($refused->errors()->first('passkey'))->toContain('Zu viele Versuche');
    expect(ActivityLog::where('event', 'login_throttled')->exists())->toBeTrue();
});

test('a Kamerad removes only own passkeys', function () {
    addPasskey($this->hanna, passkeyDevice());
    $bernd = User::factory()->create(['name' => 'Bernd Blaulicht', 'last_login_at' => now()]);
    $theirs = $this->hanna->passkeys()->sole();

    Livewire::actingAs($bernd)->test(Passkeys::class)->call('remove', $theirs->id)->assertNotFound();

    expect($theirs->fresh())->not->toBeNull();
});

test('removing a passkey in the Personalakte', function () {
    addPasskey($this->hanna, passkeyDevice());
    $passkey = $this->hanna->passkeys()->sole();

    Livewire::actingAs($this->hanna)->test(Passkeys::class)->call('remove', $passkey->id)->assertHasNoErrors();

    expect(Passkey::count())->toBe(0)
        ->and(ActivityLog::where('event', 'passkey_removed')->exists())->toBeTrue();
});

test('an admin viewing the app as the Kamerad cannot add or remove passkeys', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    session([Impersonation::SESSION_KEY => $admin->id]);

    Livewire::actingAs($this->hanna)->test(Passkeys::class)->call('options')->assertForbidden();
    expect(session(PasskeyService::REGISTER_OPTIONS))->toBeNull();
});

test('adding needs a fresh challenge and a matching answer', function () {
    Livewire::actingAs($this->hanna)->test(Passkeys::class)
        ->call('store', passkeyDevice()->register(['user' => ['id' => 'aGFubmE'], 'challenge' => 'abc']))
        ->assertHasErrors('passkey');

    expect($this->hanna->passkeys()->count())->toBe(0);
});

test('the admin removes all passkeys of a Kamerad', function () {
    addPasskey($this->hanna, passkeyDevice(), 'Handy');
    addPasskey($this->hanna, passkeyDevice(), 'Laptop');
    $admin = User::factory()->create(['is_admin' => true]);

    Livewire::actingAs($admin)->test(EditUser::class, ['record' => $this->hanna->getRouteKey()])
        ->callAction('remove_passkeys');

    expect($this->hanna->passkeys()->count())->toBe(0)
        ->and(ActivityLog::where('event', 'passkey_removed')->where('user_id', $admin->id)->exists())->toBeTrue();
});

test('the login page offers the passkey next to the magic link', function () {
    $this->get(route('auth.magic-link.form'))->assertOk()->assertSee('Mit Passkey anmelden')->assertSee('webauthn', false);
});

test('the Willkommen page offers a passkey until one exists', function () {
    $this->actingAs($this->hanna)->get(route('welcome'))->assertOk()->assertSee('Passkey einrichten')->assertSee('#passkeys', false);

    addPasskey($this->hanna, passkeyDevice());

    $this->actingAs($this->hanna)->get(route('welcome'))->assertDontSee('#passkeys', false);
});
