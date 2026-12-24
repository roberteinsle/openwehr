<?php

use App\Filament\Pages\YouthAccessPage;
use App\Listeners\LogSentMail;
use App\Models\AccessCode;
use App\Models\AccessRequest;
use App\Models\Group;
use App\Models\Guardian;
use App\Models\MemberFunction;
use App\Models\Module;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\AccessAddressTakenNotification;
use App\Notifications\AccessConfirmNotification;
use App\Notifications\AccessRequestedNotification;
use App\Notifications\ChildAccessGuardianNotification;
use App\Services\YouthAccess;
use App\Support\SupportContact;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();
    $this->youth = Group::create(['name' => 'Jugendfeuerwehr', 'is_youth' => true]);
    $this->finn = User::factory()->create(['name' => 'Finn Fackel', 'email' => null, 'last_login_at' => null]);
    $this->finn->groups()->attach($this->youth);
    $this->admin = User::factory()->create(['name' => 'Hanna Hydrant', 'is_admin' => true]);
    $this->access = app(YouthAccess::class);
});

function youthCode(User $child, string $kind = AccessCode::CHILD): string
{
    return app(YouthAccess::class)->codeFor($child, $kind)->token;
}

function enterAddress(string $code, string $email, array $more = [])
{
    return test()->from(route('youth-access.show', $code))
        ->post(route('youth-access.store', $code), ['email' => $email, 'email_confirmation' => $email, 'consent' => '1', ...$more]);
}

/** The token in the last link mailed to this address */
function confirmToken(string $email): string
{
    $token = null;
    Notification::assertSentOnDemand(AccessConfirmNotification::class, function (AccessConfirmNotification $n, array $channels, AnonymousNotifiable $to) use ($email, &$token) {
        if ($to->routes['mail'] === $email) {
            $token = basename((string) parse_url($n->toMail($to)->actionUrl, PHP_URL_PATH));
        }

        return true;
    });

    return (string) $token;
}

test('a child scans, enters the address and signs in with the link from the mail', function () {
    $code = youthCode($this->finn);
    $this->get(route('youth-access.show', $code))->assertOk()->assertSee('Hallo Finn F.!')->assertDontSee('Fackel');

    enterAddress($code, ' Finn@Example.com ')->assertRedirect(route('youth-access.show', $code))->assertSessionHasNoErrors();
    expect($this->finn->fresh()->email)->toBeNull();

    $token = confirmToken('finn@example.com');
    // Opening the link alone (mail scanner) does nothing
    $this->get(route('youth-access.confirm', $token))->assertOk()->assertSee('finn@example.com');
    expect($this->finn->fresh()->email)->toBeNull();

    $this->post(route('youth-access.consume', $token))->assertRedirect(route('welcome'));
    expect($this->finn->fresh())->email->toBe('finn@example.com')->last_login_at->not->toBeNull()
        ->and(Auth::guard('web')->id())->toBe($this->finn->id);

    // Used once; and from now on the paper can't change the login any more
    $this->post(route('youth-access.consume', $token))->assertStatus(422);
    $this->get(route('youth-access.show', $code))->assertOk()->assertSee('schon eingerichtet');
    enterAddress($code, 'dieb@example.com')->assertSessionHasErrors('email');
    expect($this->finn->fresh()->email)->toBe('finn@example.com');
});

test('after a typo the same code is scanned again and the wrong link stops working', function () {
    $code = youthCode($this->finn);
    enterAddress($code, 'fin@example.com');
    $wrong = confirmToken('fin@example.com');
    enterAddress($code, 'finn@example.com')->assertSessionHasNoErrors();

    $this->post(route('youth-access.consume', $wrong))->assertStatus(422);
    expect($this->finn->fresh()->email)->toBeNull();
    $this->post(route('youth-access.consume', confirmToken('finn@example.com')))->assertRedirect();
    expect($this->finn->fresh()->email)->toBe('finn@example.com');
});

test('an address an admin typed in wrongly is replaced as long as the child never signed in', function () {
    $this->finn->update(['email' => 'falsch@example.com']);
    enterAddress(youthCode($this->finn), 'finn@example.com')->assertSessionHasNoErrors();
    $this->post(route('youth-access.consume', confirmToken('finn@example.com')))->assertRedirect();
    expect($this->finn->fresh()->email)->toBe('finn@example.com');
});

test('the admins get a mail for every address, with the one it replaces', function () {
    $left = User::factory()->create(['is_admin' => true, 'is_active' => false]);
    $code = youthCode($this->finn);
    enterAddress($code, 'fin@example.com');
    enterAddress($code, 'finn@example.com');

    Notification::assertSentToTimes($this->admin, AccessRequestedNotification::class, 2);
    Notification::assertNotSentTo($left, AccessRequestedNotification::class);
    $texts = Notification::sent($this->admin, AccessRequestedNotification::class)->map(fn ($n) => implode(' ', $n->toMail($this->admin)->introLines));
    expect($texts[1])->toContain('Finn Fackel')->toContain('finn@example.com')->toContain('fin@example.com');
    expect(Notification::sent($this->admin, AccessRequestedNotification::class)[1]->toDatabase($this->admin)['url'])->toEndWith('/admin/kameraden/zugang-jugend');
});

test('mother and father both sign up with the parents\' code, up to four', function () {
    $code = youthCode($this->finn, AccessCode::PARENT);
    $this->get(route('youth-access.show', $code))->assertOk()->assertSee('Eltern-Zugang für Finn F.');
    enterAddress($code, 'petra@example.com', ['name' => ''])->assertSessionHasErrors('name');

    enterAddress($code, 'petra@example.com', ['name' => 'Petra Fackel'])->assertSessionHasNoErrors();
    enterAddress($code, 'frank@example.com', ['name' => 'Frank Fackel'])->assertSessionHasNoErrors();
    $this->post(route('youth-access.consume', confirmToken('petra@example.com')))->assertRedirect(route('parents.index'));
    expect(Auth::guard('guardian')->user()->name)->toBe('Petra Fackel')->and(Auth::guard('web')->check())->toBeFalse();
    $this->post(route('youth-access.consume', confirmToken('frank@example.com')))->assertRedirect(route('parents.index'));

    // Scanned again with a known address: a login, no second row
    enterAddress($code, 'Petra@example.com', ['name' => 'Petra Fackel']);
    $this->post(route('youth-access.consume', confirmToken('petra@example.com')))->assertRedirect(route('parents.index'));
    expect($this->finn->guardians()->count())->toBe(2)->and($this->finn->fresh()->email)->toBeNull();

    foreach (['a', 'b'] as $n) {
        Guardian::create(['user_id' => $this->finn->id, 'name' => $n, 'email' => $n.'@example.com']);
    }
    enterAddress($code, 'fremd@example.com', ['name' => 'Fremd'])->assertSessionHasErrors('email');
});

test('the limit of four parents also holds when the links are opened late', function () {
    $code = youthCode($this->finn, AccessCode::PARENT);
    enterAddress($code, 'petra@example.com', ['name' => 'Petra Fackel']);
    foreach (range(1, 4) as $n) {
        Guardian::create(['user_id' => $this->finn->id, 'name' => 'Elternteil '.$n, 'email' => 'e'.$n.'@example.com']);
    }
    $this->post(route('youth-access.consume', confirmToken('petra@example.com')))->assertStatus(422);
    expect($this->finn->guardians()->count())->toBe(4);
});

test('a Kamerad who is a parent is added, but the link is no login to the own account', function () {
    $member = User::factory()->create(['email' => 'bernd@example.com', 'is_admin' => true]);
    enterAddress(youthCode($this->finn, AccessCode::PARENT), 'bernd@example.com', ['name' => 'Bernd Blaulicht']);
    $this->post(route('youth-access.consume', confirmToken('bernd@example.com')))->assertOk()->assertSee('als Elternteil eingetragen');
    expect(Auth::guard('web')->check())->toBeFalse()->and(Auth::guard('guardian')->check())->toBeFalse()
        ->and($this->finn->guardians()->sole()->email)->toBe('bernd@example.com')->and($member->fresh()->last_login_at?->isToday() ?? false)->toBeFalse();
});

test('a taken address gets an explanation instead of a link, the page answers as always', function (string $kind, string $email) {
    User::factory()->create(['email' => 'bernd@example.com']);
    Guardian::create(['user_id' => $this->finn->id, 'name' => 'Petra Fackel', 'email' => 'Petra@example.com']);
    $lena = User::factory()->create(['name' => 'Lena Leiter', 'email' => 'lena@example.com']);
    $lena->groups()->attach($this->youth);

    $code = youthCode($this->finn, $kind);
    enterAddress($code, $email, ['name' => 'Wer Auch'])->assertRedirect(route('youth-access.show', $code))->assertSessionHasNoErrors()->assertSessionHas('youth_access_sent');
    Notification::assertSentOnDemand(AccessAddressTakenNotification::class);
    Notification::assertSentOnDemandTimes(AccessConfirmNotification::class, 0);
    expect(AccessRequest::sole()->token_hash)->toBeNull();
})->with([
    'child with the login of a Kamerad' => [AccessCode::CHILD, 'bernd@example.com'],
    'child with the address of a parent' => [AccessCode::CHILD, 'petra@example.com'],
    'parent with the login of a child' => [AccessCode::PARENT, 'lena@example.com'],
]);

test('an address taken between mail and click is refused', function () {
    enterAddress(youthCode($this->finn), 'finn@example.com');
    User::factory()->create(['email' => 'finn@example.com']);
    $this->post(route('youth-access.consume', confirmToken('finn@example.com')))->assertStatus(422);
    expect($this->finn->fresh()->email)->toBeNull()->and(AccessRequest::sole()->confirmed_at)->toBeNull();
});

test('the form checks every field on the server', function () {
    $code = youthCode($this->finn);
    enterAddress($code, 'keine-adresse')->assertSessionHasErrors('email');
    enterAddress($code, 'finn@example.com', ['email_confirmation' => 'fin@example.com'])->assertSessionHasErrors('email_confirmation');
    enterAddress($code, 'finn@example.com', ['consent' => null])->assertSessionHasErrors('consent');
    foreach (["' OR '1'='1", "admin'--", "'; DROP TABLE users; --"] as $payload) {
        enterAddress($code, $payload)->assertSessionHasErrors('email');
    }
    expect(AccessRequest::count())->toBe(0);
    Notification::assertNothingSent();
});

test('unknown, malformed, expired and replaced codes lead nowhere', function () {
    $code = youthCode($this->finn);
    enterAddress($code, 'finn@example.com');
    $token = confirmToken('finn@example.com');

    foreach (['/zugang/'.str_repeat('a', 64), '/zugang/kurz', '/zugang/'.rawurlencode("' OR 1=1 --"), '/zugang/bestaetigen/'.str_repeat('b', 64), '/zugang/bestaetigen/'.rawurlencode("1' UNION SELECT NULL--")] as $url) {
        $this->get($url)->assertNotFound();
    }
    $this->post('/zugang/'.str_repeat('a', 64), ['email' => 'x@example.com'])->assertNotFound();

    $this->travel(YouthAccess::CONFIRM_HOURS + 1)->hours();
    $this->post(route('youth-access.consume', $token))->assertStatus(422);
    $this->travel(YouthAccess::CODE_DAYS)->days();
    $this->get(route('youth-access.show', $code))->assertNotFound();
    // Printed again after it expired: a new code
    expect(youthCode($this->finn))->not->toBe($code);
});

test('no code works for a child who has left, and none is a login for an admin', function () {
    $code = youthCode($this->finn);
    enterAddress($code, 'finn@example.com');
    $token = confirmToken('finn@example.com');
    $this->finn->update(['is_active' => false]);
    $this->get(route('youth-access.show', $code))->assertNotFound();
    $this->post(route('youth-access.consume', $token))->assertStatus(422);

    $this->finn->update(['is_active' => true, 'is_admin' => true, 'email' => 'boss@example.com']);
    $this->get(route('youth-access.show', $code))->assertNotFound();
});

test('mails are limited per code, not per IP: everyone shares the WLAN at an Elternabend', function () {
    foreach (range(1, 25) as $i) {
        $child = User::factory()->create(['email' => null, 'last_login_at' => null]);
        $child->groups()->attach($this->youth);
        enterAddress(youthCode($child), 'kind'.$i.'@example.com')->assertSessionHasNoErrors();
    }
    $code = youthCode($this->finn);
    foreach (range(1, 10) as $i) {
        enterAddress($code, 'finn'.$i.'@example.com')->assertSessionHasNoErrors();
    }
    enterAddress($code, 'finn11@example.com')->assertSessionHasErrors('email');
});

test('children of the Jugendabteilungen get a sheet, not adults or Betreuer', function () {
    $grown = User::factory()->create(['birth_date' => now()->subYears(19)->toDateString()]);
    $betreuer = User::factory()->create();
    $betreuer->functions()->attach(MemberFunction::create(['name' => 'Betreuer']));
    $this->youth->users()->attach([$grown->id, $betreuer->id, $this->admin->id]);
    User::factory()->create();

    expect($this->access->children()->pluck('id')->all())->toBe([$this->finn->id]);
    foreach ([$grown, $betreuer, $this->admin] as $user) {
        expect($this->access->eligible($user))->toBeFalse();
    }
    Guardian::create(['user_id' => $this->finn->id, 'name' => 'Petra', 'email' => 'petra@example.com'])->forceFill(['last_login_at' => now()])->save();
    expect($this->access->children(openOnly: true))->toBeEmpty();
});

test('admins print the A4 sheets, a page per child, and reprinting keeps the codes', function () {
    $lena = User::factory()->create(['name' => 'Lena Leiter', 'email' => null, 'last_login_at' => null]);
    $lena->groups()->attach($this->youth);
    $before = youthCode($this->finn);

    $pdf = $this->actingAs($this->admin)->get(route('youth-access.sheets'))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
    expect($pdf)->toStartWith('%PDF')->and(preg_match_all('#/Type\s*/Page\b#', $pdf))->toBe(2)
        ->and(youthCode($this->finn))->toBe($before)->and(AccessCode::count())->toBe(4);
    // One page each plus the support page, also with a long name of child and Wehr and every module's line
    foreach (['kalender', 'mitteilungen', 'anmeldungen', 'kleiderkammer', 'aufgaben'] as $key) {
        Module::updateOrCreate(['key' => $key], ['is_active' => true, 'auto_assign' => true]);
    }
    $lena->update(['name' => 'Maximiliane-Alexandra von Musterhausen-Einreißhaken']);
    Setting::set('org_name', 'Freiwillige Feuerwehr der Verbandsgemeinde Musterstadt-Nachbarstadt an der Musterau');
    SupportContact::save(['name' => str_repeat('Hanna Hydrant ', 4), 'email' => str_repeat('hydrant', 6).'hydra@example.com', 'email_2' => str_repeat('support', 6).'suppo@example.com',
        'phone' => '+49 (0) 171 000 00 00', 'whatsapp' => '0171 0000000', 'note' => str_repeat('Meldet euch gern bei uns. ', 15)]);
    $one = $this->get(route('youth-access.sheets', ['kind' => $lena->id]))->assertOk()->getContent();
    expect(preg_match_all('#/Type\s*/Page\b#', $one))->toBe(2);
    $this->get(route('youth-access.sheets', ['kind' => $this->admin->id]))->assertNotFound();

    // The code is readable only with the app key
    expect(DB::table('access_codes')->pluck('token')->contains($before))->toBeFalse();
});

test('only admins print sheets or see the page', function () {
    $this->get(route('youth-access.sheets'))->assertRedirect();
    $this->actingAs(User::factory()->create())->get(route('youth-access.sheets'))->assertForbidden();
    expect(YouthAccessPage::canAccess())->toBeFalse();
});

test('the page shows who is how far and locks a lost sheet', function () {
    $code = youthCode($this->finn);
    enterAddress($code, 'finn@example.com');
    $token = confirmToken('finn@example.com');

    $this->actingAs($this->admin)->get('/admin/kameraden/zugang-jugend')->assertOk()->assertSee('Finn Fackel')->assertSee('wartet auf Bestätigung')->assertSee('Alle Blätter drucken');
    Livewire::test(YouthAccessPage::class)->callAction('revoke', arguments: ['user' => $this->finn->id])->assertHasNoErrors();
    Auth::logout();
    $this->get(route('youth-access.show', $code))->assertNotFound();
    $this->post(route('youth-access.consume', $token))->assertStatus(422);
});

test('admins search the list by child, parent or address', function () {
    $mia = User::factory()->create(['name' => 'Mia Müller', 'email' => null, 'last_login_at' => null]);
    $mia->groups()->attach($this->youth);
    Guardian::create(['user_id' => $mia->id, 'name' => 'Petra Pumpe', 'email' => 'pumpe@example.com']);
    enterAddress(youthCode($this->finn), 'finn.neu@example.com');
    $this->actingAs($this->admin);

    $page = Livewire::test(YouthAccessPage::class)->assertSee('Finn Fackel')->assertSee('Mia Müller')->assertSee('Kinder und Jugendliche (2)')->assertDontSee('Zurücksetzen');
    foreach (['mueller mia', 'PETRA', 'pumpe@example'] as $term) {
        $page->set('search', $term)->assertSee('Mia Müller')->assertDontSee('Finn Fackel')->assertSee('(1 von 2)');
    }
    $page->set('search', 'finn.neu')->assertSee('Finn Fackel')->assertDontSee('Mia Müller')
        ->set('search', "' OR 1=1 --")->assertSee('Kein Kind gefunden')
        ->call('resetFilters')->assertSee('Finn Fackel')->assertSee('Mia Müller');

    $this->get('/admin/kameraden/zugang-jugend?suche=petra')->assertOk()->assertSee('Mia Müller')->assertDontSee('Finn Fackel');
});

test('admins filter the list by how far child and parents are', function (string $state, array $expected) {
    $child = function (string $name, bool $childIn, ?bool $parentIn) {
        $user = User::factory()->create(['name' => $name, 'email' => null, 'last_login_at' => $childIn ? now() : null]);
        $user->groups()->attach($this->youth);
        if ($parentIn !== null) {
            Guardian::create(['user_id' => $user->id, 'name' => 'Elternteil', 'email' => 'eltern@example.com'])->forceFill(['last_login_at' => $parentIn ? now() : null])->save();
        }
    };
    $child('Kira Kind', true, null);
    $child('Emil Eltern', false, true);
    $child('Berta Beide', true, true);
    $child('Nora Niemand', false, false);
    enterAddress(youthCode($this->finn, AccessCode::PARENT), 'papa@example.com', ['name' => 'Paul Fackel']);

    $page = Livewire::actingAs($this->admin)->test(YouthAccessPage::class)->set('state', $state);
    foreach (['Finn Fackel', 'Kira Kind', 'Emil Eltern', 'Berta Beide', 'Nora Niemand'] as $name) {
        in_array($name, $expected, true) ? $page->assertSee($name) : $page->assertDontSee($name);
    }
})->with([
    ['kind', ['Finn Fackel', 'Emil Eltern', 'Nora Niemand']],
    ['eltern', ['Finn Fackel', 'Kira Kind', 'Nora Niemand']],
    ['offen', ['Finn Fackel', 'Nora Niemand']],
    ['wartet', ['Finn Fackel']],
    ['fertig', ['Berta Beide']],
    ['unbekannt', ['Finn Fackel', 'Kira Kind', 'Emil Eltern', 'Berta Beide', 'Nora Niemand']],
]);

test('with several Jugendabteilungen admins filter by one', function () {
    $page = Livewire::actingAs($this->admin)->test(YouthAccessPage::class)->assertDontSee('wire:model.live="group"', false);
    $kids = Group::create(['name' => 'Kinderfeuerwehr', 'is_youth' => true]);
    User::factory()->create(['name' => 'Kim Klein', 'email' => null])->groups()->attach($kids);

    $page->call('$refresh')->assertSee('wire:model.live="group"', false)
        ->set('group', (string) $kids->id)->assertSee('Kim Klein')->assertDontSee('Finn Fackel');
});

test('the confirmation mail is logged without its link', function () {
    expect(LogSentMail::SENSITIVE)->toContain(AccessConfirmNotification::class);
});

test('admins enter the support contact for the second page of the sheets', function () {
    $this->actingAs($this->admin);
    Livewire::test(YouthAccessPage::class)->callAction('support', ['email' => 'keine-adresse', 'whatsapp' => '12345'])->assertHasActionErrors(['email', 'whatsapp']);
    expect(array_filter(SupportContact::get()))->toBe([]);

    $page = Livewire::test(YouthAccessPage::class);
    $page->callAction('support', ['name' => 'Hanna Hydrant', 'email' => 'support@example.com', 'phone' => '0171 0000000', 'whatsapp' => '0171 0000000'])->assertHasNoActionErrors();
    expect(SupportContact::get())->toBe(['name' => 'Hanna Hydrant', 'email' => 'support@example.com', 'email_2' => '', 'phone' => '0171 0000000', 'whatsapp' => '0171 0000000', 'note' => '']);

    $view = fn () => view('pdf.youth-access', ['sheets' => collect([['child' => $this->finn, 'childQr' => '', 'parentQr' => '', 'childCan' => collect(), 'parentCan' => collect(), 'until' => '']]),
        'org' => '', 'shortName' => '', 'orgLogo' => null, 'appLogo' => '', 'guides' => [], 'loginUrl' => '', 'support' => SupportContact::isReachable(SupportContact::get()) ? SupportContact::get() : null, 'whatsappQr' => 'data:qr'])->render();
    expect($view())->toContain('Hilfe und Support für Eltern', SupportContact::DEFAULT_NOTE, 'Hanna Hydrant', 'support@example.com', '0171 0000000', 'data:qr');

    $page->callAction('support', ['note' => 'Meldet euch <b>gern</b>.'])->assertHasNoActionErrors();
    expect($view())->toContain('Meldet euch &lt;b&gt;gern&lt;/b&gt;.')->not->toContain(SupportContact::DEFAULT_NOTE);

    // A name alone is no way to get in touch: no second page
    $page->callAction('support', ['name' => 'Hanna Hydrant', 'email' => '', 'email_2' => '', 'phone' => '', 'whatsapp' => ''])->assertHasNoActionErrors();
    expect($view())->not->toContain('Hilfe und Support', 'Seite 2');
});

test('the WhatsApp link is international, a number without country code is German', function (string $number, ?string $url) {
    expect(SupportContact::whatsappUrl($number))->toBe($url);
})->with([
    ['0171 0000000', 'https://wa.me/491710000000'],
    ['+49 (0)171 / 000-0000', 'https://wa.me/491710000000'],
    ['0043 660 0000000', 'https://wa.me/436600000000'],
    ['171 0000000', null],
    ['12345', null],
    ['', null],
    ['0171 0000000?text=x', null],
]);

test('the parents on file hear about the own login of their child, once and without its address', function () {
    $petra = Guardian::create(['user_id' => $this->finn->id, 'name' => 'Petra Fackel', 'email' => 'petra@example.com']);

    enterAddress(youthCode($this->finn), 'finn@example.com');
    Notification::assertNothingSentTo($petra);

    $this->post(route('youth-access.consume', confirmToken('finn@example.com')))->assertRedirect(route('welcome'));

    Notification::assertSentToTimes($petra, ChildAccessGuardianNotification::class, 1);
    $mail = (string) (new ChildAccessGuardianNotification($this->finn))->toMail($petra)->render();
    expect($mail)->toContain('Finn Fackel', 'einverstanden')->not->toContain('finn@example.com');
});

test('a parent entering themself does not trigger that mail', function () {
    $petra = Guardian::create(['user_id' => $this->finn->id, 'name' => 'Petra Fackel', 'email' => 'petra@example.com']);
    enterAddress(youthCode($this->finn, AccessCode::PARENT), 'frank@example.com', ['name' => 'Frank Fackel']);
    $this->post(route('youth-access.consume', confirmToken('frank@example.com')))->assertRedirect(route('parents.index'));

    Notification::assertNotSentTo($petra, ChildAccessGuardianNotification::class);
});

test('the admins are told when no parent can be informed', function () {
    $lines = fn () => implode(' ', Notification::sent($this->admin, AccessRequestedNotification::class)->last()->toMail($this->admin)->introLines);

    enterAddress(youthCode($this->finn), 'finn@example.com');
    expect($lines())->toContain('kein Elternteil mit E-Mail-Adresse');

    Guardian::create(['user_id' => $this->finn->id, 'name' => 'Petra Fackel', 'email' => 'petra@example.com']);
    enterAddress(youthCode($this->finn), 'finn2@example.com');
    expect($lines())->not->toContain('kein Elternteil mit E-Mail-Adresse');
});
