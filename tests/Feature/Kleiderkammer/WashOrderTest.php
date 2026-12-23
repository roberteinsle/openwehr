<?php

use App\Models\Group;
use App\Models\Guardian;
use App\Models\MemberFunction;
use App\Models\Module;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Kleiderkammer\src\Enums\ItemStatus;
use Modules\Kleiderkammer\src\Enums\TreatmentType;
use Modules\Kleiderkammer\src\Filament\Resources\EquipmentMessageResource;
use Modules\Kleiderkammer\src\Livewire\WashOrderNotice;
use Modules\Kleiderkammer\src\Livewire\WashOrders;
use Modules\Kleiderkammer\src\Models\EquipmentMessage;
use Modules\Kleiderkammer\src\Models\IssuedItem;
use Modules\Kleiderkammer\src\Models\Item;
use Modules\Kleiderkammer\src\Models\ItemTreatment;
use Modules\Kleiderkammer\src\Models\ItemType;
use Modules\Kleiderkammer\src\Notifications\WashOrderGuardianNotification;
use Modules\Kleiderkammer\src\Notifications\WashOrderNotification;
use Modules\Kleiderkammer\src\Services\EquipmentMessageService;

beforeEach(function () {
    Module::where('key', 'kleiderkammer')->update(['is_active' => true]);
    Cache::forget('modules_active_keys');

    $this->jf = Group::create(['name' => 'Jugendfeuerwehr', 'is_youth' => true]);
    $this->aktive = Group::create(['name' => 'Einsatzabteilung']);

    // A child without a login, with its mother as Erziehungsberechtigte
    $this->paul = User::factory()->create(['name' => 'Paul Pumpe', 'email' => null]);
    $this->paul->groups()->attach($this->jf);
    $this->mum = Guardian::create(['user_id' => $this->paul->id, 'name' => 'Petra Pumpe', 'email' => 'petra@example.com']);

    $this->hanna = User::factory()->create(['name' => 'Hanna Hydrant']);
    $this->hanna->groups()->attach($this->aktive);
    $this->hanna->moduleAccess()->create(['module' => 'kleiderkammer']);

    // The Betreuer of the Jugendfeuerwehr
    $this->betreuer = User::factory()->create(['name' => 'Bernd Blaulicht']);
    $this->betreuer->groups()->attach($this->jf);
    $this->betreuer->functions()->attach(MemberFunction::create(['name' => 'Betreuer Jugendfeuerwehr']));
    $this->betreuer->moduleAccess()->create(['module' => 'kleiderkammer']);

    $this->jacket = ItemType::create(['name' => 'Einsatzjacke', 'is_tracked' => true]);
    $this->shirt = ItemType::create(['name' => 'T-Shirt']);
    $item = Item::create(['item_type_id' => $this->jacket->id, 'code' => 'WEHREJA0001', 'status' => ItemStatus::Issued]);
    $this->paulJacket = IssuedItem::create(['user_id' => $this->paul->id, 'item_id' => $item->id, 'issued_at' => now()]);
    $this->paulShirt = IssuedItem::create(['user_id' => $this->paul->id, 'item_type_id' => $this->shirt->id, 'quantity' => 2, 'issued_at' => now()]);
    $this->hannaShirt = IssuedItem::create(['user_id' => $this->hanna->id, 'item_type_id' => $this->shirt->id, 'issued_at' => now()]);
});

test('who may ask for washing: admins, Kleiderwart, Betreuer and Jugendwart, nobody else', function () {
    $service = app(EquipmentMessageService::class);
    $warden = User::factory()->create();
    $warden->moduleAccess()->create(['module' => 'kleiderkammer', 'role' => 'kleiderwart']);
    $jugendwart = User::factory()->create();
    $jugendwart->functions()->attach(MemberFunction::create(['name' => 'stv. Jugendwart']));

    expect($service->mayOrderWashing(User::factory()->admin()->create()))->toBeTrue()
        ->and($service->mayOrderWashing($warden))->toBeTrue()
        ->and($service->mayOrderWashing($this->betreuer))->toBeTrue()
        ->and($service->mayOrderWashing($jugendwart))->toBeTrue()
        ->and($service->mayOrderWashing($this->hanna))->toBeFalse();

    $this->actingAs($this->hanna)->get(route('kleiderkammer.wash-orders'))->assertForbidden();
    $this->actingAs($this->betreuer)->get(route('kleiderkammer.wash-orders'))->assertOk()->assertSee('Paul Pumpe')->assertDontSee('Hanna Hydrant');
    $this->actingAs($warden)->get(route('kleiderkammer.wash-orders'))->assertOk()->assertSee('Paul Pumpe')->assertSee('Hanna Hydrant');
});

test('a Betreuer asks only members of their own Abteilung', function () {
    Notification::fake();

    expect(fn () => app(EquipmentMessageService::class)->orderWashing($this->betreuer, [$this->hanna->id], null, ''))
        ->toThrow(ValidationException::class);
    expect(EquipmentMessage::count())->toBe(0);
});

test('after the Zeltlager the Betreuer asks for every issued item, the child and the parents are told', function () {
    Notification::fake();

    Livewire::actingAs($this->betreuer)->test(WashOrders::class)
        ->call('selectAll')
        ->assertSet('members', [(string) $this->paul->id])
        ->set('note', 'Bitte bis zum nächsten Dienst waschen.')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSee('Aufforderung verschickt.');

    $orders = EquipmentMessage::where('kind', 'wash_order')->get();
    expect($orders)->toHaveCount(2)
        ->and($orders->pluck('user_id')->unique()->all())->toBe([$this->paul->id])
        ->and($orders->pluck('requested_by')->unique()->all())->toBe([$this->betreuer->id])
        ->and($orders->first()->body)->toBe('Bitte bis zum nächsten Dienst waschen.');

    Notification::assertSentTo($this->paul, WashOrderNotification::class);
    Notification::assertSentTo($this->mum, WashOrderGuardianNotification::class, function (WashOrderGuardianNotification $n) {
        $mail = $n->toMail($this->mum);

        return str_contains(implode(' ', $mail->introLines), 'Paul Pumpe') && $mail->actionUrl === route('parents.child', $this->paul);
    });

    // Asking again for the same items sends nothing twice
    expect(fn () => app(EquipmentMessageService::class)->orderWashing($this->betreuer, [$this->paul->id], null, ''))
        ->toThrow(ValidationException::class);
    expect(EquipmentMessage::where('kind', 'wash_order')->count())->toBe(2);
});

test('the request can be limited to some Artikel', function () {
    Notification::fake();
    $warden = User::factory()->create();
    $warden->moduleAccess()->create(['module' => 'kleiderkammer', 'role' => 'kleiderwart']);

    Livewire::actingAs($warden)->test(WashOrders::class)
        ->set('members', [(string) $this->paul->id, (string) $this->hanna->id])
        ->set('scope', 'types')
        ->call('send')
        ->assertHasErrors('types')
        ->set('types', [(string) $this->shirt->id])
        ->call('send')
        ->assertHasNoErrors();

    expect(EquipmentMessage::where('kind', 'wash_order')->pluck('issued_item_id')->sort()->values()->all())
        ->toBe(collect([$this->paulShirt->id, $this->hannaShirt->id])->sort()->values()->all());
});

test('the parent reports it as washed in the Eltern-Bereich, coded items get the Wäsche in their history', function () {
    Notification::fake();
    app(EquipmentMessageService::class)->orderWashing($this->betreuer, [$this->paul->id], null, '');

    $this->actingAs($this->mum, 'guardian')->get(route('parents.index'))->assertOk()->assertSee('2 Teile waschen');
    $this->get(route('parents.child', $this->paul))->assertOk()->assertSeeInOrder(['Zu erledigen', 'Bitte waschen', 'Ausrüstung', 'Mangel melden']);

    $jacketOrder = EquipmentMessage::where('issued_item_id', $this->paulJacket->id)->sole();
    Livewire::test(WashOrderNotice::class, ['childId' => $this->paul->id])
        ->assertSee('Einsatzjacke')
        ->call('washed', $jacketOrder->id)
        ->assertSee('Danke, als gewaschen gemeldet.');

    $jacketOrder->refresh();
    expect($jacketOrder->isHandled())->toBeTrue()
        ->and($jacketOrder->handled_by_name)->toBe('Petra Pumpe (erziehungsberechtigt)')
        ->and(EquipmentMessage::where('issued_item_id', $this->paulShirt->id)->sole()->isHandled())->toBeFalse();
    $treatment = ItemTreatment::sole();
    expect($treatment->type)->toBe(TreatmentType::Washing)
        ->and($treatment->notes)->toContain('Petra Pumpe')->toContain('Bernd Blaulicht');

    Livewire::test(WashOrderNotice::class, ['childId' => $this->paul->id])->call('washed');
    expect(EquipmentMessage::where('kind', 'wash_order')->whereNull('handled_at')->count())->toBe(0);
    $this->get(route('parents.index'))->assertDontSee('Teile waschen');

    // The Betreuer sees who reported it
    $this->actingAs($this->betreuer)->get(route('kleiderkammer.wash-orders'))->assertSee('gemeldet von Petra Pumpe (erziehungsberechtigt)');
});

test('a member confirms their own request and cannot touch someone else\'s', function () {
    Notification::fake();
    $warden = User::factory()->create();
    $warden->moduleAccess()->create(['module' => 'kleiderkammer', 'role' => 'kleiderwart']);
    app(EquipmentMessageService::class)->orderWashing($warden, [$this->paul->id, $this->hanna->id], null, '');
    $paulOrder = EquipmentMessage::where('user_id', $this->paul->id)->first();

    $this->actingAs($this->hanna)->get(route('kleiderkammer.index'))->assertOk()->assertSee('Bitte waschen')->assertSee('Mangel melden');

    Livewire::actingAs($this->hanna)->test(WashOrderNotice::class)->call('washed', $paulOrder->id);
    expect($paulOrder->fresh()->isHandled())->toBeFalse();

    Livewire::actingAs($this->hanna)->test(WashOrderNotice::class)->call('washed');
    $own = EquipmentMessage::where('user_id', $this->hanna->id)->sole();
    expect($own->isHandled())->toBeTrue()->and($own->handled_by)->toBe($this->hanna->id)->and($own->handled_by_name)->toBe('Hanna Hydrant')
        ->and(ItemTreatment::count())->toBe(0);
});

test('the Kleiderwart inbox leaves out the Wehr\'s own requests', function () {
    Notification::fake();
    app(EquipmentMessageService::class)->orderWashing($this->betreuer, [$this->paul->id], null, '');
    app(EquipmentMessageService::class)->send($this->hanna, $this->hannaShirt, 'Loch im Ärmel.');

    expect(EquipmentMessageResource::getEloquentQuery()->count())->toBe(1)
        ->and(EquipmentMessageResource::getNavigationBadge())->toBe('1');
});

test('the Modulleiste shows the Wäsche-Aufforderung only to who may use it', function () {
    $this->actingAs($this->betreuer)->get(route('kleiderkammer.index'))->assertSee('Wäsche-Aufforderung');
    $this->actingAs($this->hanna)->get(route('kleiderkammer.index'))->assertDontSee('Wäsche-Aufforderung');
});
