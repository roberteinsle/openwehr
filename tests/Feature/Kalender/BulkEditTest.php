<?php

use App\Models\Group;
use App\Models\MemberFunction;
use App\Models\Place;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Modules\Kalender\src\Livewire\BulkEdit;
use Modules\Kalender\src\Livewire\CalendarView;
use Modules\Kalender\src\Models\Event;
use Modules\Kalender\src\Models\Source;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    activateKalender();
    $this->travelTo(Carbon::parse('2027-06-01 12:00', 'Europe/Berlin'));
    $this->manager = kalenderUser('terminverwalter', ['name' => 'Bernd Blaulicht']);
    $this->member = kalenderUser(attributes: ['name' => 'Hanna Hydrant']);
    $this->aktive = Group::create(['name' => 'Einsatzabteilung', 'sort_order' => 1]);
    $this->jf = Group::create(['name' => 'Jugendfeuerwehr', 'sort_order' => 2]);

    $this->a = kalenderEvent('2027-06-08 19:00', '21:00', ['title' => 'Übungsdienst', 'location' => 'Gerätehaus'], [$this->aktive->id]);
    $this->b = kalenderEvent('2027-06-15 19:00', '21:30', ['title' => 'Übungsdienst', 'location' => 'Übungsplatz'], [$this->aktive->id]);
    $this->c = kalenderEvent('2027-06-22 18:00', '20:00', ['title' => 'Jugenddienst', 'location' => 'Gerätehaus'], [$this->jf->id]);
});

function bulkEditor(array $ids)
{
    return Livewire::withQueryParams(['termine' => implode(',', $ids)])->actingAs(test()->manager)->test(BulkEdit::class);
}

test('the list lets Terminverwalter pick Termine and opens the editor', function () {
    Livewire::withQueryParams(['ansicht' => 'liste', 'datum' => '2027-06-01'])->actingAs($this->manager)->test(CalendarView::class)
        ->assertSee('Alle auswählen')
        ->set('selected', [(string) $this->a->id, (string) $this->b->id])
        ->assertSee('2 ausgewählt')
        ->call('bulkEdit')
        ->assertRedirectContains('/kalender/termine/sammelaenderung?termine='.$this->a->id.'%2C'.$this->b->id);

    Livewire::withQueryParams(['ansicht' => 'liste', 'datum' => '2027-06-01'])->actingAs($this->member)->test(CalendarView::class)
        ->assertDontSee('Alle auswählen')
        ->set('selected', [(string) $this->a->id])
        ->call('bulkEdit')
        ->assertForbidden();
});

test('only Terminverwalter open the Sammeländerung', function () {
    $this->actingAs($this->member)->get('/kalender/termine/sammelaenderung?termine='.$this->a->id)->assertForbidden();
    $this->actingAs($this->manager)->get('/kalender/termine/sammelaenderung?termine='.$this->a->id.','.$this->b->id)
        ->assertOk()->assertSee('2 Termine gemeinsam ändern');
});

test('shared fields start with their value, differing ones are marked with each Termin\'s value', function () {
    bulkEditor([$this->a->id, $this->b->id])
        ->assertSet('title', 'Übungsdienst')
        ->assertSet('groupIds', [(string) $this->aktive->id])
        ->assertSet('location', '')
        ->assertSee('unterschiedlich')
        ->assertSee('Gerätehaus')
        ->assertSee('Übungsplatz')
        ->assertSee('bei allen: Übungsdienst');
});

test('only the ticked fields change, times stay per Termin', function () {
    $place = Place::create(['name' => 'Wache Musterstadt']);
    $vorstand = MemberFunction::create(['name' => 'Vorstand']);

    bulkEditor([$this->a->id, $this->b->id, $this->c->id])
        ->set('change.place', true)
        ->set('placeId', (string) $place->id)
        ->set('change.groups', true)
        ->set('groupIds', [(string) $this->jf->id])
        ->set('change.functions', true)
        ->set('functionIds', [(string) $vorstand->id])
        ->set('change.rsvp', true)
        ->set('rsvp', false)
        ->set('title', 'nicht übernommen')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('3 Termine geändert.');

    foreach ([$this->a, $this->b, $this->c] as $event) {
        $fresh = $event->fresh(['groups', 'functions']);
        expect($fresh->place_id)->toBe($place->id)
            ->and($fresh->location)->toBe('Wache Musterstadt')
            ->and($fresh->groups->pluck('id')->all())->toBe([$this->jf->id])
            ->and($fresh->functions->pluck('id')->all())->toBe([$vorstand->id])
            ->and($fresh->rsvp)->toBeFalse()
            ->and($fresh->starts_at->equalTo($event->starts_at))->toBeTrue()
            ->and($fresh->ends_at->equalTo($event->ends_at))->toBeTrue();
    }
    expect($this->c->fresh()->title)->toBe('Jugenddienst');
});

test('nothing ticked changes nothing, wrong values are refused', function () {
    bulkEditor([$this->a->id])->call('save')->assertHasErrors('change');

    bulkEditor([$this->a->id])->set('change.type', true)->set('type', 'gibtsnicht')->call('save')->assertHasErrors('type');
    expect($this->a->fresh()->type)->toBe('uebung');
});

test('Termine outside the Kalender or external ones are not taken', function () {
    $external = kalenderEvent('2027-06-09 19:00');
    $external->forceFill(['source_id' => Source::create(['name' => 'Kreis', 'url' => 'https://example.com/a.ics'])->id])->save();

    bulkEditor([$this->a->id, $external->id, 999999])->assertSet('eventIds', [$this->a->id]);
});

test('all ticked Termine are cancelled or deleted at once', function () {
    bulkEditor([$this->a->id, $this->b->id])->call('cancelAll')->assertSee('2 Termine abgesagt.');
    expect($this->a->fresh()->isCancelled())->toBeTrue()->and($this->c->fresh()->isCancelled())->toBeFalse();

    bulkEditor([$this->a->id, $this->b->id])->call('deleteAll')->assertRedirect('/kalender');
    expect(Event::whereKey([$this->a->id, $this->b->id])->exists())->toBeFalse()->and($this->c->fresh())->not->toBeNull();
});
