<?php

use App\Livewire\Auth\LoginForm;
use App\Livewire\Parents\Overview;
use App\Models\Contact;
use App\Models\Group;
use App\Models\Guardian;
use App\Models\LoginToken;
use App\Models\Module;
use App\Notifications\MagicLinkNotification;
use App\Services\ParentRegistry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Modules\Kalender\src\Livewire\ParentEvents;
use Modules\Kalender\src\Livewire\ParentNextEvents;
use Modules\Kalender\src\Livewire\ParentOpenAnswers;
use Modules\Kalender\src\Services\EventService;
use Modules\Kalender\src\Services\FeedService;
use Modules\Kleiderkammer\src\Enums\ItemStatus;
use Modules\Kleiderkammer\src\Livewire\EquipmentMessageForm;
use Modules\Kleiderkammer\src\Livewire\ParentEquipment;
use Modules\Kleiderkammer\src\Models\EquipmentMessage;
use Modules\Kleiderkammer\src\Models\IssuedItem;
use Modules\Kleiderkammer\src\Models\Item;
use Modules\Kleiderkammer\src\Models\ItemType;

require_once __DIR__.'/../Kalender/Helpers.php';

beforeEach(function () {
    RateLimiter::clear('magic-link:ip:127.0.0.1');
    activateKalender();
    $this->travelTo(Carbon::parse('2027-06-01 12:00', 'Europe/Berlin'));
    // Two siblings without a login of their own, one mother for both
    $this->paul = kalenderUser(null, ['name' => 'Paul Pumpe', 'email' => null]);
    $this->pia = kalenderUser(null, ['name' => 'Pia Pumpe', 'email' => null]);
    $this->mum = Guardian::create(['user_id' => $this->paul->id, 'name' => 'Petra Pumpe', 'email' => 'petra@example.com']);
    $this->mumPia = Guardian::create(['user_id' => $this->pia->id, 'name' => 'Petra Pumpe', 'email' => 'Petra@Example.com']);
});

test('Erziehungsberechtigte sign in with the address stored at the child and land in the Eltern-Bereich', function () {
    Notification::fake();

    $this->post(route('auth.magic-link.send'), ['email' => ' PETRA@example.com '])->assertRedirect(route('auth.magic-link.sent'));
    $token = LoginToken::sole();
    expect($token->user_id)->toBeNull()->and($token->guardian_id)->toBe($this->mum->id);

    $raw = null;
    Notification::assertSentTo($this->mum, MagicLinkNotification::class, function (MagicLinkNotification $n) use (&$raw) {
        $raw = basename(parse_url($n->toMail($this->mum)->actionUrl, PHP_URL_PATH));

        return true;
    });

    $this->post(route('auth.magic-link.consume', $raw))->assertRedirect(route('parents.index'));
    expect(Auth::guard('guardian')->id())->toBe($this->mum->id)->and(Auth::guard('web')->check())->toBeFalse()
        ->and($this->mum->fresh()->last_login_at)->not->toBeNull();

    // Both children, each with its own page; Kamerad pages send the parent back to the Eltern-Bereich
    $this->get(route('parents.index'))->assertOk()->assertSee('Paul Pumpe')->assertSee('Pia Pumpe')->assertSee('Abmelden');
    $this->get(route('parents.child', $this->pia))->assertOk()->assertSee('Termine');
    $this->get('/')->assertRedirect('/eltern');
    $this->get(route('profile'))->assertRedirect('/eltern');

    $other = kalenderUser(null, ['name' => 'Fremdes Kind']);
    $this->get(route('parents.child', $other))->assertNotFound();

    $this->post(route('parents.logout'))->assertRedirect(route('auth.magic-link.form'));
    expect(Auth::guard('guardian')->check())->toBeFalse();
});

test('a new login link ends the older ones of the parents, also those of a sibling entry', function () {
    Notification::fake();
    $older = LoginToken::create(['guardian_id' => $this->mumPia->id, 'token_hash' => str_repeat('0', 64), 'code_hash' => str_repeat('1', 64), 'expires_at' => now()->addMinutes(15), 'created_at' => now()]);

    $this->post(route('auth.magic-link.send'), ['email' => 'petra@example.com']);
    $first = LoginToken::where('guardian_id', $this->mum->id)->sole();
    expect($older->fresh())->toBeNull();

    $this->post(route('auth.magic-link.send'), ['email' => 'petra@example.com']);
    expect($first->fresh())->toBeNull()->and(LoginToken::count())->toBe(1);
});

test('the code from the mail works for parents too, and the access ends with the last active child', function () {
    Notification::fake();
    Livewire::test(LoginForm::class)->set('email', 'petra@example.com')->call('submit');

    $code = null;
    Notification::assertSentTo($this->mum, MagicLinkNotification::class, function (MagicLinkNotification $n) use (&$code) {
        $mail = $n->toMail($this->mum);
        preg_match('/\*\*(\d{6})\*\*/', implode(' ', [...$mail->introLines, ...$mail->outroLines]), $m);
        $code = $m[1] ?? null;

        return true;
    });
    Livewire::test(LoginForm::class)->set('email', 'petra@example.com')->set('code', $code)->call('verify')->assertRedirect(route('parents.index'));
    expect(Auth::guard('guardian')->check())->toBeTrue();

    // Both children leave: the next request ends the session, a new link isn't sent
    $this->paul->update(['status' => 'left']);
    $this->pia->update(['status' => 'left']);
    $this->get(route('parents.index'))->assertRedirect(route('auth.magic-link.form'));
    expect(Auth::guard('guardian')->check())->toBeFalse();

    LoginToken::query()->delete();
    $this->post(route('auth.magic-link.send'), ['email' => 'petra@example.com']);
    expect(LoginToken::count())->toBe(0);
});

test('a Kamerad whose address is stored as guardian sees the Eltern-Bereich in the normal app; others get a 404', function () {
    $dad = kalenderUser(null, ['name' => 'Peter Pumpe', 'email' => 'peter@example.com']);
    Guardian::create(['user_id' => $this->paul->id, 'name' => 'Peter Pumpe', 'email' => 'peter@example.com']);

    $this->actingAs($dad)->get(route('parents.index'))->assertOk()->assertSee('Paul Pumpe')->assertDontSee('Pia Pumpe');
    $this->actingAs(kalenderUser())->get(route('parents.index'))->assertNotFound();
    auth()->logout();
    $this->get(route('parents.index'))->assertRedirect(route('auth.magic-link.form'));
});

test('child and parents answer apart: the parents count, a difference is marked', function () {
    $events = app(EventService::class);
    $event = kalenderEvent('2027-06-15 18:00', '20:00', ['title' => 'Jugenddienst', 'rsvp' => true]);

    $events->respond($event, $this->paul, 'yes');
    $events->respondAsGuardian($event, $this->mum, 'no', 'Zahnarzt');
    $r = $event->responses()->sole();
    expect($r->status)->toBe('no')->and($r->own_status)->toBe('yes')->and($r->guardian_status)->toBe('no')->and($r->mismatch())->toBeTrue();

    // The child answers again: its answer is kept, the parents' still counts
    $events->respond($event, $this->paul, 'maybe');
    expect($r->fresh())->status->toBe('no')->own_status->toBe('maybe');

    $row = $events->participantRows($event)->firstWhere('user.id', $this->paul->id);
    expect($row['mismatch'])->toBeTrue()->and($row['guardian'])->toBe('Abgesagt (Petra Pumpe) – Zahnarzt')->and($row['own'])->toBe('Vielleicht');
    expect($events->summary($event)['no']->pluck('user_id')->all())->toBe([$this->paul->id]);

    $manager = kalenderUser('terminverwalter');
    $this->actingAs($manager)->get(route('kalender.show', $event))->assertOk()->assertSee('passt nicht zusammen')->assertSee('Eltern (Petra Pumpe)');
});

test('parents answer in the Eltern-Bereich and only for their own children', function () {
    $event = kalenderEvent('2027-06-15 18:00', '20:00', ['title' => 'Jugenddienst', 'rsvp' => true]);
    Auth::guard('guardian')->login($this->mum);

    Livewire::test(ParentEvents::class, ['childId' => $this->pia->id])->assertSee('Jugenddienst')
        ->set('comments.'.$event->id, 'kommt später')->call('respond', $event->id, 'yes')->assertSee('Rückmeldung für „Jugenddienst“ gespeichert');
    $r = $event->responses()->where('user_id', $this->pia->id)->sole();
    expect($r->guardian_status)->toBe('yes')->and($r->guardian_id)->toBe($this->mumPia->id)->and($r->guardian_comment)->toBe('kommt später');

    $other = kalenderUser(null, ['name' => 'Fremdes Kind']);
    Livewire::test(ParentEvents::class, ['childId' => $other->id])->assertNotFound();
});

test('the parent Kalender-Abo has the Termine of all children, named after them, without app links', function () {
    $group = Group::create(['name' => 'Jugendfeuerwehr']);
    $this->paul->groups()->attach($group);
    $both = kalenderEvent('2027-06-15 18:00', '20:00', ['title' => 'Jugenddienst']);
    $onlyPaul = kalenderEvent('2027-06-20 10:00', '12:00', ['title' => 'Wettbewerb'], [$group->id]);

    $feeds = app(FeedService::class);
    $url = $feeds->parentUrl('PETRA@example.com');
    expect($feeds->parentUrl('petra@example.com'))->toBe($url);

    $ics = $this->get($url)->assertOk()->getContent();
    expect($ics)->toContain('SUMMARY:Paul Pumpe\, Pia Pumpe: Jugenddienst')->toContain('SUMMARY:Paul Pumpe: Wettbewerb')
        ->not->toContain('/kalender/termin/');

    // A new address ends the old one
    $feeds->regenerateParent('petra@example.com');
    $this->get($url)->assertNotFound();
});

test('parents see the Ausrüstung of their child and report a Mangel that names them', function () {
    Module::where('key', 'kleiderkammer')->update(['is_active' => true]);
    Cache::forget('modules_active_keys');
    Notification::fake();
    $type = ItemType::create(['name' => 'JF-Pullover', 'is_tracked' => true]);
    $item = Item::create(['item_type_id' => $type->id, 'code' => 'JFPU0001', 'status' => ItemStatus::Issued]);
    $issued = IssuedItem::create(['user_id' => $this->paul->id, 'item_id' => $item->id, 'issued_at' => now()]);

    Auth::guard('guardian')->login($this->mum);
    $this->get(route('parents.child', $this->paul))->assertOk()->assertSee('Ausrüstung');
    Livewire::test(ParentEquipment::class, ['childId' => $this->paul->id])->assertSee('JF-Pullover')->assertSee('JFPU0001');

    Livewire::test(EquipmentMessageForm::class, ['issuedItemId' => $issued->id, 'childId' => $this->paul->id])
        ->set('body', 'Ärmel eingerissen.')->call('send')->assertHasNoErrors();
    expect(EquipmentMessage::sole())->user_id->toBe($this->paul->id)->body->toBe('Ärmel eingerissen. (von Petra Pumpe, erziehungsberechtigt)');

    // Not for the sibling's items, and not without a parent
    Livewire::test(EquipmentMessageForm::class, ['issuedItemId' => $issued->id, 'childId' => $this->pia->id])->set('body', 'x')->call('send')->assertNotFound();
    expect(EquipmentMessage::count())->toBe(1);
    Auth::guard('guardian')->logout();
    Livewire::test(ParentEquipment::class, ['childId' => $this->paul->id])->assertNotFound();
});

test('Termine are in the main column, Ausrüstung and Ansprechpartner beside them', function () {
    Module::where('key', 'kleiderkammer')->update(['is_active' => true]);
    Cache::forget('modules_active_keys');
    $type = ItemType::create(['name' => 'JF-Pullover', 'is_tracked' => true]);
    $item = Item::create(['code' => 'JFPU0001', 'item_type_id' => $type->id, 'status' => ItemStatus::Issued]);
    IssuedItem::create(['user_id' => $this->paul->id, 'item_id' => $item->id, 'issued_at' => now()]);
    Contact::create(['name' => 'Hanna Hydrant', 'role' => 'Jugendwartin', 'phone' => '0123 4567890']);

    $this->actingAs($this->mum, 'guardian')->get(route('parents.child', $this->paul))->assertOk()
        ->assertSeeInOrder(['data-parent-main', 'data-parent-done', 'Nächste Termine', 'data-parent-aside', 'Ausrüstung', 'JF-Pullover', 'Ansprechpartner', 'Hanna Hydrant'], false)
        ->assertSee('lg:grid-cols-5', false);

    // Nothing beside the Termine: they keep the whole width
    Contact::query()->delete();
    $this->get(route('parents.child', $this->pia))->assertOk()->assertSee('data-parent-main', false)
        ->assertDontSee('data-parent-aside', false)->assertDontSee('lg:grid-cols-5', false);
});

test('an admin corrects the address of a parent: the login with the old one ends, the new one needs its own', function () {
    LoginToken::create(['guardian_id' => $this->mum->id, 'token_hash' => str_repeat('0', 64), 'expires_at' => now()->addHour(), 'created_at' => now()]);
    Auth::guard('guardian')->login($this->mum, remember: true);
    $remember = $this->mum->fresh()->remember_token;
    $this->get(route('parents.index'))->assertOk();

    // The same address written differently, or another phone number, changes nothing
    Guardian::find($this->mum->id)->update(['email' => 'Petra@example.com', 'phone' => '0170 1234567']);
    Auth::forgetGuards();
    $this->get(route('parents.child', $this->paul))->assertOk();
    expect(LoginToken::count())->toBe(1);

    Guardian::find($this->mum->id)->update(['email' => 'paula@example.com']);
    Auth::forgetGuards();
    $this->get(route('parents.child', $this->paul))->assertRedirect(route('auth.magic-link.form'));
    expect(Auth::guard('guardian')->check())->toBeFalse()
        ->and(LoginToken::count())->toBe(0)
        ->and($this->mum->fresh()->remember_token)->not->toBe($remember);
});

test('the page starts with what is to be done, then the next three Termine; all others are on their own page', function () {
    kalenderEvent('2027-06-10 18:00', '20:00', ['title' => 'Jugenddienst', 'rsvp' => true]);
    foreach (['2027-06-12' => 'Zeltaufbau', '2027-06-14' => 'Kinoabend', '2027-06-16' => 'Wettbewerb', '2027-06-18' => 'Sommerfest'] as $date => $title) {
        kalenderEvent($date.' 18:00', '20:00', ['title' => $title, 'description' => 'Beschreibung '.$title]);
    }
    $this->actingAs($this->mum, 'guardian');
    $all = route('kalender.parent-events', $this->paul);

    $this->get(route('parents.child', $this->paul))->assertOk()
        ->assertSeeInOrder(['Zu erledigen', '1 Rückmeldung offen', 'Kommt Paul Pumpe?', 'Jugenddienst', 'Nächste Termine', 'Zeltaufbau', 'Kinoabend', 'Alle 5 Termine'])
        ->assertSee($all, false)->assertDontSee('Wettbewerb')->assertDontSee('Beschreibung Zeltaufbau');

    $this->get($all)->assertOk()->assertSee('Beschreibung Zeltaufbau')->assertSee('Sommerfest')->assertSee('Im Handy-Kalender abonnieren')
        ->assertSee('Zurück zu Paul Pumpe');

    // Only for the own child, and only while the module is on
    $other = kalenderUser(null, ['name' => 'Fremdes Kind']);
    $this->get(route('kalender.parent-events', $other))->assertNotFound();
    Module::where('key', 'kalender')->update(['is_active' => false]);
    Cache::flush();
    $this->get($all)->assertNotFound();
});

test('an answer in Zu erledigen counts, the next open one follows, and at the end everything is done', function () {
    $events = collect([10, 11, 12, 13])->map(fn (int $day) => kalenderEvent('2027-06-'.$day.' 18:00', '20:00', ['title' => 'Dienst '.$day, 'rsvp' => true]));
    kalenderEvent('2027-08-10 18:00', '20:00', ['title' => 'Spät im Sommer', 'rsvp' => true]);
    Auth::guard('guardian')->login($this->mum);

    $open = Livewire::test(ParentOpenAnswers::class, ['childId' => $this->paul->id])
        ->assertSee('Dienst 12')->assertDontSee('Dienst 13')->assertSee('Noch eine weitere Rückmeldung offen')->assertDontSee('Spät im Sommer');
    $page = Livewire::test(Overview::class, ['child' => $this->paul->id])->assertSee('4 Rückmeldungen offen');

    $open->call('respond', $events[0]->id, 'yes')->assertDispatched(ParentRegistry::CHANGED)
        ->assertSee('Rückmeldung für „Dienst 10“ gespeichert')->assertSee('Dienst 13');
    expect($events[0]->responses()->sole())->guardian_status->toBe('yes')->user_id->toBe($this->paul->id);
    $page->dispatch(ParentRegistry::CHANGED)->assertSee('3 Rückmeldungen offen');
    Livewire::test(ParentNextEvents::class, ['childId' => $this->paul->id])->assertSeeInOrder(['Dienst 10', 'Zugesagt', 'Dienst 11', 'Rückmeldung offen']);

    foreach ($events->skip(1) as $event) {
        $open->call('respond', $event->id, 'no');
    }
    $page->dispatch(ParentRegistry::CHANGED)->assertSee('Alles erledigt, danke!')->assertDontSee('Zu erledigen');

    // Opened again there is simply nothing to do
    Livewire::test(Overview::class, ['child' => $this->paul->id])->assertSee('Gerade ist nichts zu erledigen.');
});

test('Zu erledigen and the next Termine are only for the own child', function () {
    $other = kalenderUser(null, ['name' => 'Fremdes Kind']);
    Livewire::test(ParentOpenAnswers::class, ['childId' => $this->paul->id])->assertNotFound();
    Auth::guard('guardian')->login($this->mum);
    Livewire::test(ParentOpenAnswers::class, ['childId' => $other->id])->assertNotFound();
    Livewire::test(ParentNextEvents::class, ['childId' => $other->id])->assertNotFound();
});
