<?php

use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Livewire\Profile\Devices;
use App\Livewire\Profile\PushSettings;
use App\Models\ActivityLog;
use App\Models\LoginToken;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\EmailChangeConfirmNotification;
use App\Services\DeviceSessions;
use App\Services\EmailChangeService;
use App\Services\Impersonation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

const DEVICE_TEST_IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';
const DEVICE_TEST_WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

function deviceSession(User $user, string $id, string $agent = DEVICE_TEST_IPHONE, int $minutesAgo = 5): void
{
    DB::table('sessions')->insert([
        'id' => $id, 'user_id' => $user->id, 'ip_address' => '203.0.113.7', 'user_agent' => $agent,
        'payload' => base64_encode(serialize([])), 'last_activity' => now()->subMinutes($minutesAgo)->timestamp,
    ]);
}

function devicePush(User $user, ?string $sessionId, string $endpoint): PushSubscription
{
    return PushSubscription::create([
        'user_id' => $user->id, 'endpoint' => $endpoint, 'endpoint_hash' => hash('sha256', $endpoint),
        'public_key' => 'BPublicKeyOfTheBrowser', 'auth_token' => 'authsecret', 'session_id' => $sessionId,
    ]);
}

beforeEach(function () {
    $this->hanna = User::factory()->create(['name' => 'Hanna Hydrant', 'remember_token' => 'old-token']);
    $this->bernd = User::factory()->create(['name' => 'Bernd Blaulicht']);
});

test('the Profil lists only the own devices and marks this one, without session ids', function () {
    deviceSession($this->hanna, str_repeat('a', 40), DEVICE_TEST_IPHONE);
    deviceSession($this->hanna, str_repeat('b', 40), DEVICE_TEST_WINDOWS, 60);
    deviceSession($this->bernd, str_repeat('c', 40), 'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0');

    $devices = app(DeviceSessions::class)->for($this->hanna, str_repeat('b', 40));
    expect($devices)->toHaveCount(2)
        ->and($devices->pluck('device')->all())->toBe(['Safari auf iPhone/iPad', 'Chrome auf Windows'])
        ->and($devices->pluck('current')->all())->toBe([false, true]);

    Livewire::actingAs($this->hanna)->test(Devices::class)
        ->assertSee('Safari auf iPhone/iPad')
        ->assertSee('Chrome auf Windows')
        ->assertDontSee('Firefox auf Linux')
        ->assertDontSee(str_repeat('a', 40))
        ->assertSee('Auf allen anderen Geräten abmelden');

    $this->actingAs($this->hanna)->get(route('profile'))->assertOk()->assertSee('Angemeldete Geräte');
});

test('signing out on the other devices keeps this one and removes their push', function () {
    $current = str_repeat('c', 40);
    deviceSession($this->hanna, $current);
    deviceSession($this->hanna, str_repeat('l', 40));
    deviceSession($this->bernd, str_repeat('x', 40));
    $keep = devicePush($this->hanna, $current, 'https://push.example.com/this');
    devicePush($this->hanna, str_repeat('l', 40), 'https://push.example.com/lost');
    devicePush($this->hanna, null, 'https://push.example.com/old');
    $bernds = devicePush($this->bernd, str_repeat('x', 40), 'https://push.example.com/bernd');

    $ended = app(DeviceSessions::class)->endOthers($this->hanna, $current);

    expect($ended)->toBe(1)
        ->and(DB::table('sessions')->where('user_id', $this->hanna->id)->pluck('id')->all())->toBe([$current])
        ->and(DB::table('sessions')->where('user_id', $this->bernd->id)->count())->toBe(1)
        ->and(PushSubscription::where('user_id', $this->hanna->id)->pluck('id')->all())->toBe([$keep->id])
        ->and($bernds->fresh())->not->toBeNull()
        ->and($this->hanna->fresh()->remember_token)->not->toBe('old-token')
        ->and(ActivityLog::where('event', 'logout_others')->where('subject_id', $this->hanna->id)->where('user_id', $this->hanna->id)->exists())->toBeTrue();
});

test('the Profil button signs out the other devices', function () {
    deviceSession($this->hanna, str_repeat('l', 40));
    devicePush($this->hanna, str_repeat('l', 40), 'https://push.example.com/lost');

    Livewire::actingAs($this->hanna)->test(Devices::class)
        ->call('endOthers')
        ->assertRedirect(route('profile'));

    expect(DB::table('sessions')->where('id', str_repeat('l', 40))->exists())->toBeFalse()
        ->and(PushSubscription::where('user_id', $this->hanna->id)->exists())->toBeFalse()
        ->and($this->hanna->fresh()->remember_token)->not->toBe('old-token')
        ->and(ActivityLog::where('event', 'logout_others')->where('subject_id', $this->hanna->id)->exists())->toBeTrue();
});

test('an admin viewing the app as the Kamerad cannot sign the Kamerad out', function () {
    deviceSession($this->hanna, str_repeat('l', 40));
    $admin = User::factory()->admin()->create();
    session()->put(Impersonation::SESSION_KEY, $admin->id);

    Livewire::actingAs($this->hanna)->test(Devices::class)
        ->assertSee('In der Ansicht als Kamerad')
        ->call('endOthers')
        ->assertForbidden();

    expect(DB::table('sessions')->where('id', str_repeat('l', 40))->exists())->toBeTrue()
        ->and($this->hanna->fresh()->remember_token)->toBe('old-token');
});

test('a remembered login from before no longer signs the device in', function () {
    $cookie = Auth::guard('web')->getRecallerName();
    app(DeviceSessions::class)->endOthers($this->hanna, str_repeat('c', 40));
    Auth::forgetGuards();

    $this->withCookie($cookie, $this->hanna->id.'|old-token|')->get(route('profile'))->assertRedirect();
    expect(Auth::guard('web')->check())->toBeFalse();

    // The lookup the remember cookie goes through: only the renewed token finds the Kamerad
    $provider = Auth::createUserProvider('users');
    expect($provider->retrieveByToken($this->hanna->id, 'old-token'))->toBeNull()
        ->and($provider->retrieveByToken($this->hanna->id, (string) $this->hanna->fresh()->remember_token)?->id)->toBe($this->hanna->id);
});

test('admins end all sessions of a Kamerad', function () {
    $admin = User::factory()->admin()->create();
    deviceSession($this->hanna, str_repeat('a', 40));
    deviceSession($this->hanna, str_repeat('b', 40));
    deviceSession($this->bernd, str_repeat('x', 40));
    devicePush($this->hanna, str_repeat('a', 40), 'https://push.example.com/a');
    devicePush($this->hanna, null, 'https://push.example.com/old');

    Livewire::actingAs($admin)->test(EditUser::class, ['record' => $this->hanna->getRouteKey()])
        ->callAction('end_sessions')
        ->assertHasNoActionErrors();

    expect(DB::table('sessions')->where('user_id', $this->hanna->id)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $this->bernd->id)->exists())->toBeTrue()
        ->and(PushSubscription::where('user_id', $this->hanna->id)->exists())->toBeFalse()
        ->and($this->hanna->fresh()->remember_token)->not->toBe('old-token')
        ->and(ActivityLog::where('event', 'logout_all')->where('subject_id', $this->hanna->id)->where('user_id', $admin->id)->exists())->toBeTrue();
});

test('admins do not end their own sessions there, and Kameraden cannot reach it', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)->test(EditUser::class, ['record' => $admin->getRouteKey()])
        ->assertActionHidden('end_sessions');

    $this->actingAs($this->bernd)->get('/admin/kameraden/'.$this->hanna->getRouteKey().'/bearbeiten')->assertForbidden();
});

test('a push device remembers the session it was switched on in', function () {
    Livewire::actingAs($this->hanna)->test(PushSettings::class)
        ->call('subscribe', ['endpoint' => 'https://push.example.com/new', 'keys' => ['p256dh' => 'BPublicKeyOfTheBrowser', 'auth' => 'authsecret']], DEVICE_TEST_IPHONE);

    expect(PushSubscription::where('user_id', $this->hanna->id)->value('session_id'))->not->toBeNull();
});

test('an admin gives a Kamerad another address: sessions, passkeys and open links of the old login end', function () {
    deviceSession($this->hanna, str_repeat('a', 40));
    deviceSession($this->bernd, str_repeat('b', 40));
    devicePush($this->hanna, null, 'https://push.example.com/a');
    LoginToken::create(['user_id' => $this->hanna->id, 'token_hash' => str_repeat('0', 64), 'expires_at' => now()->addHour(), 'created_at' => now()]);
    $this->hanna->passkeys()->create(['name' => 'Handy', 'credential_id' => 'abc', 'credential' => ['x' => 'y']]);

    Livewire::actingAs(User::factory()->create(['is_admin' => true]))->test(EditUser::class, ['record' => $this->hanna->getRouteKey()])
        ->fillForm(['email' => 'hanna@example.org'])->call('save')->assertHasNoFormErrors();

    expect(DB::table('sessions')->pluck('user_id')->all())->toBe([$this->bernd->id])
        ->and(PushSubscription::count())->toBe(0)->and(LoginToken::count())->toBe(0)
        ->and($this->hanna->passkeys()->count())->toBe(0)
        ->and($this->hanna->fresh()->remember_token)->not->toBe('old-token')
        ->and(ActivityLog::where('event', 'logout_all')->sole()->subject_id)->toBe($this->hanna->id);
});

test('other changes, upper case and the own confirmed address keep the devices', function () {
    deviceSession($this->hanna, str_repeat('a', 40));
    $this->hanna->update(['name' => 'Hanna H. Hydrant']);
    $this->hanna->update(['email' => mb_strtoupper($this->hanna->email)]);

    Notification::fake();
    app(EmailChangeService::class)->request($this->hanna, 'hanna@example.org');
    $token = null;
    Notification::assertSentOnDemand(EmailChangeConfirmNotification::class, function ($n) use (&$token) {
        $token = (new ReflectionProperty($n, 'rawToken'))->getValue($n);

        return true;
    });
    $this->post(route('auth.email-change.consume', $token))->assertOk();

    expect($this->hanna->fresh()->email)->toBe('hanna@example.org')
        ->and(DB::table('sessions')->where('user_id', $this->hanna->id)->count())->toBe(1)
        ->and($this->hanna->fresh()->remember_token)->toBe('old-token');
});
