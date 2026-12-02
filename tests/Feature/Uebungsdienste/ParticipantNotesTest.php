<?php

use App\Models\Group;
use App\Models\Guardian;
use App\Models\Module;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Kalender\src\Livewire\ParentEvents;
use Modules\Kalender\src\Models\Event;
use Modules\Kalender\src\Notifications\EventCreatedNotification;
use Modules\Uebungsdienste\src\Livewire\ServiceForm;
use Modules\Uebungsdienste\src\Models\Service;
use Modules\Uebungsdienste\src\Models\ServiceFile;
use Modules\Uebungsdienste\src\Notifications\ServicesAnnouncedNotification;
use Modules\Uebungsdienste\src\Services\ServicePlan;

beforeEach(function () {
    Module::whereIn('key', ['uebungsdienste', 'kalender'])->update(['is_active' => true, 'auto_assign' => true]);
    Cache::flush();
    Notification::fake();
    $this->travelTo(Carbon::parse('2027-03-10 12:00', 'Europe/Berlin'));

    $this->admin = User::factory()->admin()->create(['name' => 'Anna Admin']);
    $this->jf = Group::create(['name' => 'Jugendfeuerwehr', 'is_youth' => true]);
    $this->aktive = Group::create(['name' => 'Einsatzabteilung']);
    $this->paul = User::factory()->create(['name' => 'Paul Pumpe', 'email' => null]);
    $this->paul->groups()->attach($this->jf);
    $this->hanna = User::factory()->create(['name' => 'Hanna Hydrant']);
    $this->hanna->groups()->attach($this->jf);
    $this->bernd = User::factory()->create(['name' => 'Bernd Blaulicht']);
    $this->bernd->groups()->attach($this->aktive);
    $this->mum = Guardian::create(['user_id' => $this->paul->id, 'name' => 'Petra Pumpe', 'email' => 'petra@example.com']);
    $this->plan = app(ServicePlan::class);
});

/**
 * Livewire's upload cleanup removes temporary files that look older than a day; under travelTo() the
 * meta file with the original name looks that old, so the upload itself happens at the real time.
 */
function uploadAtRealTime($component, string $name, string $content): void
{
    $now = Carbon::now();
    Carbon::setTestNow();
    $component->set('uploads', [UploadedFile::fake()->createWithContent($name, $content)]);
    Carbon::setTestNow($now);
}

/** A Dienst of an Abteilung (owner and target group) with Hinweise and a file, made in the form like a planner does */
function serviceWithNotes(User $by, Group $group, bool $notify = false): Service
{
    $form = Livewire::actingAs($by)->test(ServiceForm::class)
        ->set('date', '2027-03-20')->set('time', '10:00')->set('endTime', '16:00')
        ->set('ownerGroupId', (string) $group->id)->set('notify', $notify)
        ->set('hints', "Wettkampf nach den Regeln des Leistungsabzeichens.\n\n- **Helm** und Handschuhe mitbringen\n- Getränke für den ganzen Tag");
    uploadAtRealTime($form, 'regeln.pdf', "%PDF-1.4\n%%EOF");
    $form->call('save')->assertHasNoErrors()->assertRedirect();

    return Service::sole();
}

test('a planner gives the participants Hinweise and a file; the Termin carries them, never the topic', function () {
    $service = serviceWithNotes($this->admin, $this->jf);
    $this->plan->setTopic($service, 'Geheimes Übungsszenario Bahnunfall');

    expect($service->hints)->toContain('**Helm**')
        ->and(ServiceFile::sole())->filename->toBe('regeln.pdf')->service_id->toBe($service->id)->created_by->toBe($this->admin->id);
    $event = Event::sole();
    expect($event->description)->toContain('Wettkampf nach den Regeln')->toContain('Anhänge (in der App beim Termin, für Eltern im Eltern-Bereich): regeln.pdf')
        ->not->toContain('Bahnunfall');

    // The Termin shows the Hinweise as Markdown with the file
    $this->actingAs($this->hanna)->get(route('kalender.show', $event))->assertOk()
        ->assertSee('Hinweise für Teilnehmer')->assertSee('<strong>Helm</strong>', false)->assertSee('regeln.pdf')
        ->assertSee(route('uebungsdienste.file', ServiceFile::sole()), false)->assertDontSee('Bahnunfall');
    // The plan shows them too
    $this->actingAs($this->admin)->get(route('uebungsdienste.index', ['jahr' => 2027]))->assertOk()->assertSee('Hinweise für Teilnehmer · 1 Datei');
});

test('the file is for the participants of the Dienst only', function () {
    serviceWithNotes($this->admin, $this->jf);
    $file = ServiceFile::sole();

    $this->actingAs($this->hanna)->get(route('uebungsdienste.file', $file))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($this->admin)->get(route('uebungsdienste.file', $file))->assertOk();
    // Bernd is not in the Jugendfeuerwehr: no Termin, and the Dienst of the Jugendfeuerwehr is not in his plan
    $this->actingAs($this->bernd)->get(route('uebungsdienste.file', $file))->assertNotFound();
    auth()->logout();
    $this->get(route('uebungsdienste.file', $file))->assertRedirect();

    // Module off: gone for everyone
    Module::where('key', 'uebungsdienste')->update(['is_active' => false]);
    Cache::flush();
    $this->actingAs($this->hanna)->get(route('uebungsdienste.file', $file))->assertNotFound();
});

test('Hinweise are Markdown without HTML of their own', function () {
    $this->plan->add($this->admin, '2027-03-20', '10:00', 'Wache', ['owner_group_id' => $this->jf->id, 'hints' => 'Bitte <script>alert(1)</script> [Link](javascript:alert(1))']);

    $this->actingAs($this->hanna)->get(route('kalender.show', Event::sole()))->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false)->assertDontSee('href="javascript:', false);
});

test('the mail of the Termin and the collected announcement carry the Hinweise and the file names', function () {
    $service = serviceWithNotes($this->admin, $this->jf, notify: true);

    Notification::assertSentTo($this->hanna, EventCreatedNotification::class, function (EventCreatedNotification $n) {
        $html = implode("\n", array_map('strval', $n->toMail($this->hanna)->introLines));

        return str_contains($html, '<strong>Helm</strong>') && str_contains($html, '<li>') && str_contains($html, 'regeln.pdf');
    });

    $lines = array_map('strval', (new ServicesAnnouncedNotification(collect([$service->fresh()])))->toMail($this->hanna)->introLines);
    expect(implode("\n", $lines))->toContain('<strong>Helm</strong>')->toContain('Anhänge (in der App beim Termin): regeln.pdf');
});

test('in the Eltern-Bereich the parents see the Hinweise and open the file', function () {
    serviceWithNotes($this->admin, $this->jf);
    $file = ServiceFile::sole();

    Auth::guard('guardian')->login($this->mum);
    Livewire::test(ParentEvents::class, ['childId' => $this->paul->id])
        ->assertSee('Hinweise für Teilnehmer')->assertSee('<strong>Helm</strong>', false)
        ->assertSee(route('uebungsdienste.parent-file', $file), false);
    $this->get(route('uebungsdienste.parent-file', $file))->assertOk();
    Auth::guard('guardian')->logout();

    // Parents of a child outside the target group get nothing
    $other = User::factory()->create(['name' => 'Fremdes Kind', 'email' => null]);
    $other->groups()->attach($this->aktive);
    $otherParent = Guardian::create(['user_id' => $other->id, 'name' => 'Fremde Eltern', 'email' => 'fremd@example.com']);
    Auth::guard('guardian')->login($otherParent);
    $this->get(route('uebungsdienste.parent-file', $file))->assertNotFound();
});

test('files: removed again, only allowed types, not for a series, only by planners; changes keep the Hinweise', function () {
    $service = serviceWithNotes($this->admin, $this->jf);

    // Changing the time elsewhere keeps the Hinweise
    $this->plan->reschedule($this->admin, $service, '2027-03-21', '09:00', 'Wache');
    expect($service->fresh()->hints)->toContain('**Helm**')->and(Event::sole()->description)->toContain('Wettkampf');

    // Not every file type
    $form = Livewire::actingAs($this->admin)->test(ServiceForm::class, ['service' => $service->fresh()]);
    uploadAtRealTime($form, 'virus.exe', 'MZ');
    $form->call('save')->assertHasErrors('plan');
    expect(ServiceFile::count())->toBe(1);

    // Only planners remove a file
    expect(fn () => $this->plan->removeFile($this->hanna, $service, ServiceFile::sole()->id))->toThrow(ValidationException::class);
    Livewire::actingAs($this->admin)->test(ServiceForm::class, ['service' => $service->fresh()])->call('removeFile', ServiceFile::sole()->id);
    expect(ServiceFile::count())->toBe(0)->and(Event::sole()->description)->not->toContain('regeln.pdf');

    // A series takes the text, but no files
    expect(fn () => $this->plan->addSeries($this->admin, '2027-04-06', '2027-04-20', 1, '19:00', 'Wache',
        ['group_ids' => [$this->jf->id], 'files' => [UploadedFile::fake()->create('regeln.pdf', 20, 'application/pdf')]]))->toThrow(ValidationException::class);
    $series = $this->plan->addSeries($this->admin, '2027-04-06', '2027-04-20', 1, '19:00', 'Wache', ['group_ids' => [$this->jf->id], 'hints' => 'Sportkleidung mitbringen']);
    expect($series)->toHaveCount(3)->and($series->every(fn (Service $s) => $s->hints === 'Sportkleidung mitbringen'))->toBeTrue();

    // Too long
    expect(fn () => $this->plan->add($this->admin, '2027-05-04', '19:00', 'Wache', ['hints' => str_repeat('x', ServicePlan::HINTS_MAX + 1)]))->toThrow(ValidationException::class);
});
