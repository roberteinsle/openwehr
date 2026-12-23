<?php

use App\Filament\Pages\MemberAccessPage;
use App\Filament\Pages\YouthAccessPage;
use App\Models\AccessCode;
use App\Models\AccessRequest;
use App\Models\Group;
use App\Models\Guardian;
use App\Models\Module;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\AccessAddressTakenNotification;
use App\Notifications\AccessConfirmNotification;
use App\Notifications\AccessRequestedNotification;
use App\Services\YouthAccess;
use App\Support\SupportContact;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();
    $this->admin = User::factory()->create(['name' => 'Hanna Hydrant', 'is_admin' => true, 'last_login_at' => now()]);
    $this->bernd = User::factory()->create(['name' => 'Bernd Blaulicht', 'email' => null, 'last_login_at' => null]);
    $this->access = app(YouthAccess::class);
    $this->code = $this->access->codeFor($this->bernd, AccessCode::MEMBER)->token;
});

/** The form behind the code; without an address like the button for an address on file */
function scanMember(string $code, ?string $email = null)
{
    return test()->from(route('youth-access.show', $code))
        ->post(route('youth-access.store', $code), $email === null ? [] : ['email' => $email, 'email_confirmation' => $email]);
}

/** @return array<string, string> address => token in the last link mailed there */
function memberLinks(): array
{
    $links = [];
    Notification::assertSentOnDemand(AccessConfirmNotification::class, function (AccessConfirmNotification $n, array $channels, AnonymousNotifiable $to) use (&$links) {
        $links[$to->routes['mail']] = basename((string) parse_url($n->toMail($to)->actionUrl, PHP_URL_PATH));

        return true;
    });

    return $links;
}

test('a Kamerad without an address scans, enters it and signs in with the link from the mail', function () {
    $this->get(route('youth-access.show', $this->code))->assertOk()->assertSee('Hallo Bernd B.!')->assertSee('E-Mail-Adresse wiederholen')
        ->assertDontSee('Blaulicht')->assertDontSee('Eltern');
    scanMember($this->code, 'bernt@example.com')->assertSessionHasNoErrors();
    $wrong = memberLinks()['bernt@example.com'];
    scanMember($this->code, 'Bernd@example.com')->assertSessionHasNoErrors();
    expect($this->bernd->fresh()->email)->toBeNull();

    // The typo's link is dead, the right one signs in
    $this->post(route('youth-access.consume', $wrong))->assertStatus(422);
    $this->post(route('youth-access.consume', memberLinks()['bernd@example.com']))->assertRedirect(route('welcome'));
    expect($this->bernd->fresh())->email->toBe('bernd@example.com')->last_login_at->not->toBeNull()
        ->and(Auth::guard('web')->id())->toBe($this->bernd->id);

    // The admins heard about both addresses and are led to the page of the Kameraden
    Notification::assertSentToTimes($this->admin, AccessRequestedNotification::class, 2);
    expect(Notification::sent($this->admin, AccessRequestedNotification::class)[1]->toDatabase($this->admin)['url'])->toEndWith('/admin/kameraden/zugang');

    // From now on the sheet does nothing any more
    $this->get(route('youth-access.show', $this->code))->assertOk()->assertSee('schon eingerichtet')->assertDontSee('bernd@example.com');
    scanMember($this->code, 'dieb@example.com')->assertSessionHasErrors('email');
    scanMember($this->code)->assertSessionHasErrors('email');
    expect($this->bernd->fresh()->email)->toBe('bernd@example.com');
});

test('with an address on file the link only goes there, whatever the finder of a sheet sends', function () {
    $this->bernd->update(['email' => 'Bernd@example.com']);
    $this->get(route('youth-access.show', $this->code))->assertOk()->assertSee('b…@example.com')->assertDontSee('ernd@example.com')->assertDontSee('E-Mail-Adresse wiederholen');

    scanMember($this->code, 'dieb@example.com')->assertSessionHasNoErrors()->assertSessionHas('youth_access_sent', 'b…@example.com');
    expect(array_keys(memberLinks()))->toBe(['bernd@example.com'])->and(AccessRequest::sole()->email)->toBe('bernd@example.com');
    expect(fn () => $this->access->request(AccessCode::sole(), 'dieb@example.com'))->toThrow(ValidationException::class);
    // Nothing new for the admins
    Notification::assertNotSentTo($this->admin, AccessRequestedNotification::class);

    $this->post(route('youth-access.consume', memberLinks()['bernd@example.com']))->assertRedirect(route('welcome'));
    expect(Auth::guard('web')->id())->toBe($this->bernd->id);
});

test('an address an admin enters before the click beats the one typed in', function () {
    scanMember($this->code, 'dieb@example.com');
    $token = memberLinks()['dieb@example.com'];
    $this->bernd->update(['email' => 'bernd@example.com']);
    $this->post(route('youth-access.consume', $token))->assertStatus(422);
    expect($this->bernd->fresh()->email)->toBe('bernd@example.com')->and(Auth::guard('web')->check())->toBeFalse();
});

test('the login of someone else is refused by mail, the own address as a parent is fine', function () {
    User::factory()->create(['email' => 'lena@example.com']);
    scanMember($this->code, 'lena@example.com')->assertSessionHasNoErrors()->assertSessionHas('youth_access_sent');
    Notification::assertSentOnDemand(AccessAddressTakenNotification::class);
    Notification::assertSentOnDemandTimes(AccessConfirmNotification::class, 0);

    $child = User::factory()->create();
    Guardian::create(['user_id' => $child->id, 'name' => 'Bernd Blaulicht', 'email' => 'bernd@example.com']);
    scanMember($this->code, 'bernd@example.com');
    $this->post(route('youth-access.consume', memberLinks()['bernd@example.com']))->assertRedirect();
    expect($this->bernd->fresh()->email)->toBe('bernd@example.com');
});

test('no code for admins, and none works for who becomes one or leaves', function () {
    expect($this->access->eligibleMember($this->admin))->toBeFalse();
    scanMember($this->code, 'bernd@example.com');
    $token = memberLinks()['bernd@example.com'];
    foreach ([['is_admin' => true, 'email' => 'boss@example.com'], ['is_admin' => false, 'is_active' => false]] as $change) {
        $this->bernd->update($change);
        $this->get(route('youth-access.show', $this->code))->assertNotFound();
        $this->post(route('youth-access.consume', $token))->assertStatus(422);
    }
});

test('Kameraden and Jugend are apart: everyone gets exactly one kind of sheet', function () {
    $youth = Group::create(['name' => 'Jugendfeuerwehr', 'is_youth' => true]);
    $active = Group::create(['name' => 'Einsatzabteilung']);
    $child = User::factory()->create(['email' => null, 'last_login_at' => null]);
    $grown = User::factory()->create(['name' => 'Anna Achtzehn', 'birth_date' => now()->subYears(19)->toDateString(), 'last_login_at' => now()]);
    $youth->users()->attach([$child->id, $grown->id]);
    $active->users()->attach($this->bernd->id);

    expect($this->access->members()->pluck('id')->all())->toBe([$grown->id, $this->bernd->id])
        ->and($this->access->members(openOnly: true)->pluck('id')->all())->toBe([$this->bernd->id])
        ->and($this->access->members($active->id)->pluck('id')->all())->toBe([$this->bernd->id])
        ->and($this->access->children()->pluck('id')->all())->toBe([$child->id])
        ->and($this->access->eligibleMember($child))->toBeFalse();

    // The code of a child ends with coming of age, then the sheet of the Kameraden is the right one
    $code = $this->access->codeFor($child, AccessCode::CHILD)->token;
    $child->update(['birth_date' => now()->subYears(18)->subDay()->toDateString()]);
    $this->get(route('youth-access.show', $code))->assertNotFound();
    expect($this->access->eligibleMember($child->fresh()))->toBeTrue();
});

test('admins print one page per Kamerad, with a support contact two', function () {
    $lena = User::factory()->create(['name' => 'Maximiliane-Alexandra von Musterhausen-Einreißhaken', 'last_login_at' => now()]);
    foreach (['kalender', 'uebungsdienste', 'mitteilungen', 'fahrzeugbuchung', 'lehrgaenge', 'kleiderkammer', 'maengelmanagement', 'aufgaben', 'warnungen'] as $key) {
        Module::updateOrCreate(['key' => $key], ['is_active' => true, 'auto_assign' => true]);
    }
    Setting::set('org_name', 'Freiwillige Feuerwehr der Verbandsgemeinde Musterstadt-Nachbarstadt an der Musterau');
    $pages = fn (array $query) => preg_match_all('#/Type\s*/Page\b#', (string) $this->get(route('youth-access.sheets', $query))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent());

    $this->actingAs($this->admin);
    expect($pages(['kameraden' => 1]))->toBe(2)->and($pages(['kameraden' => 1, 'offen' => 1]))->toBe(1)->and($pages(['kamerad' => $lena->id]))->toBe(1)
        ->and($this->access->codeFor($this->bernd, AccessCode::MEMBER)->token)->toBe($this->code);
    SupportContact::save(['name' => str_repeat('Hanna Hydrant ', 4), 'email' => str_repeat('hydrant', 6).'hydra@example.com', 'email_2' => str_repeat('support', 6).'suppo@example.com',
        'phone' => '+49 (0) 171 000 00 00', 'whatsapp' => '0171 0000000', 'note' => str_repeat('Meldet euch gern bei uns. ', 15)]);
    expect($pages(['kamerad' => $lena->id]))->toBe(2);

    $this->get(route('youth-access.sheets', ['kamerad' => $this->admin->id]))->assertNotFound();
    $this->bernd->update(['last_login_at' => now()]);
    $this->get(route('youth-access.sheets', ['kameraden' => 1, 'offen' => 1]))->assertNotFound();
});

test('admins see who needs a sheet first, also in the push list', function () {
    $this->bernd->update(['email' => 'bernd@example.com']);
    $anna = User::factory()->create(['name' => 'Anna Atemschutz', 'last_login_at' => now()]);
    $clara = User::factory()->create(['name' => 'Clara Christbaum', 'last_login_at' => now()]);
    PushSubscription::create(['user_id' => $clara->id, 'endpoint' => 'https://push.example.com/1', 'endpoint_hash' => hash('sha256', '1'), 'public_key' => 'x', 'auth_token' => 'y']);
    $youth = Group::create(['name' => 'Jugendfeuerwehr', 'is_youth' => true]);
    $child = User::factory()->create(['name' => 'Finn Fackel', 'last_login_at' => null]);
    $child->groups()->attach($youth);

    $this->actingAs($this->admin)->get('/admin/kameraden/zugang')->assertOk()
        ->assertSeeInOrder(['Noch nie angemeldet (1)', 'Bernd Blaulicht', 'ohne Push (1)', 'Anna Atemschutz', 'mit Push (1)', 'Clara Christbaum'])->assertDontSee('Finn Fackel');
    $this->get('/admin/kameraden/push')->assertOk()->assertSeeInOrder(['Bernd Blaulicht', 'Finn Fackel', 'Anna Atemschutz'])
        ->assertSee('zugangsblaetter?kamerad='.$this->bernd->id, false)->assertSee('zugangsblaetter?kind='.$child->id, false)
        ->assertDontSee('zugangsblaetter?kamerad='.$this->admin->id, false);
});

test('admins search the list and filter by Abteilung, only sections with a hit stay', function () {
    $anna = User::factory()->create(['name' => 'Anna Atemschutz', 'email' => 'atem@example.com', 'last_login_at' => now()]);
    foreach (['Einsatzabteilung' => $this->bernd, 'Musikzug' => $anna] as $name => $member) {
        $member->groups()->attach(Group::create(['name' => $name]));
    }
    scanMember($this->code, 'bernd@example.com');

    $page = Livewire::actingAs($this->admin)->test(MemberAccessPage::class)->assertSee('Bernd Blaulicht')->assertSee('Anna Atemschutz')
        ->set('search', 'atem@')->assertSee('Anna Atemschutz')->assertDontSee('Bernd Blaulicht')->assertDontSee('Noch nie angemeldet (')
        ->set('search', 'bernd@example')->assertSee('Bernd Blaulicht')->assertDontSee('Anna Atemschutz')
        ->set('search', 'niemand')->assertSee('Niemand gefunden')
        ->call('resetFilters')->assertSee('Bernd Blaulicht');
    $page->set('group', (string) $anna->groups->first()->id)->assertSee('Anna Atemschutz')->assertDontSee('Bernd Blaulicht');
});

test('only admins print the sheets or see the page', function () {
    $this->get(route('youth-access.sheets', ['kameraden' => 1]))->assertRedirect();
    $this->actingAs(User::factory()->create())->get(route('youth-access.sheets', ['kameraden' => 1]))->assertForbidden();
    $this->get('/admin/kameraden/zugang')->assertForbidden();
    expect(MemberAccessPage::canAccess())->toBeFalse();
});

test('the page shows who is how far, locks a lost sheet and shares the support contact', function () {
    scanMember($this->code, 'bernd@example.com');
    $token = memberLinks()['bernd@example.com'];

    $this->actingAs($this->admin)->get('/admin/kameraden/zugang')->assertOk()->assertSee('Noch nie angemeldet (1)')->assertSee('Bernd Blaulicht')
        ->assertSee('wartet auf Bestätigung')->assertSee('Blätter drucken (noch nie angemeldet)')->assertDontSee('Zugang Eltern');
    $this->get('/admin/kameraden/'.$this->bernd->id.'/bearbeiten')->assertOk()->assertSee('zugangsblaetter?kamerad='.$this->bernd->id, false);
    Livewire::test(MemberAccessPage::class)->callAction('support', ['email' => 'support@example.com'])->assertHasNoActionErrors()
        ->callAction('revoke', arguments: ['user' => $this->bernd->id])->assertHasNoErrors();
    Livewire::test(YouthAccessPage::class)->mountAction('support')->assertActionDataSet(['email' => 'support@example.com']);
    Auth::logout();
    $this->get(route('youth-access.show', $this->code))->assertNotFound();
    $this->post(route('youth-access.consume', $token))->assertStatus(422);
});
