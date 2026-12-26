<?php

use App\Models\Module;
use App\Models\User;
use App\Services\ScanRegistry;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Modules\Ausruestung\src\Models\Equipment;
use Modules\Kleiderkammer\src\Filament\Pages\ScanPage;
use Modules\Kleiderkammer\src\Models\Item;
use Modules\Kleiderkammer\src\Models\ItemType;
use Modules\Kleiderkammer\src\Models\Movement;
use Modules\Kleiderkammer\src\Services\IssuingService;

beforeEach(function () {
    Module::whereIn('key', ['kleiderkammer', 'ausruestung'])->update(['is_active' => true]);
    Cache::forget('modules_active_keys');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->warden = User::factory()->create(['name' => 'Klaus Kupplung']);
    $this->warden->moduleAccess()->create(['module' => 'kleiderkammer', 'role' => 'kleiderwart']);
    $this->hanna = User::factory()->create(['name' => 'Hanna Hydrant']);
    $this->bernd = User::factory()->create(['name' => 'Bernd Blaulicht']);
    $type = ItemType::create(['name' => 'Einsatzjacke', 'code_prefix' => 'EJA', 'is_tracked' => true]);
    $this->jacket = Item::create(['item_type_id' => $type->id, 'code' => 'WEHREJA0001', 'status' => 'available']);
    $this->second = Item::create(['item_type_id' => $type->id, 'code' => 'WEHREJA0002', 'status' => 'available']);
    $this->actingAs($this->warden);
});

test('a free piece is issued right after the scan, the Kamerad stays chosen for the next one', function () {
    $page = Livewire::test(ScanPage::class)
        ->call('open', 'WEHREJA0001')
        ->assertSet('itemId', $this->jacket->id)
        ->assertSee('Verfügbar')
        ->set('data.user_id', $this->hanna->id)
        ->assertSee('An Hanna Hydrant ausgeben')
        ->call('issue')
        ->assertHasNoErrors()
        ->assertSee('Ausgegeben an Hanna Hydrant')
        ->assertSee('Bei Hanna Hydrant');

    expect($this->jacket->fresh()->status->value)->toBe('issued')
        ->and(Movement::where('kind', 'ausgabe')->where('item_id', $this->jacket->id)->value('by_name'))->toBe('Klaus Kupplung');

    $page->call('next')->assertSet('itemId', null)
        ->call('open', 'WEHREJA0002')
        ->assertSee('An Hanna Hydrant ausgeben')
        ->call('issue');
    expect($this->second->currentIssuance()->value('user_id'))->toBe($this->hanna->id);

    // Not forever: later the choice is empty again
    $this->travel(ScanPage::REMEMBER_MINUTES + 1)->minutes();
    Livewire::test(ScanPage::class)->call('open', 'WEHREJA0001')->assertSet('data.user_id', null);
});

test('issuing needs a Kamerad, and an inactive one is refused', function () {
    $left = User::factory()->create(['name' => 'Willi Weg', 'status' => 'left']);
    Livewire::test(ScanPage::class)->call('open', 'WEHREJA0001')
        ->call('issue')->assertHasErrors('data.user_id')
        ->set('data.user_id', $left->id)
        ->call('issue')->assertHasErrors('data.user_id');

    expect($this->jacket->fresh()->status->value)->toBe('available');
});

test('an issued piece is taken back on the page', function () {
    app(IssuingService::class)->issueTracked($this->bernd, $this->jacket);

    Livewire::withQueryParams(['teil' => $this->jacket->id])->test(ScanPage::class)
        ->assertSee('Bei Bernd Blaulicht')->assertSee('Zurücknehmen')
        ->call('takeBack')
        ->assertSee('Zurückgenommen von Bernd Blaulicht')
        ->assertSee('Verfügbar');

    expect($this->jacket->fresh()->status->value)->toBe('available')
        ->and(Movement::where('kind', 'ruecknahme')->count())->toBe(1);
});

test('a second tap or a change by somebody else never books twice', function () {
    $service = app(IssuingService::class);
    $page = Livewire::test(ScanPage::class)->call('open', 'WEHREJA0001')->set('data.user_id', $this->hanna->id);
    $service->issueTracked($this->bernd, $this->jacket);
    $page->call('issue')->assertNotified('Das Teil hat sich inzwischen geändert')->assertSee('Bei Bernd Blaulicht');
    expect($this->jacket->currentIssuance()->pluck('user_id')->all())->toBe([$this->bernd->id]);

    // Meanwhile it went to Hanna: the Rücknahme shown for Bernd must not end her loan
    $service->return($this->jacket->currentIssuance()->first());
    $service->issueTracked($this->hanna, $this->jacket->fresh());
    $page->call('takeBack')->assertNotified('Das Teil hat sich inzwischen geändert')->assertSee('Bei Hanna Hydrant');
    expect($this->jacket->currentIssuance()->pluck('user_id')->all())->toBe([$this->hanna->id]);
});

test('Ausmustern works for a piece in the Lager and for one a Kamerad has', function () {
    app(IssuingService::class)->issueTracked($this->bernd, $this->second);
    foreach (['WEHREJA0001', 'WEHREJA0002'] as $code) {
        Livewire::test(ScanPage::class)->call('open', $code)
            ->callAction('retire', ['reason' => 'Verschlissen'])
            ->assertHasNoActionErrors()
            ->assertSee('Kann nicht mehr ausgegeben werden');
    }

    expect($this->jacket->fresh()->status->value)->toBe('retired')
        ->and($this->second->fresh()->status->value)->toBe('retired')
        ->and($this->second->currentIssuance()->count())->toBe(0);
});

test('retired and archived pieces are shown but not issued', function () {
    $this->jacket->update(['status' => 'retired']);
    $this->second->delete();

    Livewire::test(ScanPage::class)->call('open', 'WEHREJA0001')->assertSee('Ausgemustert')->assertDontSee('Ausgeben an')->assertActionHidden('retire');
    Livewire::test(ScanPage::class)->call('open', 'WEHREJA0002')->assertSee('Archiviert')->assertDontSee('Ausgeben an')->assertActionHidden('retire');
});

test('upper and lower case are the same unless two codes fit', function () {
    Livewire::test(ScanPage::class)->set('typed', ' wehreja0001 ')->call('openTyped')->assertSet('itemId', $this->jacket->id);

    // The exact code wins, also over a similar one of another module
    $twin = Item::create(['item_type_id' => $this->jacket->item_type_id, 'code' => 'wehreja0001', 'status' => 'available']);
    Livewire::test(ScanPage::class)->call('open', 'wehreja0001')->assertSet('itemId', $twin->id);
    Livewire::test(ScanPage::class)->call('open', 'WehrEja0001')->assertSet('itemId', null)->assertSet('unknown', 'WehrEja0001');

    $lamp = Equipment::create(['name' => 'Handlampe', 'code' => 'wehreja0002']);
    expect(app(ScanRegistry::class)->resolveKnown('wehreja0002'))->toBe(route('ausruestung.show', $lamp))
        ->and(app(ScanRegistry::class)->resolveKnown('WEHREJA0002'))->toBe(ScanPage::getUrl(['teil' => $this->second->id]));
});

test('codes of other modules open their page', function () {
    $lamp = Equipment::create(['name' => 'Handlampe', 'code' => 'AR-0815']);

    Livewire::test(ScanPage::class)->call('open', 'ar-0815')->assertRedirect(route('ausruestung.show', $lamp));
});

test('an unknown code creates nothing by itself, a web address is no code at all', function () {
    Livewire::test(ScanPage::class)->call('open', 'WEHREJA0099')
        ->assertSee('Unbekannter Code')->assertSee('Als neues Teil anlegen')
        ->call('next')->assertDontSee('Unbekannter Code');
    Livewire::test(ScanPage::class)->call('open', 'https://example.com/angebot')
        ->assertSee('kein Code der Kleiderkammer')->assertDontSee('Als neues Teil anlegen')->assertNoRedirect();
    Livewire::test(ScanPage::class)->call('openTyped')->assertHasErrors('typed');

    expect(Item::count())->toBe(2);
});

test('the Scan-Seite is only for the Kleiderwart and admins', function () {
    $this->hanna->moduleAccess()->create(['module' => 'kleiderkammer']);
    $this->actingAs($this->hanna)->get(ScanPage::getUrl(['teil' => $this->jacket->id]))->assertForbidden();
    $this->actingAs($this->warden)->get(ScanPage::getUrl())->assertOk()->assertSee('Scannen')->assertDontSee('Scan Page');
});

test('nobody switches the piece from the browser', function () {
    Livewire::test(ScanPage::class)->set('itemId', $this->jacket->id);
})->throws(CannotUpdateLockedPropertyException::class);
