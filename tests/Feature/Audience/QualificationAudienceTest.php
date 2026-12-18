<?php

use App\Models\Group;
use App\Models\Module;
use App\Models\User;
use App\Services\BadgeRegistry;
use App\Support\Audience;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\Anmeldungen\src\Livewire\FormEditor;
use Modules\Anmeldungen\src\Services\RegistrationService;
use Modules\Kalender\src\Livewire\EventForm;
use Modules\Kalender\src\Models\Event;
use Modules\Kalender\src\Services\EventService;
use Modules\Lehrgaenge\src\Models\Course;
use Modules\Lehrgaenge\src\Models\Record;
use Modules\Mitteilungen\src\Livewire\Editor;
use Modules\Mitteilungen\src\Models\Announcement;
use Modules\Mitteilungen\src\Notifications\AnnouncementNotification;
use Modules\Mitteilungen\src\Services\AnnouncementService;
use Modules\Uebungsdienste\src\Livewire\ServiceForm;
use Modules\Uebungsdienste\src\Notifications\ServicesAnnouncedNotification;
use Modules\Uebungsdienste\src\Services\Announcements;
use Modules\Uebungsdienste\src\Services\ServicePlan;

/*
 * Issue #88: "Für wen? – nur mit Qualifikation". The codes come from the BadgeRegistry (here a test provider
 * registered for the Kalender, so it counts while that module is on) and are checked each time.
 */
beforeEach(function () {
    Module::whereIn('key', ['mitteilungen', 'uebungsdienste', 'kalender', 'anmeldungen'])->update(['is_active' => true, 'auto_assign' => true]);
    Cache::flush();
    $this->travelTo(Carbon::parse('2027-03-10 12:00', 'Europe/Berlin'));

    $this->aktive = Group::create(['name' => 'Einsatzabteilung']);
    $this->jf = Group::create(['name' => 'Jugendfeuerwehr', 'is_youth' => true]);
    $this->admin = User::factory()->admin()->create(['name' => 'Anna Admin']);
    $this->hanna = User::factory()->create(['name' => 'Hanna Hydrant']);
    $this->bernd = User::factory()->create(['name' => 'Bernd Blaulicht']);
    $this->carl = User::factory()->create(['name' => 'Carl Christbaum']);
    foreach ([$this->hanna, $this->bernd] as $u) {
        $u->groups()->attach($this->aktive);
    }
    $this->carl->groups()->attach($this->jf);

    // Hanna is AGT, Carl too (but in the Jugendfeuerwehr), Bernd has nothing
    $this->codes = [$this->hanna->id => ['AGT'], $this->carl->id => ['AGT', 'MS']];
    app(BadgeRegistry::class)->register('kalender', fn (array $ids) => array_intersect_key($this->codes, array_flip($ids)));
});

test('the core audience narrows Abteilungen or everyone to the holders, names always count', function () {
    $none = collect();

    expect(Audience::users(null, collect([$this->aktive->id]), $none, $none, qualifications: ['AGT'])->pluck('name')->all())->toBe(['Hanna Hydrant'])
        ->and(Audience::users(null, $none, $none, $none, qualifications: ['AGT'])->pluck('name')->all())->toBe(['Carl Christbaum', 'Hanna Hydrant'])
        ->and(Audience::users(null, $none, $none, collect([$this->bernd->id]), qualifications: ['MS'])->pluck('name')->all())->toBe(['Bernd Blaulicht', 'Carl Christbaum'])
        ->and(Audience::users(null, collect([$this->aktive->id]), $none, $none, qualifications: ['MS']))->toBeEmpty()
        // Without Qualifikation nothing changes
        ->and(Audience::users(null, collect([$this->aktive->id]), $none, $none)->pluck('name')->all())->toBe(['Bernd Blaulicht', 'Hanna Hydrant'])
        ->and(Audience::includes($this->hanna, collect([$this->aktive->id]), $none, $none, ['AGT']))->toBeTrue()
        ->and(Audience::includes($this->bernd, collect([$this->aktive->id]), $none, $none, ['AGT']))->toBeFalse()
        ->and(Audience::includes($this->bernd, $none, $none, collect([$this->bernd->id]), ['AGT']))->toBeTrue()
        ->and(Audience::includes($this->carl, $none, $none, collect([$this->bernd->id]), ['AGT']))->toBeTrue()
        ->and(Audience::includes($this->carl, collect([$this->aktive->id]), $none, $none, ['AGT']))->toBeFalse()
        ->and(Audience::qualifications([' AGT ', 'AGT', '', ['x'], str_repeat('Z', 30)]))->toBe(['AGT', str_repeat('Z', 20)])
        ->and(Audience::qualificationLabel(['AGT', 'CSA']))->toBe('nur mit AGT oder CSA')
        ->and(app(BadgeRegistry::class)->codes(['G26']))->toBe(['AGT', 'G26', 'MS']);
});

test('a Kalender Termin with a Qualifikation is seen and mailed only by its holders, and drops one whose Qualifikation expired', function () {
    Notification::fake();
    $events = app(EventService::class);
    $event = $events->create(['title' => 'Atemschutzübung', 'type' => 'uebung', 'starts_at' => Carbon::parse('2027-03-20 10:00', 'Europe/Berlin'),
        'ends_at' => Carbon::parse('2027-03-20 12:00', 'Europe/Berlin'), 'rsvp' => true, 'qualifications' => ['AGT']], [$this->aktive->id], $this->admin)->first();

    $visible = fn (User $u) => Event::visibleTo($u)->whereKey($event->id)->exists();
    expect($visible($this->hanna))->toBeTrue()
        ->and($visible($this->bernd))->toBeFalse()
        ->and($visible($this->carl))->toBeFalse()
        ->and($events->audience($event)->pluck('name')->all())->toBe(['Hanna Hydrant'])
        ->and($events->mayRespond($event, $this->bernd))->toBeFalse()
        ->and($event->fresh()->audienceLabel())->toBe('Einsatzabteilung, nur mit AGT');

    // The G26.3 runs out: Hanna is no longer in, without anyone changing the Termin
    $this->codes = [];
    expect($visible($this->hanna))->toBeFalse()->and($events->audience($event))->toBeEmpty();

    // A Termin without target but a Qualifikation: everyone holding it
    $this->codes = [$this->carl->id => ['MS']];
    $open = $events->create(['title' => 'Motorsäge', 'type' => 'uebung', 'starts_at' => Carbon::parse('2027-03-21 10:00', 'Europe/Berlin'),
        'ends_at' => Carbon::parse('2027-03-21 12:00', 'Europe/Berlin'), 'qualifications' => ['MS']], [], $this->admin, userIds: [$this->bernd->id])->first();
    expect(Event::visibleTo($this->carl)->whereKey($open->id)->exists())->toBeTrue()
        ->and(Event::visibleTo($this->bernd)->whereKey($open->id)->exists())->toBeTrue()
        ->and(Event::visibleTo($this->hanna)->whereKey($open->id)->exists())->toBeFalse();
});

test('the Termin form offers the codes and stores the choice', function () {
    Livewire::actingAs($this->admin)->test(EventForm::class)
        ->assertSee('Nur mit Qualifikation')->assertSee('AGT')
        ->set('title', 'Atemschutzübung')->set('type', 'uebung')
        ->set('startsAt', '2027-03-20T10:00')->set('endsAt', '2027-03-20T12:00')
        ->set('qualifications', ['AGT'])->call('save')->assertHasNoErrors();

    expect(Event::sole()->qualifications)->toBe(['AGT']);

    Livewire::actingAs($this->admin)->test(EventForm::class)
        ->set('title', 'Zu lang')->set('type', 'uebung')->set('startsAt', '2027-03-20T10:00')->set('endsAt', '2027-03-20T12:00')
        ->set('qualifications', [str_repeat('X', 21)])->call('save')->assertHasErrors('qualifications.0');
});

test('a Mitteilung with a Qualifikation goes only to its holders and never on the monitor', function () {
    Notification::fake();
    $service = app(AnnouncementService::class);
    $a = $service->save(null, ['title' => 'Neue Atemschutzmasken', 'body' => 'Bitte anprobieren.', 'important' => false, 'on_monitor' => true, 'qualifications' => ['AGT']],
        [$this->aktive->id], $this->admin, mail: true);

    expect($a->fresh()->qualifications)->toBe(['AGT'])
        ->and($a->fresh()->on_monitor)->toBeFalse()
        ->and($service->recipients($a)->pluck('name')->all())->toBe(['Hanna Hydrant'])
        ->and(Announcement::for($this->hanna)->pluck('id')->all())->toBe([$a->id])
        ->and(Announcement::for($this->bernd)->pluck('id')->all())->toBe([])
        ->and(Announcement::for($this->carl)->pluck('id')->all())->toBe([])
        ->and($a->fresh()->audienceLabel())->toBe('Einsatzabteilung, nur mit AGT');
    Notification::assertSentTo($this->hanna, AnnouncementNotification::class);
    Notification::assertNotSentTo($this->bernd, AnnouncementNotification::class);

    $this->actingAs($this->admin);
    Livewire::test(Editor::class)->set('title', 'Masken')->set('qualifications', ['AGT'])->set('onMonitor', true)->set('notify', 'none')
        ->call('save')->assertHasErrors('onMonitor')
        ->set('onMonitor', false)->call('save')->assertHasNoErrors();
    expect(Announcement::where('title', 'Masken')->sole()->qualifications)->toBe(['AGT']);
});

test('an Anmeldung with a Qualifikation is for its holders, names always', function () {
    $organizer = User::factory()->create(['name' => 'Olga Organisator']);
    $organizer->moduleAccess()->create(['module' => 'anmeldungen', 'role' => 'organisator']);
    $service = app(RegistrationService::class);
    $template = RegistrationService::template();
    $form = $service->save(['title' => 'Atemschutz-Leistungstest', 'starts_on' => '2027-06-10', 'ends_on' => '2027-06-10', 'group_ids' => [$this->aktive->id],
        'user_ids' => [$this->bernd->id], 'qualifications' => ['AGT'], 'fields' => $template['fields'], 'consents' => $template['consents']], $organizer);

    expect($form->qualifications)->toBe(['AGT'])
        ->and($service->audience($form)->pluck('name')->all())->toBe(['Bernd Blaulicht', 'Hanna Hydrant'])
        ->and($service->isFor($form, $this->hanna))->toBeTrue()
        ->and($service->isFor($form, $this->bernd))->toBeTrue()
        ->and($service->isFor($form, $this->carl))->toBeFalse()
        ->and($service->duplicate($form, $organizer)->qualifications)->toBe(['AGT']);

    Livewire::actingAs($organizer)->test(FormEditor::class, ['form' => $form])->assertSet('qualifications', ['AGT']);
});

test('an Übungsdienst only for AGT: Kalender Termin, announcement and start page card follow the Qualifikation', function () {
    Notification::fake();
    $plan = app(ServicePlan::class);
    $service = $plan->add($this->admin, '2027-03-20', '10:00', 'Wache', ['ends_at' => '12:00', 'group_ids' => [$this->aktive->id], 'qualifications' => ['AGT'], 'rsvp' => true]);

    expect($service->qualifications)->toBe(['AGT'])
        ->and($service->audienceLabel())->toBe('Einsatzabteilung, nur mit AGT')
        ->and($plan->nextFor($this->hanna)?->id)->toBe($service->id)
        ->and($plan->nextFor($this->bernd))->toBeNull()
        ->and($plan->nextFor($this->carl))->toBeNull();

    $event = Event::findOrFail($service->event_id);
    expect($event->qualifications)->toBe(['AGT'])
        ->and(Event::visibleTo($this->hanna)->whereKey($event->id)->exists())->toBeTrue()
        ->and(Event::visibleTo($this->bernd)->whereKey($event->id)->exists())->toBeFalse();

    app(Announcements::class)->announceNow($this->admin, false);
    Notification::assertSentTo($this->hanna, ServicesAnnouncedNotification::class);
    Notification::assertNotSentTo($this->bernd, ServicesAnnouncedNotification::class);

    // Changing the Dienst without the details keeps the Qualifikation; the form shows it
    $plan->reschedule($this->admin, $service, '2027-03-21', '10:00', 'Wache');
    expect($service->fresh()->qualifications)->toBe(['AGT']);
    Livewire::actingAs($this->admin)->test(ServiceForm::class, ['service' => $service->fresh()])
        ->assertSet('qualifications', ['AGT'])->assertSee('Nur mit Qualifikation')
        ->set('qualifications', [])->call('save')->assertHasNoErrors();
    expect($service->fresh()->qualifications)->toBeNull()
        ->and(Event::find($service->event_id)->qualifications)->toBeNull();
});

test('a completed Lehrgang with a Kürzel counts as Qualifikation while the Lehrgänge are on', function () {
    Module::where('key', 'lehrgaenge')->update(['is_active' => true]);
    Cache::flush();
    $this->codes = [];
    $course = Course::create(['name' => 'Motorsägenführung', 'short' => 'MS', 'is_standard' => true]);
    Record::create(['user_id' => $this->bernd->id, 'course_id' => $course->id, 'status' => 'completed', 'completed_on' => '2026-05-01']);

    expect(Audience::users(null, collect([$this->aktive->id]), collect(), collect(), qualifications: ['MS'])->pluck('name')->all())->toBe(['Bernd Blaulicht'])
        ->and(app(BadgeRegistry::class)->codes())->toContain('MS');
});
