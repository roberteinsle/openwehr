<?php

use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Kalender\src\Livewire\BulkEdit;
use Modules\Kalender\src\Livewire\CalendarView;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    activateKalender();
    $this->travelTo(Carbon::parse('2027-11-15 12:00', 'Europe/Berlin'));
    $this->manager = kalenderUser('terminverwalter', ['name' => 'Bernd Blaulicht']);

    $this->november = kalenderEvent('2027-11-20 19:00', '21:00', ['title' => 'Novemberdienst']);
    kalenderEvent('2028-01-31 19:00', '21:00', ['title' => 'Januardienst']);
    kalenderEvent('2028-02-01 19:00', '21:00', ['title' => 'Februardienst']);
    kalenderEvent('2028-04-30 19:00', '21:00', ['title' => 'Aprildienst']);
    kalenderEvent('2028-10-31 19:00', '21:00', ['title' => 'Oktoberdienst']);
    kalenderEvent('2028-11-01 19:00', '21:00', ['title' => 'Folgejahr']);
});

function calendarList(array $query = []): Testable
{
    return Livewire::withQueryParams(['ansicht' => 'liste', 'datum' => '2027-11-15'] + $query)
        ->actingAs(test()->manager)->test(CalendarView::class);
}

test('the list shows one month unless a longer period is chosen', function () {
    calendarList()
        ->assertSee('November 2027')
        ->assertSee('Novemberdienst')
        ->assertDontSee('Januardienst')
        ->set('span', 3)
        ->assertSee('November 2027 – Januar 2028')
        ->assertSee('Januardienst')
        ->assertDontSee('Februardienst')
        ->set('span', 6)
        ->assertSee('November 2027 – April 2028')
        ->assertSee('Aprildienst')
        ->assertDontSee('Oktoberdienst')
        ->set('span', 12)
        ->assertSee('November 2027 – Oktober 2028')
        ->assertSeeInOrder(['Novemberdienst', 'Januar 2028', 'Januardienst', 'Februar 2028', 'Februardienst', 'Oktoberdienst'])
        ->assertDontSee('Folgejahr');
});

test('paging moves by the chosen period in the list and by one month in the month view', function () {
    calendarList(['zeitraum' => '3'])
        ->call('shift', 1)
        ->assertSet('date', '2028-02-01')
        ->assertSee('Februar – April 2028')
        ->call('shift', -1)
        ->assertSet('date', '2027-11-01')
        ->call('setView', 'monat')
        ->call('shift', 1)
        ->assertSet('date', '2027-12-01');
});

test('the period is read from the address, anything else means one month', function (string $value, int $span) {
    calendarList(['zeitraum' => $value])->assertSet('span', $span);
    $this->actingAs($this->manager)->get('/kalender?ansicht=liste&datum=2027-11-01&zeitraum='.urlencode($value))->assertOk();
})->with([['12', 12], ['2', 1], ['0', 1], ['-3', 1], ['9999', 1], ['abc', 1], ["3' OR 1=1 --", 1]]);

test('an unknown period set from the browser means one month', function () {
    calendarList()->set('span', 500)->assertSet('span', 1)->assertDontSee('Januardienst');
});

test('an event over several days stands on each of them, also across months', function () {
    kalenderEvent('2027-11-30 18:00', attributes: ['title' => 'Zeltlager', 'ends_at' => Carbon::parse('2027-12-02 10:00', 'Europe/Berlin')]);

    $days = calendarList(['zeitraum' => '3'])->viewData('days');
    $with = collect($days)->filter(fn ($day) => $day['events']->contains('title', 'Zeltlager'))->map(fn ($day) => $day['date']->toDateString())->values()->all();
    expect($with)->toBe(['2027-11-30', '2027-12-01', '2027-12-02']);
});

test('the Sammeländerung leads back to the same period', function () {
    calendarList(['zeitraum' => '6'])
        ->set('selected', [(string) $this->november->id])
        ->call('bulkEdit')
        ->assertRedirectContains(urlencode('zeitraum=6'));
});

test('"Alle auswählen" takes no more than the Sammeländerung can change', function () {
    foreach (range(1, BulkEdit::MAX) as $i) {
        kalenderEvent('2027-12-01 08:00', '09:00', ['title' => 'Dienst '.$i]);
    }

    calendarList()->assertSee('Alle auswählen');
    calendarList(['zeitraum' => '3'])->assertDontSee('Alle auswählen')->assertSee('Die ersten 100 auswählen');
});
