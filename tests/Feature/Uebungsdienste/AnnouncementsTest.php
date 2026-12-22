<?php

use App\Models\Group;
use App\Models\Guardian;
use App\Models\Module;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Kalender\src\Models\Event;
use Modules\Kalender\src\Notifications\EventCreatedNotification;
use Modules\Uebungsdienste\src\Livewire\Planner;
use Modules\Uebungsdienste\src\Livewire\ServiceForm;
use Modules\Uebungsdienste\src\Models\Service;
use Modules\Uebungsdienste\src\Notifications\ServicesAnnouncedNotification;
use Modules\Uebungsdienste\src\Services\Announcements;
use Modules\Uebungsdienste\src\Services\ServicePlan;

beforeEach(function () {
    Module::whereIn('key', ['uebungsdienste', 'kalender'])->update(['is_active' => true]);
    Cache::forget('modules_active_keys');
    $this->travelTo(Carbon::parse('2027-03-10 22:30', 'Europe/Berlin'));
    Notification::fake();

    $this->aktive = Group::create(['name' => 'Einsatzabteilung', 'sort_order' => 1]);
    $this->jf = Group::create(['name' => 'Jugendfeuerwehr', 'sort_order' => 2]);
    $this->admin = User::factory()->admin()->create(['name' => 'Anna Admin']);
    $this->jugendwart = User::factory()->create(['name' => 'Jana Jugendwart']);
    $this->jugendwart->moduleAccess()->create(['module' => 'uebungsdienste', 'role' => ServicePlan::ROLE]);
    $this->jugendwart->groups()->attach($this->jf);
    $this->kid = User::factory()->create(['name' => 'Hanna Hydrant']);
    $this->kid->groups()->attach($this->jf);
    $this->mum = Guardian::create(['user_id' => $this->kid->id, 'name' => 'Petra Pumpe', 'email' => 'petra@example.com']);
    $this->bernd = User::factory()->create(['name' => 'Bernd Blaulicht']);
    $this->bernd->groups()->attach($this->aktive);
    foreach ([$this->kid, $this->bernd] as $u) {
        $u->moduleAccess()->create(['module' => 'kalender']);
    }
    $this->plan = app(ServicePlan::class);
    $this->announcements = app(Announcements::class);
});

/** Two Dienste of the Jugendfeuerwehr by the Jugendwart and one of the Einsatzabteilung by the admin, all without a notification */
function pendingServices(object $test): array
{
    $first = $test->plan->add($test->jugendwart, '2027-03-16', '18:00', 'Gerätehaus Musterstadt', ['owner_group_id' => $test->jf->id, 'notify' => false]);
    $second = $test->plan->add($test->jugendwart, '2027-03-30', '18:00', 'Gerätehaus Musterstadt', ['owner_group_id' => $test->jf->id, 'notify' => false]);
    $aktive = $test->plan->add($test->admin, '2027-03-17', '19:00', 'Gerätehaus Musterstadt', ['owner_group_id' => $test->aktive->id, 'notify' => false]);

    return [$first, $second, $aktive];
}

test('Dienste created without a notification stay pending, are in the Kalender and nobody is told', function () {
    [$first, $second, $aktive] = pendingServices($this);

    Notification::assertNothingSent();
    expect($first->fresh()->isPending())->toBeTrue()
        ->and(Event::whereKey([$first->event_id, $second->event_id, $aktive->event_id])->count())->toBe(3)
        // The Jugendwart sees only the Dienste of his Abteilung as pending, the admin all of them
        ->and($this->announcements->pendingFor($this->jugendwart)->pluck('id')->all())->toBe([$first->id, $second->id])
        ->and($this->announcements->pendingFor($this->admin))->toHaveCount(3)
        ->and($this->announcements->pendingFor($this->kid))->toBeEmpty();

    Livewire::actingAs($this->jugendwart)->test(Planner::class)
        ->assertSee('2 Dienste sind noch nicht angekündigt')->assertSee('Neue Dienste ankündigen');
});

test('"Neue Dienste ankündigen" sends one message per Kamerad with all new Dienste of the target group, and only once', function () {
    [$first, $second, $aktive] = pendingServices($this);

    Livewire::actingAs($this->jugendwart)->test(Planner::class)
        ->call('announce')->assertHasNoErrors()->assertSee('2 Dienste angekündigt');

    Notification::assertSentToTimes($this->kid, ServicesAnnouncedNotification::class, 1);
    Notification::assertSentTo($this->kid, ServicesAnnouncedNotification::class, function ($n, $channels, $user) {
        $mail = $n->toMail($user);
        $lines = implode(' ', $mail->introLines);

        return $channels === ['mail', 'database'] && $mail->subject === '2 neue Übungsdienste'
            && str_contains($lines, 'Di, 16.03.2027, 18:00 Uhr') && str_contains($lines, 'Di, 30.03.2027, 18:00 Uhr')
            && $n->toDatabase($user)['body'] === 'Di, 16.03.2027, 18:00 Uhr, Gerätehaus Musterstadt und 1 weiterer';
    });
    // The parents get a copy by mail; other Abteilungen and the planner nothing
    Notification::assertSentTo($this->mum, ServicesAnnouncedNotification::class, fn ($n, $c, $g) => str_contains($n->toMail($g)->subject, 'Hanna Hydrant'));
    Notification::assertNotSentTo([$this->bernd, $this->jugendwart], ServicesAnnouncedNotification::class);

    expect($first->fresh()->isPending())->toBeFalse()->and($aktive->fresh()->isPending())->toBeTrue();
    // Nothing left: a second click sends nothing
    expect(fn () => $this->announcements->announceNow($this->jugendwart, true))->toThrow(ValidationException::class);
    Notification::assertSentToTimes($this->kid, ServicesAnnouncedNotification::class, 1);
});

test('announced by bell and push only: no mail and no copy to the parents', function () {
    pendingServices($this);

    Livewire::actingAs($this->admin)->test(Planner::class)->set('announceMail', '0')->call('announce')->assertSee('3 Dienste angekündigt');

    Notification::assertSentTo($this->kid, ServicesAnnouncedNotification::class, fn ($n, $channels) => $channels === ['database']);
    Notification::assertSentTo($this->bernd, ServicesAnnouncedNotification::class, fn ($n, $channels, $u) => $n->services->count() === 1
        && $n->toMail($u)->subject === 'Neuer Übungsdienst am Mi, 17.03.2027');
    Notification::assertNotSentTo($this->mum, ServicesAnnouncedNotification::class);
});

test('a planned announcement goes out at its time through the scheduler, once', function () {
    [$first] = pendingServices($this);

    Livewire::actingAs($this->jugendwart)->test(Planner::class)
        ->set('announceWhen', 'later')->set('announceAt', '2027-03-09T18:00')->call('announce')->assertHasErrors('plan')
        ->set('announceAt', '2027-03-11T18:00')->set('announceMail', '0')->call('announce')->assertHasNoErrors()
        ->assertSee('2 Dienste werden am 11.03.2027 um 18:00 Uhr angekündigt.')
        ->assertSee('Geplant:')->assertSee('11.03.2027, 18:00 Uhr')->assertSee('nur Glocke und Push');

    $this->artisan('uebungsdienste:announce')->assertSuccessful();
    Notification::assertNothingSent();

    $this->travelTo(Carbon::parse('2027-03-11 18:00', 'Europe/Berlin'));
    $this->artisan('uebungsdienste:announce')->assertSuccessful();
    $this->artisan('uebungsdienste:announce')->assertSuccessful();
    Notification::assertSentToTimes($this->kid, ServicesAnnouncedNotification::class, 1);
    Notification::assertSentTo($this->kid, ServicesAnnouncedNotification::class, fn ($n, $channels) => $channels === ['database'] && $n->services->count() === 2);
    Notification::assertNotSentTo($this->bernd, ServicesAnnouncedNotification::class);
    expect($first->fresh())->announced_at->not->toBeNull()->announce_at->toBeNull();
});

test('a planned announcement can be taken back; the Dienste stay pending', function () {
    [$first] = pendingServices($this);
    $this->announcements->schedule($this->jugendwart, Carbon::parse('2027-03-11 18:00', 'Europe/Berlin'), true);
    expect($this->announcements->planned($this->announcements->pendingFor($this->jugendwart))[0]['at']->equalTo(Carbon::parse('2027-03-11 18:00', 'Europe/Berlin')))->toBeTrue();

    Livewire::actingAs($this->jugendwart)->test(Planner::class)->call('cancelAnnouncement')->assertSee('Geplante Ankündigung aufgehoben');
    $this->travelTo(Carbon::parse('2027-03-12 08:00', 'Europe/Berlin'));
    $this->artisan('uebungsdienste:announce')->assertSuccessful();

    Notification::assertNothingSent();
    expect($first->fresh()->isPending())->toBeTrue()->and($this->announcements->planned($this->announcements->pendingFor($this->jugendwart)))->toBe([]);
});

test('Dienste announced right away on creation are not pending; without the Kalender the module tells the Kameraden itself', function () {
    Livewire::actingAs($this->jugendwart)->test(ServiceForm::class)
        ->set('date', '2027-03-16')->set('time', '18:00')->set('notify', true)->call('save')->assertRedirect();
    Notification::assertSentTo($this->kid, EventCreatedNotification::class);
    Notification::assertNotSentTo($this->kid, ServicesAnnouncedNotification::class);
    expect(Service::sole()->isPending())->toBeFalse();

    Module::where('key', 'kalender')->update(['is_active' => false]);
    Cache::forget('modules_active_keys');
    $this->plan->addSeries($this->jugendwart, '2027-03-23', '2027-04-06', 2, '18:00', 'Wache', ['owner_group_id' => $this->jf->id, 'notify' => true]);
    Notification::assertSentTo($this->kid, ServicesAnnouncedNotification::class, fn ($n, $channels) => $n->services->count() === 2 && $channels === ['mail', 'database']);
    expect($this->announcements->pendingFor($this->jugendwart))->toBeEmpty();
});

test('only planners announce, and past Dienste are never announced', function () {
    pendingServices($this);
    expect(fn () => $this->announcements->announceNow($this->kid, true))->toThrow(ValidationException::class);

    // The Dienste are over before the planned time: marked, not sent
    $this->announcements->schedule($this->admin, Carbon::parse('2027-03-11 18:00', 'Europe/Berlin'), true);
    $this->travelTo(Carbon::parse('2027-04-01 08:00', 'Europe/Berlin'));
    $this->artisan('uebungsdienste:announce')->assertSuccessful();
    Notification::assertNothingSent();
    expect(Service::whereNull('announced_at')->count())->toBe(0);
});
