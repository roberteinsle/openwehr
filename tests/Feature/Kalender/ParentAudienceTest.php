<?php

use App\Models\Group;
use App\Models\Guardian;
use App\Support\Audience;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Kalender\src\Livewire\EventDetail;
use Modules\Kalender\src\Livewire\EventForm;
use Modules\Kalender\src\Livewire\ParentEvents;
use Modules\Kalender\src\Livewire\ParentOpenAnswers;
use Modules\Kalender\src\Models\Event;
use Modules\Kalender\src\Models\ParentResponse;
use Modules\Kalender\src\Notifications\EventCreatedNotification;
use Modules\Kalender\src\Notifications\GuardianCopyNotification;
use Modules\Kalender\src\Notifications\ParentEventNotification;
use Modules\Kalender\src\Services\EventService;
use Modules\Kalender\src\Services\FeedService;
use Modules\Kalender\src\Support\ParentAgenda;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    activateKalender();
    $this->travelTo(Carbon::parse('2027-06-01 12:00', 'Europe/Berlin'));
    $this->jf = Group::create(['name' => 'Jugendfeuerwehr', 'is_youth' => true]);
    $this->aktive = Group::create(['name' => 'Einsatzabteilung']);
    // Two siblings in the Jugendfeuerwehr, one mother for both (one guardian row per child)
    $this->paul = kalenderUser(null, ['name' => 'Paul Pumpe', 'email' => null]);
    $this->pia = kalenderUser(null, ['name' => 'Pia Pumpe', 'email' => null]);
    $this->paul->groups()->attach($this->jf);
    $this->pia->groups()->attach($this->jf);
    $this->mum = Guardian::create(['user_id' => $this->paul->id, 'name' => 'Petra Pumpe', 'email' => 'petra@example.com']);
    $this->mumPia = Guardian::create(['user_id' => $this->pia->id, 'name' => 'Petra Pumpe', 'email' => 'Petra@Example.com']);
    // A Kamerad of the Einsatzabteilung with a guardian (not a parent of the Jugendfeuerwehr)
    $this->hanna = kalenderUser(null, ['name' => 'Hanna Hydrant']);
    $this->hanna->groups()->attach($this->aktive);
    $this->dad = Guardian::create(['user_id' => $this->hanna->id, 'name' => 'Bernd Blaulicht', 'email' => 'bernd@example.com']);
    $this->manager = kalenderUser('terminverwalter', ['name' => 'Jana Jugendwart']);
});

function elternabend(array $attributes = [], array $groups = []): Event
{
    $from = Carbon::parse('2027-06-15 19:00', 'Europe/Berlin');

    return app(EventService::class)->create($attributes + [
        'title' => 'Elternabend', 'type' => 'veranstaltung', 'rsvp' => true,
        'starts_at' => $from, 'ends_at' => $from->copy()->addHours(2),
    ], $groups, null, parentGroupIds: [test()->jf->id])->first();
}

test('a Termin only for the parents of an Abteilung reaches the parents once and no Kamerad', function () {
    Notification::fake();
    $events = app(EventService::class);
    $event = elternabend();

    expect($events->audience($event))->toBeEmpty()
        ->and($events->parentAudience($event)->pluck('email')->all())->toBe(['petra@example.com']);

    $events->announce($event, $this->manager);

    // One mail per address, even with two children; no Kamerad and no copy "for the child"
    Notification::assertSentTimes(ParentEventNotification::class, 1);
    Notification::assertSentTo($this->mum, ParentEventNotification::class, function (ParentEventNotification $n) {
        $mail = $n->toMail($this->mum);

        return $mail->subject === 'Neuer Termin: Elternabend' && $mail->greeting === 'Hallo Petra Pumpe,'
            && $mail->actionText === 'Rückmeldung geben' && str_contains($mail->actionUrl, '/kalender/eltern-rueckmeldung/')
            && collect($mail->introLines)->contains('Für: Eltern: Jugendfeuerwehr');
    });
    Notification::assertNotSentTo($this->dad, ParentEventNotification::class);
    Notification::assertNothingSentTo($this->paul);
    Notification::assertNotSentTo($this->mum, GuardianCopyNotification::class);

    // Kameraden don't see it; the Terminverwaltung does
    expect(Event::visibleTo($this->paul)->pluck('id')->all())->toBe([])
        ->and(Event::visibleTo($this->hanna)->pluck('id')->all())->toBe([])
        ->and(Event::visibleTo($this->manager)->pluck('id')->all())->toBe([$event->id]);
});

test('a Termin for the Abteilung and its parents reaches both, each answering for themselves', function () {
    Notification::fake();
    $events = app(EventService::class);
    $event = elternabend(['title' => 'Familientag'], [$this->jf->id]);
    $events->announce($event, $this->manager);

    Notification::assertSentTo($this->paul, EventCreatedNotification::class);
    Notification::assertSentTo($this->mum, GuardianCopyNotification::class);
    Notification::assertSentTo($this->mum, ParentEventNotification::class);
    expect(Event::visibleTo($this->paul)->pluck('id')->all())->toBe([$event->id]);

    $events->respond($event, $this->paul, 'yes');
    $events->respondAsParent($event, $this->mum, 'no');
    // The parent's own answer doesn't touch the child's
    expect($event->responses()->sole()->status)->toBe('yes')
        ->and($events->summary($event)['yes'])->toHaveCount(1)
        ->and($events->parentSummary($event)['no']->pluck('name')->all())->toBe(['Petra Pumpe']);
});

test('parents answer by the signed link, once per address, and only for their own Abteilung', function () {
    $event = elternabend();
    $url = ParentEventNotification::url($event, $this->mum);

    $this->get($url)->assertOk()->assertSee('Elternabend')->assertSee('noch keine');
    expect(ParentResponse::count())->toBe(0);

    $this->post($url, ['status' => 'yes', 'comment' => 'zu zweit'])->assertRedirect();
    $answer = ParentResponse::sole();
    expect($answer->status)->toBe('yes')->and($answer->comment)->toBe('zu zweit')->and($answer->name)->toBe('Petra Pumpe')
        ->and($answer->parent_hash)->toBe(Audience::parentHash('petra@example.com'))->and($answer->parent_hash)->not->toContain('petra');

    // The link from the sibling's row changes the same answer
    $this->post(ParentEventNotification::url($event, $this->mumPia), ['status' => 'maybe'])->assertRedirect();
    expect(ParentResponse::sole()->status)->toBe('maybe');

    // Not a parent of the Abteilung: nothing; without signature: refused
    $this->get(ParentEventNotification::url($event, $this->dad))->assertNotFound();
    $this->get(route('kalender.parent-response', ['event' => $event->id, 'guardian' => $this->mum->id]))->assertForbidden();
    expect(fn () => app(EventService::class)->respondAsParent($event, $this->dad, 'yes'))->toThrow(ValidationException::class);

    // After the start no answer any more
    $this->travelTo(Carbon::parse('2027-06-15 19:30', 'Europe/Berlin'));
    expect(fn () => app(EventService::class)->respondAsParent($event, $this->mum, 'no'))->toThrow(ValidationException::class);
});

test('parents see the Termin in the Eltern-Bereich and the Terminverwaltung sees their answers', function () {
    $event = elternabend(['description' => 'Thema: Zeltlager']);
    Auth::guard('guardian')->login($this->mum);

    Livewire::test(ParentEvents::class, ['childId' => $this->pia->id])
        ->assertSee('Für euch Eltern')->assertSee('Elternabend')->assertSee('Thema: Zeltlager')
        ->set('comments.p'.$event->id, 'komme später')->call('respondAsParent', $event->id, 'yes')
        ->assertSee('Deine Rückmeldung für „Elternabend“ ist gespeichert');
    expect(ParentResponse::sole())->guardian_id->toBe($this->mumPia->id)->comment->toBe('komme später');
    Auth::guard('guardian')->logout();

    Livewire::actingAs($this->manager)->test(EventDetail::class, ['event' => $event])
        ->assertSee('Rückmeldungen der Eltern: 1 zugesagt')->assertSee('Petra Pumpe')->assertSee('komme später')
        ->assertSee('Eltern Jugendfeuerwehr');

    $csv = app(EventService::class)->participantsCsv($event);
    expect($csv)->toContain('Eltern (Paul Pumpe, Pia Pumpe)')->toContain('komme später');
});

test('parents are sorted by answer, and the print list keeps them out while children are invited', function () {
    $from = Carbon::parse('2027-06-15 19:00', 'Europe/Berlin');
    $events = app(EventService::class);
    $event = $events->create([
        'title' => 'Familientag', 'type' => 'veranstaltung', 'rsvp' => true, 'starts_at' => $from, 'ends_at' => $from->copy()->addHours(2),
    ], [$this->jf->id], null, parentGroupIds: [$this->jf->id, $this->aktive->id])->first();
    $events->respond($event, $this->pia, 'no');
    $events->respondAsParent($event, $this->mum, 'no');
    $events->respondAsParent($event, $this->dad, 'yes');

    expect($events->participantRows($event)->pluck('user.name')->all())->toBe(['Paul Pumpe', 'Pia Pumpe'])
        ->and($events->parentRows($event)->pluck('name')->all())->toBe(['Bernd Blaulicht', 'Petra Pumpe']);

    // The children's list: parents' answers for the child stand in its row, their own rows are left out
    $events->respondAsGuardian($event, $this->mum, 'yes');
    $this->actingAs($this->manager)->get(route('kalender.participants.print', $event))->assertOk()
        ->assertSeeInOrder(['Paul Pumpe', 'Eltern: Zugesagt (Petra Pumpe)', 'Pia Pumpe'])
        ->assertDontSee('Bernd Blaulicht')->assertDontSee('Eltern (Paul Pumpe');

    // A Termin only for the parents lists them
    $this->actingAs($this->manager)->get(route('kalender.participants.print', elternabend()))->assertOk()->assertSee('Petra Pumpe');
});

test('a Termin for the child and for the parents is one card with both answers', function () {
    // Übungsdienst for the Jugendfeuerwehr and "Eltern Jugendfeuerwehr", plus an Elternabend only for the parents
    $dienst = elternabend(['title' => 'Übungsdienst JF', 'type' => 'uebung'], [$this->jf->id]);
    elternabend(['starts_at' => Carbon::parse('2027-06-20 19:00', 'Europe/Berlin'), 'ends_at' => Carbon::parse('2027-06-20 21:00', 'Europe/Berlin')]);
    $events = app(EventService::class);
    $events->respond($dienst, $this->pia, 'yes');
    $events->respondAsGuardian($dienst, $this->mumPia, 'no');
    Auth::guard('guardian')->login($this->mum);

    $component = Livewire::test(ParentEvents::class, ['childId' => $this->pia->id]);
    $html = $component->html();
    expect(substr_count($html, 'Übungsdienst JF'))->toBe(1)
        ->and(substr_count($html, 'data-answer="child"'))->toBe(1)
        ->and(substr_count($html, 'data-answer="parent"'))->toBe(2)
        ->and(substr_count($html, 'Für euch Eltern'))->toBe(1);
    $component->assertSeeInOrder(['Übungsdienst JF', 'Kommt Pia Pumpe?', 'Pia Pumpe selbst: Zugesagt', 'passt nicht zusammen', 'Kommt ihr Eltern auch?', 'Noch keine Rückmeldung von dir', 'Für euch Eltern', 'Elternabend']);

    // Both questions on the card answer separately
    $component->call('respondAsParent', $dienst->id, 'yes')->assertSeeHtml('Deine Rückmeldung: <strong>Zugesagt</strong>');
    expect(ParentResponse::where('event_id', $dienst->id)->sole()->status)->toBe('yes')
        ->and($dienst->responses()->where('user_id', $this->pia->id)->sole()->status)->toBe('no');
});

test('the own answer of the parents is to be done as well', function () {
    $dienst = elternabend(['title' => 'Familientag'], [$this->jf->id]);
    Auth::guard('guardian')->login($this->mum);

    // Asked twice: for the child and for the parents themselves
    $open = Livewire::test(ParentOpenAnswers::class, ['childId' => $this->pia->id])->assertSee('Kommt Pia Pumpe?')->assertSee('Kommt ihr Eltern?');
    expect(ParentAgenda::open($this->pia))->toHaveCount(2);

    $open->call('respondAsParent', $dienst->id, 'yes')->assertDontSee('Kommt ihr Eltern?')->assertSee('Kommt Pia Pumpe?');
    expect(ParentResponse::sole()->status)->toBe('yes')->and(ParentAgenda::open($this->pia))->toHaveCount(1);

    // For the sibling the parents have answered too
    expect(ParentAgenda::open($this->paul)->pluck('forChild')->all())->toBe([true]);
});

test('the reminder goes to the parents who have not answered', function () {
    Notification::fake();
    $event = elternabend(['rsvp_deadline' => Carbon::parse('2027-06-03 12:00', 'Europe/Berlin')]);

    expect(app(EventService::class)->remindPending())->toBe(1);
    Notification::assertSentTo($this->mum, ParentEventNotification::class, fn (ParentEventNotification $n) => str_contains($n->toMail($this->mum)->subject, 'Elternabend'));

    // Cancelling tells the parents who said yes
    Notification::fake();
    app(EventService::class)->respondAsParent($event, $this->mum, 'yes');
    app(EventService::class)->cancel($event, $this->manager);
    Notification::assertSentTo($this->mum, ParentEventNotification::class);
});

test('the Terminverwaltung picks "Eltern der Abteilung" in the form', function () {
    Livewire::actingAs($this->manager)->test(EventForm::class)
        ->assertSee('Eltern Jugendfeuerwehr')
        ->set('title', 'Elternabend')->set('type', 'veranstaltung')
        ->set('startsAt', '2027-06-10T19:00')->set('endsAt', '2027-06-10T21:00')
        ->set('parentGroupIds', [(string) $this->jf->id])
        ->call('save')->assertHasNoErrors();

    $event = Event::sole();
    expect($event->parentGroups->pluck('id')->all())->toBe([$this->jf->id])
        ->and($event->groups)->toBeEmpty()
        ->and($event->audienceLabel())->toBe('Eltern: Jugendfeuerwehr');

    // Editing without touching the parents keeps them
    app(EventService::class)->update($event, ['title' => 'Elternabend', 'type' => 'veranstaltung', 'starts_at' => $event->starts_at, 'ends_at' => $event->ends_at], []);
    expect($event->parentGroups()->count())->toBe(1);
});

test('the parent Kalender-Abo has the Termine for the parents too', function () {
    $event = elternabend();
    $raw = app(FeedService::class)->parentUrl('petra@example.com');

    $this->get($raw)->assertOk()->assertSee('Elternabend');
});

test('the parent Kalender-Abo leaves out what the parents declined', function () {
    $events = app(EventService::class);
    $abend = elternabend();
    $dienst = kalenderEvent('2027-06-16 18:00', '20:00', ['title' => 'Jugenddienst', 'rsvp' => true], [$this->jf->id]);
    $url = app(FeedService::class)->parentUrl('petra@example.com');
    $this->get($url)->assertSee('Elternabend')->assertSee('SUMMARY:JF · Paul Pumpe\\, Pia Pumpe: Jugenddienst', false);

    // Paul is excused: the Termin stays for Pia only
    $events->respondAsGuardian($dienst, $this->mum, 'no');
    $this->get($url)->assertSee('SUMMARY:JF · Pia Pumpe: Jugenddienst')->assertDontSee('Paul Pumpe');
    $events->respondAsGuardian($dienst, $this->mumPia, 'no');
    $this->get($url)->assertDontSee('Jugenddienst');

    // The parents decline the Elternabend for themselves
    $events->respondAsParent($abend, $this->mum, 'no');
    $this->get($url)->assertOk()->assertDontSee('Elternabend');
});
