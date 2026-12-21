<?php

use App\Models\Group;
use App\Models\MemberFunction;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Kalender\src\Livewire\CalendarView;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    activateKalender();
    $this->travelTo(Carbon::parse('2027-06-01 12:00', 'Europe/Berlin'));
    $this->manager = kalenderUser('terminverwalter', ['name' => 'Bernd Blaulicht']);

    $this->aktive = Group::create(['name' => 'Einsatzabteilung', 'sort_order' => 1]);
    $this->jf = Group::create(['name' => 'Jugendfeuerwehr', 'sort_order' => 2]);
    $this->vorstand = MemberFunction::create(['name' => 'Vorstand']);
    $this->kassenwart = MemberFunction::create(['name' => 'Kassenwart', 'parent_id' => $this->vorstand->id]);

    kalenderEvent('2027-06-08 19:00', '21:00', ['title' => 'Wehrversammlung', 'type' => 'dienst']);
    kalenderEvent('2027-06-09 19:00', '21:00', ['title' => 'Übung Aktive', 'type' => 'uebung'], [$this->aktive->id]);
    kalenderEvent('2027-06-10 18:00', '20:00', ['title' => 'Jugenddienst', 'type' => 'uebung'], [$this->jf->id]);
    kalenderEvent('2027-06-11 19:00', '21:00', ['title' => 'Kassenprüfung', 'type' => 'dienst'])->functions()->attach($this->kassenwart->id);
});

function filteredCalendarList(array $query): Testable
{
    return Livewire::withQueryParams(['ansicht' => 'liste', 'datum' => '2027-06-01'] + $query)
        ->actingAs(test()->manager)->test(CalendarView::class);
}

test('the list filters by Abteilung', function () {
    filteredCalendarList(['zielgruppe' => 'g'.$this->jf->id])
        ->assertSee('Jugenddienst')
        ->assertDontSee('Übung Aktive')
        ->assertDontSee('Wehrversammlung')
        ->assertDontSee('Kassenprüfung');
});

test('a Funktion stands for its sub-functions', function () {
    filteredCalendarList(['zielgruppe' => 'f'.$this->vorstand->id])
        ->assertSee('Kassenprüfung')
        ->assertDontSee('Jugenddienst')
        ->assertDontSee('Wehrversammlung');
});

test('"Ganze Wehr" lists only Termine without target audience', function () {
    filteredCalendarList(['zielgruppe' => 'wehr'])
        ->assertSee('Wehrversammlung')
        ->assertDontSee('Übung Aktive')
        ->assertDontSee('Jugenddienst')
        ->assertDontSee('Kassenprüfung');
});

test('audience and Terminart combine, an unknown audience shows everything', function () {
    filteredCalendarList(['zielgruppe' => 'g'.$this->aktive->id, 'art' => 'dienst'])
        ->assertDontSee('Übung Aktive')
        ->assertDontSee('Wehrversammlung');

    filteredCalendarList(['zielgruppe' => 'g'.$this->aktive->id, 'art' => 'uebung'])
        ->assertSee('Übung Aktive')
        ->assertDontSee('Jugenddienst');

    filteredCalendarList(['zielgruppe' => 'x1; DROP TABLE kal_events'])
        ->assertSee('Wehrversammlung')
        ->assertSee('Jugenddienst');
});

test('the filter is offered and kept in the address', function () {
    Livewire::actingAs($this->manager)->test(CalendarView::class)
        ->assertSee('Alle Zielgruppen')
        ->assertSee('Ganze Wehr (ohne Zielgruppe)')
        ->assertSee('Vorstand › Kassenwart')
        ->set('audience', 'g'.$this->jf->id)
        ->assertSet('audience', 'g'.$this->jf->id);

    $this->actingAs($this->manager)->get('/kalender?ansicht=liste&datum=2027-06-01&zielgruppe=g'.$this->jf->id)
        ->assertOk()->assertSee('Jugenddienst')->assertDontSee('Übung Aktive');
});

test('a member still sees only what is visible to them', function () {
    $member = kalenderUser(attributes: ['name' => 'Hanna Hydrant']);
    $member->groups()->attach($this->aktive->id);

    Livewire::withQueryParams(['ansicht' => 'liste', 'datum' => '2027-06-01', 'zielgruppe' => 'g'.$this->jf->id])
        ->actingAs($member)->test(CalendarView::class)
        ->assertDontSee('Jugenddienst');
});
