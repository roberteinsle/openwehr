<?php

use App\Models\Group;
use App\Models\MemberFunction;
use App\Services\SearchRegistry;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Modules\Kalender\src\Livewire\CalendarView;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    activateKalender();
    $this->travelTo(Carbon::parse('2027-06-01 12:00', 'Europe/Berlin'));
    $this->manager = kalenderUser('terminverwalter', ['name' => 'Bernd Blaulicht']);
    $this->jf = Group::create(['name' => 'Jugendfeuerwehr']);

    $this->past = kalenderEvent('2027-03-02 19:00', '21:00', ['title' => 'Anwärter Knotenkunde']);
    $this->titled = kalenderEvent('2027-06-08 19:00', '21:00', ['title' => 'Prüfung der ANWÄRTER', 'type' => 'dienst']);
    $this->targeted = kalenderEvent('2027-11-09 19:00', '21:00', ['title' => 'Leiterübung', 'qualifications' => ['Anwärter']]);
    $this->youth = kalenderEvent('2027-06-10 18:00', '20:00', ['title' => 'Spieleabend', 'location' => 'Gerätehaus'], [$this->jf->id]);
});

test('the search finds coming Termine of all months by title and target audience', function () {
    Livewire::actingAs($this->manager)->test(CalendarView::class)
        ->set('search', ' anwärter ')
        ->assertSee('Prüfung der ANWÄRTER')
        ->assertSee('Leiterübung')
        ->assertSee('09.11.2027')
        ->assertSee('Kommende (2)')
        ->assertSee('Vergangene (1)')
        ->assertDontSee('Anwärter Knotenkunde')
        ->assertDontSee('Spieleabend')
        ->set('past', true)
        ->assertSee('Anwärter Knotenkunde')
        ->assertDontSee('Leiterübung')
        ->call('clearSearch')
        ->assertSet('search', '')
        ->assertSet('past', false)
        ->assertSee('Spieleabend');
});

test('it searches Abteilung, Funktion, place and Terminart, and needs every word', function () {
    $board = MemberFunction::create(['name' => 'Vorstand']);
    $cashier = MemberFunction::create(['name' => 'Kassenwart', 'parent_id' => $board->id]);
    kalenderEvent('2027-06-11 19:00', '21:00', ['title' => 'Belege sichten'])->functions()->attach($cashier->id);

    $search = fn (string $term) => Livewire::actingAs($this->manager)->test(CalendarView::class)->set('search', $term);

    $search('jugendfeuerwehr')->assertSee('Spieleabend')->assertDontSee('Leiterübung');
    $search('gerätehaus jugend')->assertSee('Spieleabend');
    $search('gerätehaus anwärter')->assertDontSee('Spieleabend')->assertSee('Keine kommenden Termine gefunden.');
    $search('vorstand')->assertSee('Belege sichten')->assertSee('Kommende (1)');
    $search('dienst prüfung')->assertSee('Prüfung der ANWÄRTER')->assertSee('Kommende (1)');
});

test('filters narrow the search', function () {
    Livewire::actingAs($this->manager)->test(CalendarView::class)
        ->set('search', 'anwärter')->set('type', 'dienst')
        ->assertSee('Prüfung der ANWÄRTER')
        ->assertDontSee('Leiterübung');
});

test('a single character does not search, wildcards and SQL are plain text', function () {
    Livewire::actingAs($this->manager)->test(CalendarView::class)->set('search', 'a')->assertDontSee('Suche beenden');

    foreach (['%%', '__', "' OR 1=1 --", '\\\\'] as $term) {
        Livewire::actingAs($this->manager)->test(CalendarView::class)->set('search', $term)
            ->assertOk()->assertSee('Kommende (0)')->assertSee('Vergangene (0)');
    }
});

test('a member finds only Termine they may see', function () {
    $member = kalenderUser(attributes: ['name' => 'Hanna Hydrant']);

    $this->actingAs($member)->get('/kalender?suche='.urlencode('anwärter'))
        ->assertOk()->assertSee('Prüfung der ANWÄRTER')->assertSee('Kommende (1)')->assertDontSee('Leiterübung');
    Livewire::actingAs($member)->test(CalendarView::class)->set('search', 'jugendfeuerwehr')->assertDontSee('Spieleabend');
});

test('hits can be ticked for the Sammeländerung, which leads back to the search', function () {
    $response = Livewire::actingAs($this->manager)->test(CalendarView::class)
        ->set('search', 'anwärter')
        ->assertSee('Alle auswählen')
        ->set('selected', [(string) $this->titled->id, (string) $this->targeted->id])
        ->call('bulkEdit');

    $response->assertRedirectContains('termine='.$this->titled->id.'%2C'.$this->targeted->id);
    expect(urldecode(urldecode($response->effects['redirect'])))->toContain('suche=anwärter');
});

test('the header search finds Termine by target audience too', function () {
    $rows = app(SearchRegistry::class)->search('Anwärter', $this->manager)['kalender.termine']['rows'];

    expect($rows->pluck('title')->all())->toBe(['Prüfung der ANWÄRTER', 'Leiterübung']);
});
