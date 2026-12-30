<?php

use App\Filament\Pages\EditMailTemplatePage;
use App\Filament\Pages\MailTemplatesPage;
use App\Models\ActivityLog;
use App\Models\Guardian;
use App\Models\MailTemplate;
use App\Models\Module;
use App\Models\User;
use App\Notifications\InvitationNotification;
use App\Services\MailTemplateRegistry;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Anmeldungen\src\Models\Form;
use Modules\Anmeldungen\src\Notifications\GuardianFormNotification;
use Modules\Fahrzeugbuchung\src\Notifications\BookingEndReminderNotification;
use Modules\Kalender\src\Models\Event;
use Modules\Kalender\src\Notifications\GuardianCopyNotification;
use Modules\Kalender\src\Notifications\RsvpReminderNotification;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    foreach (['fahrzeugbuchung', 'kalender', 'anmeldungen'] as $key) {
        Module::updateOrCreate(['key' => $key], ['name' => $key, 'is_active' => true]);
    }
    $this->admin = User::factory()->admin()->create();
    $this->member = User::factory()->create(['name' => 'Hanna Hydrant']);
    $this->invitation = fn () => (new InvitationNotification('https://example.com/anmelden/geheim', Carbon::parse('2027-03-14 18:30', 'UTC'), 'Bernd Blaulicht'))->toMail($this->member);
    $this->event = fn (?string $deadline = null) => (new Event)->forceFill([
        'id' => 7, 'title' => 'Übungsdienst', 'all_day' => false, 'rsvp' => true, 'rsvp_deadline' => $deadline,
        'starts_at' => Carbon::parse('2027-03-16 18:00', 'UTC'), 'ends_at' => Carbon::parse('2027-03-16 20:00', 'UTC'),
    ]);
});

test('only admins see the mail texts, and the old address leads there', function () {
    $this->actingAs($this->member)->get('/admin/e-mail-texte')->assertForbidden();
    $this->get('/admin/e-mail-texte/'.InvitationNotification::TEMPLATE)->assertForbidden();

    $this->actingAs($this->admin)->get('/admin/e-mail-texte')->assertOk()->assertSee('Einladung neuer Kameraden')->assertSee('Rückmeldung fehlt');
    $this->get('/admin/fahrzeugbuchung/e-mail-texte')->assertRedirect('/admin/e-mail-texte');
    $this->get('/admin/e-mail-texte/gibt-es-nicht')->assertNotFound();
});

test('mails of a module that is switched off are not offered', function () {
    Module::where('key', 'anmeldungen')->first()->update(['is_active' => false]);
    $this->actingAs($this->admin);

    Livewire::test(MailTemplatesPage::class)->assertSee('Einladung neuer Kameraden')->assertDontSee('Neue Anmeldung für Eltern');
    $this->get('/admin/e-mail-texte/'.GuardianFormNotification::TEMPLATE)->assertNotFound();
});

test('looking at the texts stores nothing, saving stores the change and logs it', function () {
    $this->actingAs($this->admin);
    $this->get('/admin/e-mail-texte')->assertOk();
    $page = Livewire::test(EditMailTemplatePage::class, ['key' => InvitationNotification::TEMPLATE]);
    $page->call('save')->assertHasNoErrors();
    expect(MailTemplate::count())->toBe(0);

    $page->set('data.subject', 'Komm zu {wehr}')->call('save')->assertHasNoErrors();
    expect(MailTemplate::sole())->subject->toBe('Komm zu {wehr}')->name->toBe('Einladung neuer Kameraden')
        ->and(($this->invitation)()->subject)->toStartWith('Komm zu ')
        ->and(ActivityLog::where('subject_type', MailTemplate::class)->where('event', 'created')->exists())->toBeTrue();
    Livewire::test(MailTemplatesPage::class)->assertSee('Angepasst')->assertSee('Komm zu {wehr}');

    $page->callAction('reset')->assertSet('data.subject', 'Willkommen bei {wehr} – deine Einladung');
    expect(MailTemplate::count())->toBe(0);
});

test('the preview follows the typing with sample data before anything is saved', function () {
    $this->actingAs($this->admin);

    Livewire::test(EditMailTemplatePage::class, ['key' => RsvpReminderNotification::TEMPLATE])
        ->assertSee('Rückmeldung fehlt: Übungsdienst')
        ->assertSee('In der Glocke und als Push')
        ->set('data.subject', 'Kommst du zu {termin}?')
        ->set('data.body', 'Sag <script>alert(1)</script> Bescheid, {name}.')
        ->assertSee('Kommst du zu Übungsdienst?')
        ->assertSee('Bescheid, Hanna Hydrant.')
        ->assertViewHas('html', fn (string $html) => ! str_contains($html, '<script>'));
    expect(MailTemplate::count())->toBe(0);
});

test('an unknown placeholder and an empty required button are refused', function () {
    $this->actingAs($this->admin);

    Livewire::test(EditMailTemplatePage::class, ['key' => InvitationNotification::TEMPLATE])
        ->set('data.body', 'Hallo {nahme}')
        ->set('data.action_label', '')
        ->call('save')
        ->assertHasErrors(['data.body', 'data.action_label'])
        ->assertSee('Diesen Platzhalter gibt es hier nicht: {nahme}');
    expect(MailTemplate::count())->toBe(0);

    Livewire::test(EditMailTemplatePage::class, ['key' => BookingEndReminderNotification::TEMPLATE])
        ->set('data.action_label', '')->call('save')->assertHasNoErrors();
});

test('the Einladung keeps its link and expiry whatever the admin writes', function () {
    $mail = ($this->invitation)();
    expect($mail->introLines[0])->toBe('Bernd Blaulicht lädt dich zu openwehr ein – Termine, Mitteilungen, deine Personalakte und mehr, auf dem Handy und ohne Passwort.')
        ->and($mail->actionText)->toBe('Jetzt anmelden');

    MailTemplate::store(InvitationNotification::TEMPLATE, ['body' => 'Moin {name}!']);
    $mail = ($this->invitation)();
    expect($mail->introLines)->toBe(['Moin Hanna Hydrant!'])
        ->and($mail->actionUrl)->toBe('https://example.com/anmelden/geheim')
        ->and($mail->outroLines)->toBe(['Der Link gilt bis 14.03.2027 19:30 Uhr und nur einmal. Danach meldest du dich jederzeit mit deiner E-Mail-Adresse an.']);
});

test('the Rückmeldung reminder with and without a deadline, in the bell and as the copy for parents', function () {
    $mail = (new RsvpReminderNotification(($this->event)()))->toMail($this->member);
    expect($mail->introLines[0])->toBe('für **Übungsdienst** ('.($this->event)()->timeLabel().') fehlt noch deine Rückmeldung.');

    $notification = new RsvpReminderNotification(($this->event)('2027-03-14 17:00:00'));
    expect($notification->toMail($this->member)->introLines[0])->toEndWith('deine Rückmeldung, bitte bis 14.03.2027 18:00 Uhr.');

    MailTemplate::store(RsvpReminderNotification::TEMPLATE, ['body' => 'Kommst du zu **{termin}**?']);
    expect($notification->toDatabase($this->member)['body'])->toBe('Kommst du zu Übungsdienst?');
    $guardian = (new Guardian)->forceFill(['id' => 3, 'name' => 'Petra Hydrant', 'email' => 'petra@example.com']);
    expect((new GuardianCopyNotification($notification, $this->member, ($this->event)()))->toMail($guardian)->introLines)->toContain('Kommst du zu **Übungsdienst**?');
});

test('the Anmeldung mail for parents, without date and deadline and as a reminder', function () {
    $guardian = (new Guardian)->forceFill(['id' => 3, 'name' => 'Petra Hydrant', 'email' => 'petra@example.com']);
    $form = (new Form)->forceFill(['id' => 5, 'title' => 'Zeltlager']);

    $mail = (new GuardianFormNotification($form, $this->member))->toMail($guardian);
    expect($mail->subject)->toBe('Anmeldung: Zeltlager – Hanna Hydrant')
        ->and($mail->introLines[0])->toBe('für **Hanna Hydrant** ist die Anmeldung zu **Zeltlager** offen.')
        ->and($mail->introLines[1])->toEndWith('genügt dort ein Tipp auf „Kommt nicht“.')
        ->and($mail->outroLines)->toBe(['Anmeldung im Eltern-Bereich mit dieser E-Mail-Adresse.']);

    $form->forceFill(['starts_on' => '2027-07-09', 'ends_on' => '2027-07-11', 'deadline' => Carbon::parse('2027-06-01 18:00', 'UTC')]);
    $mail = (new GuardianFormNotification($form, $this->member, true))->toMail($guardian);
    expect($mail->subject)->toBe('Erinnerung: Anmeldung Zeltlager – Hanna Hydrant')
        ->and($mail->introLines[0])->toBe('für **Hanna Hydrant** ist die Anmeldung zu **Zeltlager** (Fr, 09.07. – So, 11.07.2027) offen – bisher fehlt sie noch.')
        ->and($mail->introLines[1])->toEndWith('„Kommt nicht“. Anmeldeschluss: 01.06.2027 20:00 Uhr.');
});

test('a value that looks like a placeholder is not replaced again', function () {
    MailTemplate::store(InvitationNotification::TEMPLATE, ['body' => '{absender} lädt dich ein.']);
    $mail = MailTemplate::for(InvitationNotification::TEMPLATE)->toMailMessage(['absender' => '{name}', 'name' => 'Hanna']);

    expect($mail->introLines[0])->toBe('{name} lädt dich ein.');
});

test('every default text and fixed line uses only known placeholders, and every placeholder has a sample', function () {
    foreach (app(MailTemplateRegistry::class)->available() as $key => $t) {
        foreach ([...array_values($t['defaults']), ...$t['fixed']] as $text) {
            expect(MailTemplate::unknownPlaceholders($key, $text))->toBe([]);
        }
        expect($t['sample'])->not->toContain('');
    }
    expect(app(MailTemplateRegistry::class)->available())->toHaveCount(5);
});

test('the migration drops untouched copies and texts set back to the default, own texts stay', function () {
    $defaults = app(MailTemplateRegistry::class)->get(BookingEndReminderNotification::TEMPLATE)['defaults'];
    $run = function (array $texts, bool $edited) use ($defaults) {
        DB::table('mail_templates')->delete();
        DB::table('mail_templates')->insert([...$defaults, ...$texts, 'key' => BookingEndReminderNotification::TEMPLATE, 'name' => 'Erinnerung',
            'created_at' => now()->subDay(), 'updated_at' => $edited ? now() : now()->subDay()]);
        (require database_path('migrations/2027_02_04_000000_keep_only_changed_mail_templates.php'))->up();

        return DB::table('mail_templates')->value('subject');
    };

    expect($run(['subject' => 'Alter Standard'], false))->toBeNull()
        ->and($run([], true))->toBeNull()
        ->and($run(['subject' => 'Eigener Betreff'], true))->toBe('Eigener Betreff');
});

test('single line breaks of a typed paragraph stay in the mail', function () {
    $texts = MailTemplate::for('invitation')->only(MailTemplate::TEXTS);
    MailTemplate::store('invitation', [...$texts, 'body' => "Bring bitte mit:\nHelm <b>neu</b>\nHandschuhe"]);

    $html = (string) MailTemplate::for('invitation')->toMailMessage(['name' => 'Hanna'], 'https://example.com')->render();

    expect($html)->toMatch('/Bring bitte mit:<br\s*\/?>\s*Helm/')->toContain('&lt;b&gt;neu&lt;/b&gt;')->not->toContain('<b>neu</b>');
});
