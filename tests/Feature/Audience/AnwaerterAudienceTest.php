<?php

use App\Enums\MemberGender;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Models\Group;
use App\Models\Module;
use App\Models\User;
use App\Services\BadgeRegistry;
use App\Support\Audience;
use App\Support\FireRanks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\Kalender\src\Models\Event;
use Modules\Uebungsdienste\src\Notifications\ServicesAnnouncedNotification;
use Modules\Uebungsdienste\src\Services\Announcements;
use Modules\Uebungsdienste\src\Services\ServicePlan;

/*
 * "Nur Anwärter": the core puts the code Anwärter into the BadgeRegistry for every Kamerad whose Dienstgrad is
 * the first step, so Termine and Dienste can be meant for them alone; a promotion takes them out by itself.
 */
beforeEach(function () {
    Module::whereIn('key', ['uebungsdienste', 'kalender'])->update(['is_active' => true, 'auto_assign' => true]);
    Cache::flush();
    $this->travelTo(Carbon::parse('2027-03-10 12:00', 'Europe/Berlin'));

    $this->aktive = Group::create(['name' => 'Einsatzabteilung']);
    $this->admin = User::factory()->admin()->create(['name' => 'Anna Admin']);
    $this->tim = User::factory()->create(['name' => 'Tim Tanklösch', 'gender' => MemberGender::Male, 'rank' => 'Feuerwehrmann-Anwärter']);
    $this->klara = User::factory()->create(['name' => 'Klara Lösch', 'gender' => MemberGender::Female, 'rank' => 'Feuerwehrfrau-Anwärterin']);
    $this->bernd = User::factory()->create(['name' => 'Bernd Blaulicht', 'gender' => MemberGender::Male, 'rank' => 'Oberfeuerwehrmann']);
    foreach ([$this->tim, $this->klara, $this->bernd] as $u) {
        $u->groups()->attach($this->aktive);
    }
});

test('the Anwärter rank is recognised on both lists and as free text', function () {
    expect(FireRanks::isCandidate('Feuerwehrmann-Anwärter'))->toBeTrue()
        ->and(FireRanks::isCandidate('Feuerwehrfrau-Anwärterin'))->toBeTrue()
        ->and(FireRanks::isCandidate('Feuerwehr-Anwärter*in'))->toBeTrue()
        ->and(FireRanks::isCandidate('Feuerwehrmann'))->toBeFalse()
        ->and(FireRanks::isCandidate(''))->toBeFalse()
        ->and(FireRanks::isCandidate(null))->toBeFalse();
});

test('Anwärter is a code of the core, offered and resolved without any module', function () {
    Module::query()->update(['is_active' => false]);
    Cache::flush();
    $none = collect();

    expect(app(BadgeRegistry::class)->of($this->tim))->toBe([BadgeRegistry::ANWAERTER])
        ->and(app(BadgeRegistry::class)->of($this->bernd))->toBe([])
        ->and(app(BadgeRegistry::class)->codes())->toContain('Anwärter')
        ->and(Audience::users(null, collect([$this->aktive->id]), $none, $none, qualifications: ['Anwärter'])->pluck('name')->all())->toBe(['Klara Lösch', 'Tim Tanklösch'])
        ->and(Audience::includes($this->bernd, $none, $none, $none, ['Anwärter']))->toBeFalse()
        ->and(Audience::qualificationLabel(['Anwärter']))->toBe('nur Anwärter')
        ->and(Audience::qualificationLabel(['AGT', 'Anwärter']))->toBe('nur mit AGT oder Anwärter');
});

test('an Übungsdienst only for Anwärter reaches only them, and a promotion takes a Kamerad out', function () {
    Notification::fake();
    $plan = app(ServicePlan::class);
    $service = $plan->add($this->admin, '2027-03-20', '10:00', 'Grundausbildung', ['ends_at' => '12:00', 'group_ids' => [$this->aktive->id], 'qualifications' => ['Anwärter']]);

    expect($service->audienceLabel())->toBe('Einsatzabteilung, nur Anwärter')
        ->and($plan->nextFor($this->tim)?->id)->toBe($service->id)
        ->and($plan->nextFor($this->bernd))->toBeNull();

    $event = Event::findOrFail($service->event_id);
    $visible = fn (User $u) => Event::visibleTo($u->fresh())->whereKey($event->id)->exists();
    expect($visible($this->klara))->toBeTrue()->and($visible($this->bernd))->toBeFalse();

    app(Announcements::class)->announceNow($this->admin, false);
    Notification::assertSentTo($this->tim, ServicesAnnouncedNotification::class);
    Notification::assertSentTo($this->klara, ServicesAnnouncedNotification::class);
    Notification::assertNotSentTo($this->bernd, ServicesAnnouncedNotification::class);

    $this->tim->update(['rank' => 'Feuerwehrmann']);
    expect($visible($this->tim))->toBeFalse()->and($plan->nextFor($this->tim->fresh()))->toBeNull();
});

test('a Kamerad marked as Anwärter by hand counts without the Dienstgrad, also after a promotion', function () {
    $jf = Group::create(['name' => 'Jugendfeuerwehr', 'is_youth' => true]);
    $carl = User::factory()->create(['name' => 'Carl Christbaum', 'rank' => 'Jugendfeuerwehrmann']);
    $carl->groups()->attach($jf);
    $none = collect();
    $anwaerter = fn () => Audience::users(null, $none, $none, $none, qualifications: ['Anwärter'])->pluck('name')->all();

    expect($anwaerter())->toBe(['Klara Lösch', 'Tim Tanklösch']);

    $carl->update(['is_candidate' => true]);
    $this->bernd->update(['is_candidate' => true]);
    expect($anwaerter())->toBe(['Bernd Blaulicht', 'Carl Christbaum', 'Klara Lösch', 'Tim Tanklösch'])
        ->and(app(BadgeRegistry::class)->of($carl->fresh()))->toBe(['Anwärter']);

    $carl->update(['is_candidate' => false]);
    expect($anwaerter())->not->toContain('Carl Christbaum');
});

test('admins set the Anwärter switch in the Kamerad form', function () {
    $this->actingAs($this->admin);
    Livewire::test(EditUser::class, ['record' => $this->bernd->getRouteKey()])
        ->assertSee('Anwärter (auch ohne Dienstgrad)')
        ->fillForm(['is_candidate' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->bernd->fresh()->is_candidate)->toBeTrue();
});
