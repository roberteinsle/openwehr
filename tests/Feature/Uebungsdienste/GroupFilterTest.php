<?php

use App\Livewire\Dashboard\Home;
use App\Models\Group;
use App\Models\MemberFunction;
use App\Models\Module;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\Uebungsdienste\src\Livewire\Planner;
use Modules\Uebungsdienste\src\Notifications\ServicesAnnouncedNotification;
use Modules\Uebungsdienste\src\Services\Announcements;
use Modules\Uebungsdienste\src\Services\ServicePlan;
use Modules\Uebungsdienste\src\Support\SearchSource;

/*
 * The plan by Abteilung: the filter (list, next Dienst, print view, collected announcement) and what Betreuer see.
 */
beforeEach(function () {
    Module::where('key', 'uebungsdienste')->update(['is_active' => true]);
    Cache::forget('modules_active_keys');
    $this->travelTo(Carbon::parse('2027-03-10 12:00', 'Europe/Berlin'));
    Notification::fake();

    $this->aktive = Group::create(['name' => 'Einsatzabteilung', 'sort_order' => 1]);
    $this->jf = Group::create(['name' => 'Jugendfeuerwehr', 'sort_order' => 2]);
    $this->admin = User::factory()->admin()->create(['name' => 'Anna Admin']);
    $this->kid = User::factory()->create(['name' => 'Hanna Hydrant']);
    $this->kid->groups()->attach($this->jf);
    $this->bernd = User::factory()->create(['name' => 'Bernd Blaulicht']);
    $this->bernd->groups()->attach($this->aktive);

    $plan = app(ServicePlan::class);
    $add = function (string $date, ?Group $owner, string $topic, array $groups = []) use ($plan) {
        $service = $plan->add($this->admin, $date, '19:00', 'Wache', ['owner_group_id' => $owner?->id, 'group_ids' => array_map(fn (Group $g) => $g->id, $groups)]);
        $service->update(['topic' => $topic]);

        return $service;
    };
    $this->ff = $add('2027-03-11', $this->aktive, 'Thema Aktive');
    $this->jfOnly = $add('2027-03-17', $this->jf, 'Thema Jugend');
    $this->shared = $add('2027-04-15', $this->aktive, 'Thema gemeinsam', [$this->aktive, $this->jf]);
    $this->wehr = $add('2027-05-20', null, 'Thema ganze Wehr');
    // Of no Abteilung, but only for the Einsatzabteilung
    $this->ffTarget = $add('2027-06-10', null, 'Thema nur Zielgruppe', [$this->aktive]);
});

/** A Kamerad of both Abteilungen with access and the Funktion "Betreuer" */
function betreuer(object $test): User
{
    $ben = User::factory()->create(['name' => 'Ben Betreuer']);
    $ben->moduleAccess()->create(['module' => 'uebungsdienste']);
    $ben->groups()->attach([$test->aktive->id, $test->jf->id]);
    $ben->functions()->attach(MemberFunction::create(['name' => 'Betreuer']));

    return $ben;
}

test('the filter shows the Dienste of an Abteilung, also those planned by another one for it', function () {
    $page = Livewire::actingAs($this->admin)->test(Planner::class)
        ->assertSee('Alle Abteilungen')->assertSee('Thema Aktive')->assertSee('Thema Jugend')
        ->set('group', 'g'.$this->jf->id)
        ->assertSee('Thema Jugend')->assertSee('Thema gemeinsam')
        ->assertDontSee('Thema Aktive')->assertDontSee('Thema ganze Wehr')->assertDontSee('Thema nur Zielgruppe');
    expect($page->viewData('next')->id)->toBe($this->jfOnly->id);

    $page->set('group', 'wehr')->assertSee('Thema ganze Wehr')->assertDontSee('Thema Jugend')->assertDontSee('Thema nur Zielgruppe')
        ->set('group', '')->assertSee('Thema Aktive');
    expect($page->viewData('next')->id)->toBe($this->ff->id);
});

test('an unknown filter from the address shows the whole plan', function () {
    Livewire::withQueryParams(['abteilung' => 'g999999'])->actingAs($this->admin)->test(Planner::class)
        ->assertSet('group', '')->assertSee('Thema Aktive')->assertSee('Thema Jugend');
    Livewire::withQueryParams(['abteilung' => 'g'.$this->jf->id])->actingAs($this->admin)->test(Planner::class)
        ->assertSet('group', 'g'.$this->jf->id)->assertDontSee('Thema Aktive');
});

test('the print view takes the filter over', function () {
    $this->actingAs($this->admin)->get('/uebungsdienste/druck?jahr=2027&abteilung=g'.$this->jf->id)->assertOk()
        ->assertSee('Thema Jugend')->assertSee('Thema gemeinsam')->assertDontSee('Thema Aktive');
    $this->actingAs($this->admin)->get('/uebungsdienste/druck?jahr=2027&abteilung=x')->assertOk()->assertSee('Thema Jugend')->assertSee('Thema Aktive');
    $this->actingAs($this->admin)->get('/uebungsdienste/druck?jahr=2027&abteilung[]=x')->assertOk();
});

test('with a filter only its Dienste are announced, and the box says who is told', function () {
    Livewire::actingAs($this->admin)->test(Planner::class)
        ->assertSee('5 Dienste sind noch nicht angekündigt')->assertSee('ganze Wehr, Einsatzabteilung, Jugendfeuerwehr')
        ->set('group', 'g'.$this->jf->id)
        ->assertSee('Jugendfeuerwehr: 2 Dienste sind noch nicht angekündigt')
        ->assertSee('Auch für andere Abteilungen: Do, 15.04.2027')
        ->assertSee('3 weitere Dienste außerhalb des Filters')
        ->assertSee('Neue Dienste ankündigen (Jugendfeuerwehr)')
        ->call('announce')->assertHasNoErrors()->assertSee('Jugendfeuerwehr: 2 Dienste angekündigt');

    expect($this->jfOnly->fresh()->isPending())->toBeFalse()->and($this->shared->fresh()->isPending())->toBeFalse()
        ->and($this->ff->fresh()->isPending())->toBeTrue()->and($this->wehr->fresh()->isPending())->toBeTrue();
    Notification::assertSentTo($this->kid, ServicesAnnouncedNotification::class, fn ($n) => $n->services->count() === 2);
    // The shared Dienst reaches the Einsatzabteilung as well, their own one does not
    Notification::assertSentTo($this->bernd, ServicesAnnouncedNotification::class, fn ($n) => $n->services->pluck('id')->all() === [$this->shared->id]);
});

test('a planned announcement of one Abteilung leaves the others alone, and the whole plan shows how many it covers', function () {
    $page = Livewire::actingAs($this->admin)->test(Planner::class)->set('group', 'g'.$this->jf->id)
        ->set('announceWhen', 'later')->set('announceAt', '2027-03-11T18:00')->call('announce')->assertHasNoErrors()
        ->assertSee('Geplant:')->assertDontSee('von 2 Diensten');
    expect($this->jfOnly->fresh()->announce_at)->not->toBeNull()->and($this->ff->fresh()->announce_at)->toBeNull();

    $page->set('group', '')->assertSee('2 von 5 Diensten')
        ->set('group', 'wehr')->assertDontSee('Geplant:')->call('cancelAnnouncement');
    expect($this->jfOnly->fresh()->announce_at)->not->toBeNull();
    $page->set('group', 'g'.$this->jf->id)->call('cancelAnnouncement');
    expect($this->jfOnly->fresh()->announce_at)->toBeNull();
});

test('a filter whose Dienste are gone never announces the others', function () {
    $page = Livewire::actingAs($this->admin)->test(Planner::class)->set('group', 'g'.$this->jf->id);
    $this->jfOnly->delete();
    $this->shared->delete();

    $page->call('announce')->assertHasErrors('plan')->assertSet('group', '');
    expect(app(Announcements::class)->pendingFor($this->admin))->toHaveCount(3);
    Notification::assertNothingSentTo($this->bernd);
});

test('a Betreuer sees the Dienste of the Jugendabteilung, not those of the Einsatzabteilung they belong to', function () {
    $ben = betreuer($this);
    Livewire::actingAs($ben)->test(Planner::class)
        ->assertSee('Thema Jugend')->assertSee('Thema gemeinsam')->assertSee('Thema ganze Wehr')
        ->assertDontSee('Thema Aktive')->assertDontSee('Thema nur Zielgruppe');
    $this->actingAs($ben)->get('/uebungsdienste/druck?jahr=2027')->assertSee('Thema Jugend')->assertDontSee('Thema Aktive')->assertDontSee('Thema nur Zielgruppe');
    expect(SearchSource::search('Thema', $ben)->pluck('title')->all())->toBe(['Thema Jugend', 'Thema gemeinsam', 'Thema ganze Wehr'])
        ->and(ServicePlan::mayViewResponses($ben, $this->ff))->toBeFalse()
        ->and(ServicePlan::mayViewResponses($ben, $this->jfOnly))->toBeTrue();

    // An own Dienst stays visible, or it could not be swapped
    $this->ff->responsible()->attach($ben);
    Livewire::actingAs($ben)->test(Planner::class)->assertSee('Thema Aktive');
});

test('Vorstand, Übungsdienstplaner and Kameraden switched on by hand keep their view', function () {
    $ben = betreuer($this);
    $ben->moduleAccess()->update(['role' => ServicePlan::ROLE]);
    expect(ServicePlan::visibleTo($ben->fresh())->whereKey($this->ff->id)->exists())->toBeTrue();

    $ben->moduleAccess()->update(['role' => null]);
    expect(ServicePlan::visibleTo($ben->fresh())->whereKey($this->ff->id)->exists())->toBeFalse();
    $ben->functions()->attach(MemberFunction::create(['name' => 'Vorstand']));
    expect(ServicePlan::visibleTo($ben->fresh())->count())->toBe(5);

    $this->bernd->moduleAccess()->create(['module' => 'uebungsdienste']);
    Livewire::actingAs($this->bernd)->test(Planner::class)->assertSee('Thema Aktive')->assertDontSee('Thema Jugend');
});

test('the start page shows a Betreuer the next Dienst of the Einsatzabteilung without its topic', function () {
    $ben = betreuer($this);
    Livewire::actingAs($ben)->test(Home::class)->assertSee('Do, 11.03.2027')->assertDontSee('Thema Aktive');

    $this->travelTo(Carbon::parse('2027-03-12 12:00', 'Europe/Berlin'));
    Livewire::actingAs($ben)->test(Home::class)->assertSee('Mi, 17.03.2027')->assertSee('Thema Jugend');
});

test('with "Betreuer dürfen planen" they plan for the Jugendabteilung only', function () {
    $ben = betreuer($this);
    app(ServicePlan::class)->setBetreuerMayPlan($this->admin, true);

    expect(ServicePlan::ownerOptions($ben))->toBe([$this->jf->id => 'Jugendfeuerwehr'])
        ->and(ServicePlan::mayEdit($ben, $this->jfOnly))->toBeTrue()->and(ServicePlan::mayEdit($ben, $this->ff))->toBeFalse()
        ->and(ServicePlan::visibleTo($ben)->whereKey($this->ff->id)->exists())->toBeFalse();
});

test('a Betreuer without a Jugendabteilung is told why the plan is empty', function () {
    $ben = betreuer($this);
    $ben->groups()->sync([$this->aktive->id]);

    Livewire::actingAs($ben)->test(Planner::class)->assertSee('In deinen Mitgliedsdaten steht noch keine')->assertDontSee('Thema Aktive')->assertDontSee('Thema Jugend');
});

test('filtered by a Jugendabteilung only its Betreuer and Jugendwarte are offered as responsible', function () {
    $ben = betreuer($this);
    $wart = User::factory()->create(['name' => 'Willi Wart']);
    $wart->groups()->attach($this->jf);
    $wart->functions()->attach(MemberFunction::create(['name' => 'Jugendwart']));
    // Betreuer, but not of this Abteilung; and one who left
    $other = User::factory()->create(['name' => 'Olga Ohnegruppe']);
    $other->functions()->attach($ben->functions()->first());
    $left = User::factory()->create(['name' => 'Lars Leftmann', 'status' => 'left']);
    $left->groups()->attach($this->jf);
    $left->functions()->attach($ben->functions()->first());

    $page = Livewire::actingAs($this->admin)->test(Planner::class)->set('group', 'g'.$this->jf->id);
    expect($page->viewData('people')->all())->toBe([$ben->id => 'Ben Betreuer', $wart->id => 'Willi Wart']);

    $page->call('addResponsible', $this->jfOnly->id, $ben->id)->assertHasNoErrors();
    expect($this->jfOnly->responsible()->pluck('users.id')->all())->toBe([$ben->id]);

    // Without the filter and for the Einsatzabteilung everyone but the children; a Jugendwart only in the Jugend stays
    foreach (['', 'g'.$this->aktive->id, 'wehr'] as $filter) {
        expect($page->set('group', $filter)->viewData('people')->keys())
            ->toContain($this->bernd->id, $ben->id, $wart->id, $other->id, $this->admin->id)
            ->not->toContain($this->kid->id)->not->toContain($left->id);
    }

    // Who is in the Einsatzabteilung as well is no child any more
    $this->kid->groups()->attach($this->aktive);
    expect($page->set('group', '')->viewData('people')->keys())->toContain($this->kid->id);
});

test('a Jugendabteilung without Betreuer offers every active Kamerad but the children', function () {
    $page = Livewire::actingAs($this->admin)->test(Planner::class)->set('group', 'g'.$this->jf->id);
    expect($page->viewData('people')->keys())->toContain($this->bernd->id, $this->admin->id)->not->toContain($this->kid->id);
});
