<?php

use App\Filament\Resources\GuardianResource\Pages\ListGuardians;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\ActivityLog;
use App\Models\Group;
use App\Models\Guardian;
use App\Models\User;
use App\Services\Impersonation;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->admin = User::factory()->admin()->create(['name' => 'Anna Admin']);
    $this->hanna = User::factory()->create(['name' => 'Hanna Hydrant', 'last_login_at' => null]);
});

test('an admin sees the app as a Kamerad and goes back', function () {
    $this->actingAs($this->admin);

    Livewire::test(ListUsers::class)
        ->assertTableActionVisible('impersonate', $this->hanna)
        ->assertTableActionHidden('impersonate', $this->admin)
        ->callTableAction('impersonate', $this->hanna)
        ->assertRedirect(route('home'));

    expect(auth()->id())->toBe($this->hanna->id)
        ->and(session(Impersonation::SESSION_KEY))->toBe($this->admin->id)
        ->and($this->hanna->refresh()->last_login_at)->toBeNull();   // not a login of hers

    $this->get('/')->assertOk()->assertSee('Du siehst die App als')->assertSee('Hanna Hydrant')->assertSee('Zurück zum Admin');
    $this->get('/admin')->assertForbidden();                         // exactly her rights

    $this->post(route('impersonation.stop'))->assertRedirect('/admin/kameraden');
    expect(auth()->id())->toBe($this->admin->id)->and(session()->has(Impersonation::SESSION_KEY))->toBeFalse();
    $this->get('/')->assertDontSee('Du siehst die App als');
});

test('admins and inactive Kameraden cannot be taken over, and only admins can do it', function () {
    $other = User::factory()->admin()->create();
    $inactive = User::factory()->create(['status' => 'inactive']);
    $impersonation = app(Impersonation::class);

    $this->actingAs($this->admin);
    expect(fn () => $impersonation->start($this->admin, $other))->toThrow(ValidationException::class)
        ->and(fn () => $impersonation->start($this->admin, $inactive))->toThrow(ValidationException::class)
        ->and(fn () => $impersonation->start($this->hanna, User::factory()->create()))->toThrow(ValidationException::class);

    Livewire::test(ListUsers::class)->assertTableActionHidden('impersonate', $inactive)->assertTableActionHidden('impersonate', $other);
});

test('"Zurück zum Admin" without an impersonation just logs out', function () {
    $this->actingAs($this->hanna)->post(route('impersonation.stop'))->assertRedirect('/anmelden');
    $this->assertGuest();
});

// ─── Als Elternteil ansehen ───────────────────────────────────────────────

test('an admin sees the Eltern-Bereich as a parent and goes back', function () {
    $child = User::factory()->create(['name' => 'Paul Pumpe']);
    $other = User::factory()->create(['name' => 'Lena Leiter']);
    $petra = Guardian::create(['user_id' => $child->id, 'name' => 'Petra Pumpe', 'email' => 'petra@example.com']);
    $this->actingAs($this->admin);

    Livewire::test(EditUser::class, ['record' => $child->getRouteKey()])
        ->assertActionVisible('impersonate_parent')
        ->callAction('impersonate_parent', ['guardian' => $petra->id])
        ->assertRedirect(route('parents.index'));

    expect(Auth::guard('guardian')->id())->toBe($petra->id)
        ->and(Auth::guard('web')->check())->toBeFalse()
        ->and(session(Impersonation::SESSION_KEY))->toBe($this->admin->id)
        ->and($petra->refresh()->last_login_at)->toBeNull()   // not a login of hers
        ->and(ActivityLog::where('event', 'impersonate_parent')->where('subject_id', $petra->id)->where('user_id', $this->admin->id)->exists())->toBeTrue();

    $this->get(route('parents.index'))->assertOk()
        ->assertSee('Du siehst die App als')->assertSee('Petra Pumpe')->assertSee('(Elternteil)')->assertSee('Zurück zum Admin')
        ->assertSee('Paul Pumpe')->assertDontSee('Lena Leiter');
    $this->get('/')->assertRedirect('/eltern');           // no Kamerad pages
    $this->get('/admin')->assertRedirect();               // nor the panel

    $this->post(route('impersonation.stop'))->assertRedirect('/admin/kameraden');
    expect(Auth::guard('web')->id())->toBe($this->admin->id)
        ->and(Auth::guard('guardian')->check())->toBeFalse()
        ->and(session()->has(Impersonation::SESSION_KEY))->toBeFalse()
        ->and(session()->has(Impersonation::PARENT_KEY))->toBeFalse();
    $this->get('/')->assertOk()->assertDontSee('Du siehst die App als');
});

test('the guardian list offers it for parents of active Kameraden only', function () {
    $child = User::factory()->create();
    $child->groups()->attach(Group::create(['name' => 'Jugendfeuerwehr', 'is_youth' => true]));
    $petra = Guardian::create(['user_id' => $child->id, 'name' => 'Petra Pumpe', 'email' => 'petra@example.com']);
    $gone = Guardian::create(['user_id' => User::factory()->create(['status' => 'inactive'])->id, 'name' => 'Gerd Gone', 'email' => 'gerd@example.com']);
    $this->actingAs($this->admin);

    expect(fn () => app(Impersonation::class)->startParent($this->admin, $gone))->toThrow(ValidationException::class);

    Livewire::test(ListGuardians::class)
        ->assertTableActionVisible('impersonate_parent', $petra)
        ->callTableAction('impersonate_parent', $petra)
        ->assertRedirect(route('parents.index'));

    expect(Auth::guard('guardian')->id())->toBe($petra->id);
});

test('only admins can view as a parent, and not twice', function () {
    $petra = Guardian::create(['user_id' => User::factory()->create()->id, 'name' => 'Petra Pumpe', 'email' => 'petra@example.com']);
    $impersonation = app(Impersonation::class);

    expect(fn () => $impersonation->startParent($this->hanna, $petra))->toThrow(ValidationException::class);

    $this->actingAs($this->admin);
    Livewire::test(EditUser::class, ['record' => $this->hanna->getRouteKey()])->assertActionHidden('impersonate_parent');

    $impersonation->startParent($this->admin, $petra);
    expect(fn () => $impersonation->startParent($this->admin, $petra))->toThrow(ValidationException::class);
});
