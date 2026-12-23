<?php

use App\Listeners\LogSentMail;
use App\Models\ActivityLog;
use App\Models\Group;
use App\Models\Guardian;
use App\Models\Module;
use App\Models\User;
use App\Services\DashboardRegistry;
use App\Services\ParentRegistry;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Anmeldungen\src\Livewire\FormEditor;
use Modules\Anmeldungen\src\Livewire\FormList;
use Modules\Anmeldungen\src\Livewire\FormView;
use Modules\Anmeldungen\src\Livewire\ParentEvent;
use Modules\Anmeldungen\src\Livewire\ParentForm;
use Modules\Anmeldungen\src\Livewire\ParentForms;
use Modules\Anmeldungen\src\Livewire\ParentOpenForms;
use Modules\Anmeldungen\src\Livewire\RegistrationForm;
use Modules\Anmeldungen\src\Models\Form;
use Modules\Anmeldungen\src\Models\FormFile;
use Modules\Anmeldungen\src\Models\ListSend;
use Modules\Anmeldungen\src\Models\Registration;
use Modules\Anmeldungen\src\Notifications\FormOpenedNotification;
use Modules\Anmeldungen\src\Notifications\GuardianFormNotification;
use Modules\Anmeldungen\src\Notifications\ParticipantListNotification;
use Modules\Anmeldungen\src\Services\RegistrationService;
use Modules\Kalender\src\Livewire\CalendarView;

beforeEach(function () {
    Module::where('key', 'anmeldungen')->update(['is_active' => true, 'auto_assign' => true]);
    Cache::flush();
    $this->travelTo(Carbon::parse('2027-11-01 12:00', 'Europe/Berlin'));

    $this->jf = Group::create(['name' => 'Jugendfeuerwehr']);
    $this->jugendwart = User::factory()->create(['name' => 'Jana Jugendwart']);
    $this->jugendwart->moduleAccess()->create(['module' => 'anmeldungen', 'role' => 'organisator']);
    $this->jugendwart->groups()->attach($this->jf);
    // A child without a login of its own, with its mother; and a young Kamerad with an own login and no guardian
    $this->paul = User::factory()->create(['name' => 'Paul Pumpe', 'email' => null]);
    $this->paul->groups()->attach($this->jf);
    $this->mum = Guardian::create(['user_id' => $this->paul->id, 'name' => 'Petra Pumpe', 'email' => 'petra@example.com']);
    $this->lena = User::factory()->create(['name' => 'Lena Leiter']);
    $this->lena->groups()->attach($this->jf);
    $this->other = User::factory()->create(['name' => 'Otto Aktiv']);

    $this->service = app(RegistrationService::class);
});

function fahrt(array $overrides = []): Form
{
    $template = RegistrationService::template();

    return app(RegistrationService::class)->save($overrides + [
        'title' => 'Jahresabschlussfahrt', 'location' => 'Jugendherberge Musterstadt', 'starts_on' => '2027-12-10', 'ends_on' => '2027-12-12',
        'deadline' => '2027-11-20T18:00', 'group_ids' => [test()->jf->id], 'fields' => $template['fields'], 'consents' => $template['consents'],
        'member_signature' => true,
    ], test()->jugendwart);
}

function answers(Form $form): array
{
    $values = [];
    foreach ($form->fields as $f) {
        $values[$f['key']] = match ($f['type']) {
            'yesno' => '1', 'choice' => $f['options'][1], 'phone' => '0170 1234567', default => $f['health'] ? 'Erdnussallergie' : 'Peter Pumpe',
        };
    }

    return $values;
}

test('the organiser builds an Anmeldung from the template, opens it and the right people are told', function () {
    Notification::fake();

    Livewire::actingAs($this->jugendwart)->test(FormEditor::class)
        ->assertSet('fields.0.label', 'Notfallkontakt während der Fahrt (Name)')
        ->set('title', 'Zeltlager')->set('startsOn', '2027-07-01')->set('endsOn', '2027-07-04')->set('groupIds', [(string) $this->jf->id])
        ->call('addField')->set('fields.9.label', 'T-Shirt-Größe')->set('fields.9.type', 'choice')->set('fields.9.options', "S\nM\nL")
        ->call('save')->assertHasNoErrors()->assertRedirect();
    $form = Form::sole();
    expect($form->status)->toBe('draft')->and(collect($form->fields)->firstWhere('label', 'T-Shirt-Größe')['options'])->toBe(['S', 'M', 'L'])
        ->and(collect($form->fields)->where('health', true)->count())->toBe(3);

    Livewire::actingAs($this->jugendwart)->test(FormView::class, ['form' => $form])->call('open')->assertSee('Die Anmeldung ist offen');
    // Lena (own login, no guardian) gets bell and mail; Paul's mother a mail to the Eltern-Bereich; the Jugendwart too (in the audience)
    Notification::assertSentTo($this->lena, FormOpenedNotification::class);
    Notification::assertNotSentTo($this->paul, FormOpenedNotification::class);
    Notification::assertSentTo($this->mum, GuardianFormNotification::class, fn ($n) => str_contains($n->toMail($this->mum)->actionUrl, '/eltern/'.$this->paul->id.'/anmeldungen/'.$form->id));
    Notification::assertNotSentTo($this->other, FormOpenedNotification::class);

    // Only organisers manage
    Livewire::actingAs($this->lena)->test(FormEditor::class)->assertForbidden();
    $this->actingAs($this->lena)->get(route('anmeldungen.print', $form))->assertForbidden();
    $this->actingAs($this->other)->get(route('anmeldungen.show', $form))->assertNotFound();
});

test('a Kamerad registers and signs; fields, declarations and signature are checked; answers are encrypted', function () {
    $form = fahrt(['member_signature' => false]);
    $this->service->open($form, $this->jugendwart);
    $all = array_column($form->consents, 'key');

    expect(fn () => $this->service->register($form, $this->lena, [], $all, signaturePng(), by: $this->lena))->toThrow(ValidationException::class);
    expect(fn () => $this->service->register($form, $this->lena, answers($form), [], signaturePng(), by: $this->lena))->toThrow(ValidationException::class);
    expect(fn () => $this->service->register($form, $this->lena, answers($form), $all, signaturePng(blank: true), by: $this->lena))->toThrow(ValidationException::class);

    Livewire::actingAs($this->lena)->test(RegistrationForm::class, ['formId' => $form->id])
        ->set('answers', answers($form))->set('consents', array_fill_keys($all, true))->set('signature', signaturePng())
        ->call('submit')->assertHasNoErrors()->assertSee('Lena Leiter ist angemeldet');

    $r = Registration::sole();
    expect($r->signer_name)->toBe('Lena Leiter')->and($r->answer(collect($form->fields)->firstWhere('health', true)['key']))->toBe('Erdnussallergie');
    $raw = DB::table('an_registrations')->first();
    expect($raw->health)->not->toContain('Erdnuss')->and($raw->answers)->not->toContain('Peter Pumpe');

    // A child with Erziehungsberechtigten can't register itself
    expect($this->service->maySelfRegister($form, $this->paul))->toBeFalse()
        ->and(fn () => $this->service->register($form, $this->paul, answers($form), $all, signaturePng(), by: $this->paul))->toThrow(ValidationException::class);
});

test('Erziehungsberechtigte register the child in the Eltern-Bereich, both sign, and withdraw until the deadline', function () {
    $form = fahrt();
    $this->service->open($form, $this->jugendwart);
    Auth::guard('guardian')->login($this->mum);

    $this->get(route('parents.child', $this->paul))->assertOk()->assertSee('1 Anmeldung offen');
    Livewire::test(ParentOpenForms::class, ['childId' => $this->paul->id])->assertSee('Jahresabschlussfahrt');

    $component = Livewire::test(RegistrationForm::class, ['formId' => $form->id, 'childId' => $this->paul->id])
        ->set('answers', answers($form))->set('consents', array_fill_keys(array_column($form->consents, 'key'), true))
        ->set('signature', signaturePng())->call('submit')->assertHasErrors('member_signature')
        ->set('memberSignature', signaturePng())->call('submit')->assertHasNoErrors()->assertSee('Paul Pumpe ist angemeldet');
    $r = Registration::sole();
    expect($r->guardian_id)->toBe($this->mum->id)->and($r->signer_name)->toBe('Petra Pumpe')->and($r->member_signature)->not->toBeNull();

    // The organiser sees the list with both signatures, and prints it with every field; there is no CSV any more
    Livewire::actingAs($this->jugendwart)->test(FormView::class, ['form' => $form])->assertSee('Paul Pumpe')->call('$set', 'showId', $r->id)
        ->assertSee('Erdnussallergie')->assertSee('data:image/png;base64,', false)->assertDontSee('CSV');
    $this->actingAs($this->jugendwart)->get(route('anmeldungen.print', $form))->assertOk()
        ->assertSee('Paul Pumpe')->assertSee('Erdnussallergie')->assertSee('Petra Pumpe');
    $this->actingAs($this->jugendwart)->get('/anmeldungen/'.$form->id.'/teilnehmer.csv')->assertNotFound();

    // Withdraw: the health answers go at once; after the deadline only organisers can
    $component->call('withdraw')->assertSee('Abgemeldet');
    expect($r->fresh())->status->toBe('cancelled')->health->toBeNull();
    $this->travelTo(Carbon::parse('2027-11-21 12:00', 'Europe/Berlin'));
    expect(fn () => $this->service->cancel($r->fresh(), 'Petra'))->toThrow(ValidationException::class);
});

test('health answers are wiped some days after the end, and full forms take nobody else', function () {
    $form = fahrt(['member_signature' => false, 'max_participants' => 1, 'purge_days' => 3]);
    $this->service->open($form, $this->jugendwart);
    $all = array_column($form->consents, 'key');
    $this->service->register($form, $this->lena, answers($form), $all, signaturePng(), by: $this->lena);
    expect(fn () => $this->service->register($form, $this->jugendwart, answers($form), $all, signaturePng(), by: $this->jugendwart))->toThrow(ValidationException::class, 'Alle Plätze sind vergeben.');

    $this->travelTo(Carbon::parse('2027-12-14 12:00', 'Europe/Berlin'));
    expect($this->service->purgeHealth())->toBe(0);
    $this->travelTo(Carbon::parse('2027-12-15 08:00', 'Europe/Berlin'));
    $this->artisan('anmeldungen:purge-health')->assertSuccessful();

    $r = Registration::sole()->load('form');
    $healthField = collect($form->fields)->firstWhere('health', true);
    expect($r->health)->toBeNull()->and($r->answerLabel($healthField))->toBe('(gelöscht)')
        ->and($r->answerLabel(collect($form->fields)->firstWhere('type', 'phone')))->toBe('0170 1234567')
        ->and($form->fresh()->health_purged_at)->not->toBeNull();
});

test('the start page shows open Anmeldungen and a copy keeps fields without dates', function () {
    $form = fahrt();
    $this->service->open($form, $this->jugendwart);
    $this->actingAs($this->lena)->get(route('home'))->assertOk()->assertSee('Anmeldung offen: Jahresabschlussfahrt');

    $copy = $this->service->duplicate($form, $this->jugendwart);
    expect($copy->title)->toBe('Jahresabschlussfahrt (Kopie)')->and($copy->fields)->toBe($form->fields)->and($copy->starts_on)->toBeNull()->and($copy->status)->toBe('draft');
});

test('parents see and register a child without module access of its own (Jugendabteilung excludes the module)', function () {
    Notification::fake();
    $this->jf->update(['excluded_modules' => ['anmeldungen']]);
    Cache::flush();
    expect($this->paul->fresh()->canUseModule('anmeldungen'))->toBeFalse();

    $form = fahrt(['member_signature' => false]);
    $this->service->open($form, $this->jugendwart);

    // Paul is in the audience through his mother; Lena (no access, no guardian) is not
    Notification::assertSentTo($this->mum, GuardianFormNotification::class);
    Notification::assertNotSentTo($this->lena, FormOpenedNotification::class);
    expect($this->service->audience($form)->pluck('id')->all())->toContain($this->paul->id)->not->toContain($this->lena->id);
    Livewire::actingAs($this->jugendwart)->test(FormView::class, ['form' => $form])->assertSee('Noch keine Antwort')->assertSee('Paul Pumpe');

    Auth::guard('guardian')->login($this->mum);
    $this->get(route('parents.child', $this->paul))->assertOk()->assertSee('1 Anmeldung offen');
    Livewire::test(ParentOpenForms::class, ['childId' => $this->paul->id])->assertSee('Jahresabschlussfahrt');
    Livewire::test(RegistrationForm::class, ['formId' => $form->id, 'childId' => $this->paul->id])
        ->set('answers', answers($form))->set('consents', array_fill_keys(array_column($form->consents, 'key'), true))
        ->set('signature', signaturePng())->call('submit')->assertHasNoErrors()->assertSee('Paul Pumpe ist angemeldet');
    expect(Registration::sole())->user_id->toBe($this->paul->id)->guardian_id->toBe($this->mum->id);

    // The reminder skips him now that he is registered
    Notification::fake();
    $this->service->remind($form, $this->jugendwart);
    Notification::assertNothingSentTo($this->mum);
});

test('without guardian_required a child without module access is not reached, and parents see nothing outside the audience', function () {
    $this->jf->update(['excluded_modules' => ['anmeldungen']]);
    Cache::flush();
    $selfService = fahrt(['guardian_required' => false]);
    $this->service->open($selfService, $this->jugendwart);
    expect($this->service->isFor($selfService, $this->paul->fresh()))->toBeFalse();

    // A form for another Abteilung: Paul is not in its audience, with or without module access
    $aktive = Group::create(['name' => 'Aktive']);
    $other = fahrt(['title' => 'Kameradschaftsabend', 'group_ids' => [$aktive->id]]);
    $this->service->open($other, $this->jugendwart);
    expect($this->service->openFor($this->paul->fresh()))->toBeEmpty();

    Auth::guard('guardian')->login($this->mum);
    $this->get(route('parents.child', $this->paul))->assertOk()->assertDontSee('Kameradschaftsabend')->assertDontSee('Jahresabschlussfahrt');
    Livewire::test(RegistrationForm::class, ['formId' => $other->id, 'childId' => $this->paul->id])->call('submit')->assertNotFound();
});

test('Betreuer see the Namensliste with exactly the released fields; health only when ticked', function () {
    Notification::fake();
    $form = fahrt(['member_signature' => false, 'helper_ids' => [$this->lena->id]]);
    expect($form->helpers->pluck('id')->all())->toBe([$this->lena->id])
        ->and(collect($form->helperFields())->pluck('label')->all())->toContain('Telefon Notfallkontakt', 'Schwimmer')
        ->and(collect($form->helperFields())->where('health', true))->toBeEmpty();

    // The Betreuer is left out of the audience: no mail, not "noch nicht angemeldet", no registration form
    $this->service->open($form, $this->jugendwart);
    Notification::assertNotSentTo($this->lena, FormOpenedNotification::class);
    expect($this->service->audience($form)->pluck('id')->all())->not->toContain($this->lena->id);

    $all = array_column($form->consents, 'key');
    $this->service->register($form, $this->jugendwart, answers($form), $all, signaturePng(), by: $this->jugendwart);
    $phone = collect($form->fields)->firstWhere('type', 'phone');

    Livewire::actingAs($this->lena)->test(FormView::class, ['form' => $form])
        ->assertSee('Namensliste: 1 Teilnehmer')->assertSee('Jana Jugendwart')->assertSee('0170 1234567')
        ->assertDontSee('Erdnussallergie')->assertDontSee('Deine Anmeldung')->assertDontSee('Teilnehmerliste senden');
    Livewire::actingAs($this->lena)->test(FormList::class)->assertSee('Als Betreuer')->assertSee('Jahresabschlussfahrt');
    $this->actingAs($this->lena)->get(route('anmeldungen.print', $form))->assertOk()
        ->assertSee($phone['label'])->assertSee('0170 1234567')->assertDontSee('Erdnussallergie')->assertDontSee('Allergien');

    // A health field ticked "für Betreuer sichtbar" shows up – nothing else changes
    $fields = $form->fields;
    foreach ($fields as $i => $f) {
        if ($f['label'] === 'Allergien, Unverträglichkeiten, gesundheitliche Einschränkungen') {
            $fields[$i]['helper'] = true;
        }
    }
    $this->service->save(['title' => $form->title, 'fields' => $fields, 'consents' => $form->consents, 'group_ids' => [$this->jf->id]], $this->jugendwart, $form);
    $this->actingAs($this->lena)->get(route('anmeldungen.print', $form->fresh()))->assertOk()->assertSee('Erdnussallergie')->assertDontSee('Krankenkasse');
    expect($form->fresh()->helpers)->toHaveCount(1);

    // Kameraden who are neither organiser nor Betreuer get no list
    $this->actingAs($this->other)->get(route('anmeldungen.print', $form))->assertForbidden();

    // The editor keeps the Betreuer and the flag
    Livewire::actingAs($this->jugendwart)->test(FormEditor::class, ['form' => $form->fresh()])
        ->assertSet('helperIds', [(string) $this->lena->id])->assertSet('fields.1.helper', true)
        ->set('helperIds', [])->call('save')->assertHasNoErrors();
    expect($form->fresh()->helpers)->toBeEmpty();
});

test('the Teilnehmerliste goes as PDF to the Betreuer and free addresses, logged, and never stored', function () {
    Notification::fake();
    $form = fahrt(['member_signature' => false, 'helper_ids' => [$this->lena->id]]);
    $this->service->open($form, $this->jugendwart);
    $this->service->register($form, $this->jugendwart, answers($form), array_column($form->consents, 'key'), signaturePng(), by: $this->jugendwart);

    // Wrong addresses are refused; without Betreuer and address there is nobody to send to
    Livewire::actingAs($this->jugendwart)->test(FormView::class, ['form' => $form])
        ->set('sendTo', 'kein-mail')->call('sendList')->assertHasErrors('sendTo')
        ->set('sendToHelpers', false)->set('sendTo', '')->call('sendList')->assertHasErrors('sendTo')
        ->set('sendToHelpers', true)->set('sendTo', 'Jugendamt@Example.com; ')->call('sendList')->assertHasNoErrors()
        ->assertSee('Teilnehmerliste verschickt an 2 Empfänger')->assertSee('Zuletzt verschickt');

    Notification::assertSentTo($this->lena, ParticipantListNotification::class, function ($n) {
        $mail = $n->toMail($this->lena);

        return str_starts_with($mail->rawAttachments[0]['data'], '%PDF') && str_ends_with($mail->rawAttachments[0]['name'], '.pdf')
            && $mail->subject === 'Teilnehmerliste: Jahresabschlussfahrt';
    });
    Notification::assertSentOnDemand(ParticipantListNotification::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'jugendamt@example.com');
    expect(ListSend::sole())->sent_by->toBe($this->jugendwart->id)->participants->toBe(1)
        ->recipients->toBe(['Lena Leiter <'.$this->lena->email.'>', 'jugendamt@example.com'])
        ->and(in_array(ParticipantListNotification::class, LogSentMail::SENSITIVE, true))->toBeTrue()
        ->and(DB::table('activity_logs')->where('subject_label', 'like', '%Teilnehmerliste an%')->exists())->toBeTrue();

    // The PDF holds the released fields only
    $html = view('anmeldungen::pdf.participants', ['form' => $form, 'fields' => $form->helperFields(), 'registrations' => $this->service->participants($form), 'helpers' => $form->helpers])->render();
    expect($html)->toContain('Jana Jugendwart')->toContain('Betreuer:')->toContain('Lena Leiter')->not->toContain('Erdnussallergie');

    // Only organisers send; too many addresses are refused
    Livewire::actingAs($this->lena)->test(FormView::class, ['form' => $form])->call('sendList')->assertForbidden();
    expect(fn () => $this->service->sendList($form, $this->jugendwart, false, implode(',', array_map(fn ($i) => "a$i@example.com", range(1, 11)))))
        ->toThrow(ValidationException::class);
});

test('files at the Anmeldung: Betreuer always, participants and their parents only when released', function () {
    $form = fahrt(['member_signature' => false, 'helper_ids' => [$this->lena->id]]);
    $this->service->open($form, $this->jugendwart);

    expect(fn () => $this->service->addFile($form, UploadedFile::fake()->createWithContent('programm.exe', 'MZ'), false, $this->jugendwart))
        ->toThrow(ValidationException::class);
    expect(fn () => $this->service->addFile($form, UploadedFile::fake()->createWithContent('Infomappe.pdf', '%PDF'), false, $this->lena))
        ->toThrow(ValidationException::class);
    // (Livewire's test uploads of a single file lose the original name, so the file goes in through the service)
    $this->service->addFile($form, UploadedFile::fake()->createWithContent('Infomappe.pdf', "%PDF-1.4\n%%EOF"), false, $this->jugendwart);
    Livewire::actingAs($this->jugendwart)->test(FormView::class, ['form' => $form])->assertSee('Infomappe.pdf')->assertSee('nur für Betreuer');
    Livewire::actingAs($this->lena)->test(FormView::class, ['form' => $form])->assertSee('Infomappe.pdf')->call('uploadFile')->assertForbidden();
    $file = FormFile::sole();
    expect($file->filename)->toBe('Infomappe.pdf');
    expect($file->for_participants)->toBeFalse()->and(DB::table('an_files')->value('data'))->toBe(base64_encode("%PDF-1.4\n%%EOF"));

    $this->actingAs($this->lena)->get(route('anmeldungen.file', $file->id))->assertOk();
    $this->actingAs($this->jugendwart)->get(route('anmeldungen.file', $file->id))->assertOk();

    // Paul is registered by his mother; the file is only for Betreuer so far
    $this->service->register($form, $this->paul, answers($form), array_column($form->consents, 'key'), signaturePng(), guardian: $this->mum);
    Auth::guard('guardian')->login($this->mum);
    $this->get(route('anmeldungen.parent-file', $file->id))->assertNotFound();
    Auth::guard('guardian')->logout();

    Livewire::actingAs($this->jugendwart)->test(FormView::class, ['form' => $form])->call('toggleFileForParticipants', $file->id);
    expect($file->fresh()->for_participants)->toBeTrue();

    Auth::guard('guardian')->login($this->mum);
    $this->get(route('anmeldungen.parent-file', $file->id))->assertOk();
    Livewire::test(ParentForm::class, ['child' => $this->paul->id, 'form' => $form->id])->assertSee('Unterlagen')->assertSee('Infomappe.pdf');
    Auth::guard('guardian')->logout();

    // Someone of the audience who isn't registered still doesn't get it
    $this->actingAs($this->other)->get(route('anmeldungen.file', $file->id))->assertForbidden();

    Livewire::actingAs($this->lena)->test(FormView::class, ['form' => $form])->call('deleteFile', $file->id)->assertForbidden();
    Livewire::actingAs($this->jugendwart)->test(FormView::class, ['form' => $form])->call('deleteFile', $file->id);
    expect(FormFile::count())->toBe(0);
});

/** The TOP cards of the start page for $user, as one HTML string */
function topCards(User $user): string
{
    return implode('', app(DashboardRegistry::class)->for($user, DashboardRegistry::TOP));
}

test('the Veranstaltung shows on top of the start page for participants and Betreuer from card_days before the start until the end', function () {
    $form = fahrt(['member_signature' => false, 'helper_ids' => [$this->other->id], 'start_time' => '17:00', 'end_time' => '14:00']);
    expect($form->card_days)->toBe(2)->and(substr($form->start_time, 0, 5))->toBe('17:00');
    $this->service->open($form, $this->jugendwart);
    $this->service->register($form, $this->lena, answers($form), array_column($form->consents, 'key'), signaturePng(), by: $this->lena);

    // Not yet three days before; a draft never shows
    $this->travelTo(Carbon::parse('2027-12-07 20:00', 'Europe/Berlin'));
    expect(topCards($this->lena))->not->toContain('data-current-event');

    $this->travelTo(Carbon::parse('2027-12-08 08:00', 'Europe/Berlin'));
    expect(topCards($this->lena))->toContain('data-current-event="'.$form->id.'"')->toContain('Jahresabschlussfahrt')
        ->toContain('Fr, 10.12.2027, 17:00 Uhr – So, 12.12.2027, 14:00 Uhr')->toContain('noch 2 Tage')->not->toContain('Du bist Betreuer')
        ->and(topCards($this->other))->toContain('Du bist Betreuer')->toContain('Teilnehmerliste')
        // Neither registered nor Betreuer: nothing
        ->and(topCards($this->jugendwart))->not->toContain('data-current-event');
    $this->actingAs($this->lena)->get(route('home'))->assertOk()->assertSee('data-current-event="'.$form->id.'"', false);

    // A tap opens all details: Ort with the route, Zeiten, Betreuer – Betreuer also the list with the Notfallnummern
    Livewire::actingAs($this->lena)->test(FormView::class, ['form' => $form])
        ->assertSee('Navigation starten')->assertSee('destination=Jugendherberge%20Musterstadt', false)->assertSee('17:00 Uhr')->assertSee('Otto Aktiv')
        ->assertDontSee('Namensliste');
    Livewire::actingAs($this->other)->test(FormView::class, ['form' => $form])
        ->assertSee('Namensliste: 1 Teilnehmer')->assertSee('Lena Leiter')->assertSee('0170 1234567');

    // Running until the last day, gone the day after
    $this->travelTo(Carbon::parse('2027-12-10 18:00', 'Europe/Berlin'));
    expect(topCards($this->lena))->toContain('Veranstaltung läuft');
    $this->travelTo(Carbon::parse('2027-12-12 22:00', 'Europe/Berlin'));
    expect(topCards($this->lena))->toContain('data-current-event');
    $this->travelTo(Carbon::parse('2027-12-13 00:30', 'Europe/Berlin'));
    expect(topCards($this->lena))->not->toContain('data-current-event')->and(topCards($this->other))->not->toContain('data-current-event');

    // Withdrawn registrations and drafts don't show
    $this->travelTo(Carbon::parse('2027-12-11 10:00', 'Europe/Berlin'));
    Registration::where('user_id', $this->lena->id)->update(['status' => 'cancelled']);
    expect(topCards($this->lena))->not->toContain('data-current-event');
    $form->forceFill(['status' => 'draft'])->save();
    expect(topCards($this->other))->not->toContain('data-current-event');
});

test('the organiser sets the days before the start and the times; invalid values are refused', function () {
    Livewire::actingAs($this->jugendwart)->test(FormEditor::class)
        ->set('title', 'Kreiszeltlager')->set('startsOn', '2027-07-01')->set('startTime', '09:30')->set('endsOn', '2027-07-04')->set('endTime', '15:00')
        ->set('cardDays', '5')->call('save')->assertHasNoErrors();
    $form = Form::where('title', 'Kreiszeltlager')->sole();
    expect($form->card_days)->toBe(5)->and($form->scheduleLabel())->toBe('Do, 01.07.2027, 09:30 Uhr – So, 04.07.2027, 15:00 Uhr');
    Livewire::actingAs($this->jugendwart)->test(FormEditor::class, ['form' => $form])->assertSet('cardDays', '5')->assertSet('startTime', '09:30');

    expect($this->service->save(['title' => 'A', 'starts_on' => '2027-07-01', 'card_days' => '99'], $this->jugendwart)->card_days)->toBe(30)
        ->and($this->service->save(['title' => 'B', 'starts_on' => '2027-07-01'], $this->jugendwart)->card_days)->toBe(2)
        ->and($this->service->save(['title' => 'C', 'starts_on' => '2027-07-01', 'start_time' => '10:00', 'end_time' => '12:00'], $this->jugendwart)->scheduleLabel())
        ->toBe('Do, 01.07.2027, 10:00 Uhr bis 12:00 Uhr');
    expect(fn () => $this->service->save(['title' => 'D', 'starts_on' => '2027-07-01', 'start_time' => '25:00'], $this->jugendwart))->toThrow(ValidationException::class);
    expect(fn () => $this->service->save(['title' => 'E', 'starts_on' => '2027-07-01', 'start_time' => '14:00', 'end_time' => '13:00'], $this->jugendwart))->toThrow(ValidationException::class);

    // card_days 0: only from the first day
    $same = fahrt(['card_days' => '0']);
    $this->service->open($same, $this->jugendwart);
    $this->service->register($same, $this->lena, answers($same), array_column($same->consents, 'key'), signaturePng(), by: $this->lena);
    $this->travelTo(Carbon::parse('2027-12-09 20:00', 'Europe/Berlin'));
    expect(topCards($this->lena))->not->toContain('data-current-event');
    $this->travelTo(Carbon::parse('2027-12-10 07:00', 'Europe/Berlin'));
    expect(topCards($this->lena))->toContain('data-current-event')->toContain('Veranstaltung läuft');
});

test('parents see the Veranstaltung of their registered child on top of the Eltern-Bereich', function () {
    $form = fahrt(['member_signature' => false]);
    $this->service->open($form, $this->jugendwart);
    $this->service->register($form, $this->paul, answers($form), array_column($form->consents, 'key'), signaturePng(), guardian: $this->mum);
    $this->service->addFile($form, UploadedFile::fake()->createWithContent('Packliste.pdf', "%PDF-1.4\n%%EOF"), true, $this->jugendwart);
    $this->service->addFile($form, UploadedFile::fake()->createWithContent('Notfallplan.pdf', "%PDF-1.4\n%%EOF"), false, $this->jugendwart);
    Auth::guard('guardian')->login($this->mum);

    $this->get(route('parents.child', $this->paul))->assertOk()->assertDontSee('data-current-event', false);

    $this->travelTo(Carbon::parse('2027-12-09 18:00', 'Europe/Berlin'));
    $this->get(route('parents.child', $this->paul))->assertOk()->assertSee('data-current-event="'.$form->id.'"', false);
    Livewire::test(ParentEvent::class, ['childId' => $this->paul->id])
        ->assertSee('Jahresabschlussfahrt')->assertSee('Paul Pumpe ist angemeldet')->assertSee('Navigation starten')
        ->assertSee('Packliste.pdf')->assertDontSee('Notfallplan.pdf')->assertDontSee('0170 1234567');

    // Another child's parent gets nothing
    Auth::guard('guardian')->logout();
    $lisa = User::factory()->create(['name' => 'Lisa Löschzug', 'email' => null]);
    $lisa->groups()->attach($this->jf);
    Auth::guard('guardian')->login(Guardian::create(['user_id' => $lisa->id, 'name' => 'Lutz Löschzug', 'email' => 'lutz@example.com']));
    Livewire::test(ParentEvent::class, ['childId' => $this->paul->id])->assertNotFound();
    $this->get(route('parents.child', $lisa))->assertOk()->assertDontSee('data-current-event', false);
});

test('a child sees its Anmeldungen with the state – also without module access – and cannot withdraw what the parents signed', function () {
    $this->jf->update(['excluded_modules' => ['anmeldungen']]);
    Cache::flush();
    $form = fahrt(['member_signature' => false]);
    $this->service->open($form, $this->jugendwart);
    $draft = fahrt(['title' => 'Zeltlager im Entwurf']);

    $this->actingAs($this->paul)->get(route('anmeldungen.index'))->assertOk()
        ->assertSee('Jahresabschlussfahrt')->assertSee('Noch nicht angemeldet')->assertDontSee('Zeltlager im Entwurf');
    $this->actingAs($this->paul)->get(route('anmeldungen.show', $form))->assertOk()
        ->assertSee('Noch nicht angemeldet')->assertSee('Die Anmeldung machen deine Erziehungsberechtigten');
    $this->actingAs($this->paul)->get(route('anmeldungen.show', $draft))->assertNotFound();
    // Organiser pages stay closed, and a Kamerad without access and without parents stays out
    $this->actingAs($this->paul)->get(route('anmeldungen.create'))->assertForbidden();
    $this->actingAs($this->lena)->get(route('anmeldungen.index'))->assertForbidden();

    $registration = $this->service->register($form, $this->paul, answers($form), array_column($form->consents, 'key'), signaturePng(), guardian: $this->mum);
    Livewire::actingAs($this->paul)->test(FormList::class)->assertSee('Von deinen Eltern angemeldet');
    Livewire::actingAs($this->paul)->test(RegistrationForm::class, ['formId' => $form->id])
        ->assertSee('Von deinen Eltern angemeldet')->assertDontSee('Abmelden')
        ->call('withdraw')->assertForbidden();
    expect($registration->fresh()->status)->toBe('registered');

    $this->service->cancel($registration, 'Petra Pumpe');
    Livewire::actingAs($this->paul)->test(FormList::class)->assertSee('Abgemeldet');

    // After the end the Anmeldung leaves the list
    $this->travelTo(Carbon::parse('2027-12-13 12:00', 'Europe/Berlin'));
    Livewire::actingAs($this->paul)->test(FormList::class)->assertDontSee('Jahresabschlussfahrt');
});

test('the Anmeldung shows in the Kalender of the child and of the Kameraden of the audience with their state', function () {
    Module::where('key', 'kalender')->update(['is_active' => true, 'auto_assign' => true]);
    Cache::flush();
    $form = fahrt(['member_signature' => false, 'start_time' => '17:00']);
    fahrt(['title' => 'Zeltlager im Entwurf']);
    $calendar = fn (User $user, string $type = '') => Livewire::actingAs($user)->test(CalendarView::class)
        ->set('date', '2027-12-01')->set('view', 'liste')->set('type', $type);

    // Not open yet: nobody sees it
    $calendar($this->paul)->assertDontSee('Jahresabschlussfahrt');

    $this->service->open($form, $this->jugendwart);
    $calendar($this->paul)->assertSee('Jahresabschlussfahrt')->assertSee('Noch nicht angemeldet')->assertSee('17:00')
        ->assertSee(route('anmeldungen.show', $form), false)->assertDontSee('Zeltlager im Entwurf');
    $calendar($this->lena)->assertSee('Jahresabschlussfahrt')->assertSee('Noch nicht angemeldet');
    $calendar($this->jugendwart)->assertSee('Jahresabschlussfahrt');
    $calendar($this->other)->assertDontSee('Jahresabschlussfahrt');

    $this->service->register($form, $this->paul, answers($form), array_column($form->consents, 'key'), signaturePng(), guardian: $this->mum);
    $this->service->register($form, $this->lena, answers($form), array_column($form->consents, 'key'), signaturePng(), by: $this->lena);
    $calendar($this->paul)->assertSee('Von deinen Eltern angemeldet');
    $calendar($this->lena)->assertSee('Angemeldet')->assertDontSee('Von deinen Eltern angemeldet')->assertDontSee('Noch nicht angemeldet');
    // A multi-day Anmeldung is on each of its days, in the month too
    Livewire::actingAs($this->paul)->test(CalendarView::class)->set('date', '2027-12-01')->set('view', 'monat')
        ->assertSeeInOrder(['Jahresabschlussfahrt', 'Jahresabschlussfahrt', 'Jahresabschlussfahrt']);

    // A Terminart filter or a switched-off Anmeldungen module hides it
    $calendar($this->paul, 'uebung')->assertDontSee('Jahresabschlussfahrt');
    Module::where('key', 'anmeldungen')->update(['is_active' => false]);
    Cache::flush();
    $calendar($this->paul)->assertDontSee('Jahresabschlussfahrt');
});

test('an Anmeldung has its own page in the Eltern-Bereich, only for the own child and forms meant for it', function () {
    $form = fahrt(['member_signature' => false]);
    $this->service->open($form, $this->jugendwart);
    $draft = fahrt(['title' => 'Zeltlager im Entwurf']);
    $foreign = fahrt(['title' => 'Kameradschaftsabend', 'group_ids' => [Group::create(['name' => 'Aktive'])->id]]);
    $this->service->open($foreign, $this->jugendwart);
    $page = route('anmeldungen.parent-form', [$this->paul, $form]);

    // Guests go to the login, Kameraden without children get nothing
    $this->get($page)->assertRedirect(route('auth.magic-link.form'));
    $this->actingAs($this->lena)->get($page)->assertNotFound();
    Auth::guard('web')->logout();

    Auth::guard('guardian')->login($this->mum);
    // The list only links to the page; the form itself is there, with the way back to the child
    $this->get(route('parents.child', $this->paul))->assertOk()->assertSee($page)->assertSee('Noch nicht angemeldet')->assertDontSee('Verbindlich anmelden');
    $this->get($page)->assertOk()->assertSee('Verbindlich anmelden')->assertSee('Unterschrift Erziehungsberechtigte')
        ->assertSee(route('parents.child', $this->paul))->assertSee('Zurück zu Paul Pumpe')
        ->assertSee('Gesundheitsangaben werden verschlüsselt gespeichert und am 26.12.2027 gelöscht');
    $this->get(route('anmeldungen.parent-form', [$this->paul, $draft]))->assertNotFound();
    $this->get(route('anmeldungen.parent-form', [$this->paul, $foreign]))->assertNotFound();
    $this->get(route('anmeldungen.parent-form', [$this->lena, $form]))->assertNotFound();

    // What is missing is also said next to the button
    Livewire::test(RegistrationForm::class, ['formId' => $form->id, 'childId' => $this->paul->id])->call('submit')
        ->assertSee('Bitte die rot markierten Angaben ergänzen');

    Module::where('key', 'anmeldungen')->update(['is_active' => false]);
    Cache::flush();
    $this->get($page)->assertNotFound();
});

test('a parent who is a Kamerad too opens the page of the child\'s Anmeldung', function () {
    $form = fahrt();
    $this->service->open($form, $this->jugendwart);
    Guardian::create(['user_id' => $this->paul->id, 'name' => 'Otto Aktiv', 'email' => $this->other->email]);

    $this->actingAs($this->other)->get(route('anmeldungen.parent-form', [$this->paul, $form]))->assertOk()->assertSee('Verbindlich anmelden');
});

test('the Eltern-Bereich lists Anmeldungen with their state until the event is over', function () {
    $form = fahrt(['member_signature' => false]);
    $this->service->open($form, $this->jugendwart);
    Auth::guard('guardian')->login($this->mum);
    $list = fn () => Livewire::test(ParentForms::class, ['childId' => $this->paul->id]);
    $open = fn () => Livewire::test(ParentOpenForms::class, ['childId' => $this->paul->id]);

    // While it can still be made it is in "Zu erledigen", not in the list as well
    $open()->assertSee('Jahresabschlussfahrt')->assertSee('Anmeldeschluss');
    $list()->assertDontSee('Jahresabschlussfahrt');
    // With no place left there is nothing to do
    $form->update(['max_participants' => 0]);
    expect($this->service->awaitingFor($this->paul))->toBeEmpty()->and($this->service->settledFor($this->paul)->modelKeys())->toBe([$form->id]);
    $form->update(['max_participants' => null]);

    // After the Anmeldeschluss it stays visible, but says so; after the last day it is gone though nobody closed it
    $this->travelTo(Carbon::parse('2027-11-21 12:00', 'Europe/Berlin'));
    $list()->assertSee('Jahresabschlussfahrt')->assertSee('Nicht angemeldet');
    $open()->assertDontSee('Jahresabschlussfahrt');
    $this->travelTo(Carbon::parse('2027-12-13 08:00', 'Europe/Berlin'));
    $list()->assertDontSee('Jahresabschlussfahrt');
    $this->get(route('parents.child', $this->paul))->assertOk()->assertDontSee('Jahresabschlussfahrt');

    $this->travelTo(Carbon::parse('2027-11-10 12:00', 'Europe/Berlin'));
    $this->service->register($form, $this->paul, answers($form), array_column($form->consents, 'key'), signaturePng(), guardian: $this->mum);
    $list()->assertSee('Angemeldet')->assertDontSee('Von deinen Eltern angemeldet');
});

test('parents answer "Kommt nicht" without the form; reminders stop, the organiser sees it and it can be changed', function () {
    $form = fahrt(['member_signature' => false, 'max_participants' => 1]);
    $this->service->open($form, $this->jugendwart);
    Auth::guard('guardian')->login($this->mum);

    Livewire::test(ParentOpenForms::class, ['childId' => $this->paul->id])->assertSee('Kommt nicht')
        ->call('decline', $form->id)->assertHasNoErrors()->assertDispatched(ParentRegistry::CHANGED)->assertDontSee('Jahresabschlussfahrt');
    $r = Registration::sole();
    expect($r)->status->toBe('declined')->guardian_id->toBe($this->mum->id)->signer_name->toBe('Petra Pumpe')->signature->toBeNull()
        ->and($this->service->awaitingFor($this->paul))->toBeEmpty()
        ->and($this->service->participants($form))->toBeEmpty()
        ->and($form->isFull())->toBeFalse()
        ->and(ActivityLog::where('subject_type', Registration::class)->sole()->subject_label)->toContain('Kommt nicht: Paul Pumpe');
    Livewire::test(ParentForms::class, ['childId' => $this->paul->id])->assertSee('Jahresabschlussfahrt')->assertSee('Kommt nicht');

    // A second tap (or the other parent) changes nothing
    $this->service->decline($form, $this->paul, $this->mum);
    expect(Registration::count())->toBe(1);

    Notification::fake();
    $this->service->remind($form, $this->jugendwart);
    Notification::assertNothingSentTo($this->mum);
    Livewire::actingAs($this->jugendwart)->test(FormView::class, ['form' => $form])
        ->assertSee('0 von 1 angemeldet, 1 kommt nicht')->assertSee('angegeben von Petra Pumpe');

    // Changed their mind: the page offers the form again
    Auth::guard('web')->logout();
    Auth::guard('guardian')->login($this->mum);
    $page = Livewire::test(RegistrationForm::class, ['formId' => $form->id, 'childId' => $this->paul->id])
        ->assertSee('Paul Pumpe kommt nicht mit')->assertDontSee('Verbindlich anmelden')
        ->set('editing', true)->assertSee('Verbindlich anmelden')
        ->set('answers', answers($form))->set('consents', array_fill_keys(array_column($form->consents, 'key'), true))
        ->set('signature', signaturePng())->call('submit')->assertHasNoErrors()->assertSee('Paul Pumpe ist angemeldet');
    expect($r->fresh())->status->toBe('registered')->signature->not->toBeNull();

    // Who is registered withdraws instead, so a stale page can't throw the registration away
    $page->call('decline')->assertHasErrors('form');
    expect($r->fresh()->status)->toBe('registered');
});

test('a Kamerad answers "Ich komme nicht"; only the right people and only until the deadline', function () {
    $form = fahrt(['member_signature' => false]);
    $this->service->open($form, $this->jugendwart);
    $card = fn () => implode(' ', array_map(strval(...), app(DashboardRegistry::class)->for($this->lena->fresh())));
    expect($card())->toContain('Anmeldung offen: Jahresabschlussfahrt');

    Livewire::actingAs($this->lena)->test(RegistrationForm::class, ['formId' => $form->id])->assertSee('Ich komme nicht')
        ->call('decline')->assertHasNoErrors()->assertSee('Du kommst nicht mit')->assertSee('Doch anmelden');
    expect(Registration::sole())->status->toBe('declined')->submitted_by->toBe($this->lena->id)
        ->and($card())->not->toContain('Anmeldung offen: Jahresabschlussfahrt');
    Livewire::actingAs($this->lena)->test(FormList::class)->assertSee('Kommt nicht');

    // Not for a child whose parents answer, not by a stranger's parent, not outside the audience
    expect(fn () => $this->service->decline($form, $this->paul, by: $this->paul))->toThrow(ValidationException::class);
    expect(fn () => $this->service->decline($form, $this->jugendwart, $this->mum))->toThrow(ValidationException::class);
    expect(fn () => $this->service->decline($form, $this->other, by: $this->other))->toThrow(ValidationException::class);
    $draft = fahrt(['title' => 'Entwurf']);
    Auth::guard('web')->logout();
    Auth::guard('guardian')->login($this->mum);
    Livewire::test(ParentOpenForms::class, ['childId' => $this->paul->id])->call('decline', $draft->id)->assertNotFound();

    $this->travelTo(Carbon::parse('2027-11-21 12:00', 'Europe/Berlin'));
    Livewire::test(ParentOpenForms::class, ['childId' => $this->paul->id])->call('decline', $form->id)->assertHasErrors('form');
    expect(Registration::count())->toBe(1);
});

test('two registrations at the same moment do not share the last place', function () {
    $form = fahrt(['member_signature' => false, 'max_participants' => 1]);
    $this->service->open($form, $this->jugendwart);

    // Someone else takes the place after the first look, while this registration waits for the lock
    $taken = false;
    DB::listen(function ($query) use (&$taken, $form) {
        if (! $taken && str_contains($query->sql, 'an_forms') && str_contains($query->sql, 'for update')) {
            $taken = true;
            Registration::create(['form_id' => $form->id, 'user_id' => $this->jugendwart->id, 'status' => 'registered', 'answers' => [], 'consents' => [], 'signer_name' => 'Jana Strahlrohr', 'signed_at' => now()]);
        }
    });
    expect(fn () => $this->service->register($form, $this->lena, answers($form), array_column($form->consents, 'key'), signaturePng(), by: $this->lena))
        ->toThrow(ValidationException::class, 'Alle Plätze sind vergeben.');
    expect($taken)->toBeTrue()->and(Registration::where('user_id', $this->lena->id)->exists())->toBeFalse();
});
