<?php

use App\Models\Group;
use App\Models\Module;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Personalverwaltung\src\Filament\Pages\SettingsPage;
use Modules\Personalverwaltung\src\Livewire\MemberFile;
use Modules\Personalverwaltung\src\Models\HistoryEntry;
use Modules\Personalverwaltung\src\Models\HistoryFile;
use Modules\Personalverwaltung\src\Services\PersonnelService;
use Modules\Personalverwaltung\src\Support\ServiceTime;

beforeEach(function () {
    Module::where('key', 'personalverwaltung')->update(['is_active' => true]);
    Cache::forget('modules_active_keys');
    $this->travelTo(Carbon::parse('2027-06-01 12:00', 'Europe/Berlin'));
    $this->pv = User::factory()->create();
    $this->pv->moduleAccess()->create(['module' => 'personalverwaltung', 'role' => 'personalverwalter']);
    $this->p = app(PersonnelService::class);
});

/** A Kamerad with a hand-made Diensthistorie */
function historyMember(array $entries, array $attributes = []): User
{
    $user = User::factory()->create(['joined_at' => '2000-03-01', ...$attributes]);
    HistoryEntry::where('user_id', $user->id)->delete();   // without the synced rows
    foreach ($entries as [$kind, $label, $since, $until, $ref]) {
        HistoryEntry::create(['user_id' => $user->id, 'kind' => $kind, 'label' => $label, 'since' => $since, 'until' => $until, 'ref_id' => $ref ?? null]);
    }

    return $user;
}

test('an uninterrupted career counts from the Eintritt, anniversaries on the day', function () {
    $u = historyMember([['status', 'Aktiv', '2000-03-01', null, null]]);
    expect(ServiceTime::years($u))->toBe(27)
        ->and(ServiceTime::reachedOn($u, 25)->toDateString())->toBe('2025-03-01')
        ->and(ServiceTime::years($u, Carbon::parse('2025-02-28')))->toBe(24)
        ->and(ServiceTime::years($u, Carbon::parse('2025-03-01')))->toBe(25);
});

test('an interruption is not counted and moves the Ehrung', function () {
    $u = historyMember([
        ['status', 'Aktiv', '2000-03-01', '2009-12-31', null],
        ['status', 'Ausgetreten', '2010-01-01', '2011-12-31', null],
        ['status', 'Aktiv', '2012-01-01', null, null],
    ]);
    $st = ServiceTime::on($u);
    expect($st['gaps'])->toBe(730)->and($st['years'])->toBe(25)
        ->and(ServiceTime::reachedOn($u, 25)->toDateString())->toBe('2027-03-01');

    $type = $this->p->saveHonorType($this->pv, null, 'Ehrenzeichen 25 Jahre', 25);
    $due = $this->p->dueHonors($this->pv, 2027, $u);
    expect($due)->toHaveCount(1)->and($due[0]['reached_on']->toDateString())->toBe('2027-03-01')
        ->and($this->p->dueHonors($this->pv, 2026, $u))->toHaveCount(0);
});

test('Dienstzeit in another Wehr counts; Jugendfeuerwehr only from the chosen age', function () {
    $other = historyMember([
        ['service', 'FF Nachbarstadt', '1995-03-01', '2000-02-29', null],
        ['status', 'Aktiv', '2000-03-01', null, null],
    ]);
    expect(ServiceTime::on($other))->years->toBe(32)->start->toDateString()->toBe('1995-03-01')
        ->and(ServiceTime::on($other)['other'])->toBeGreaterThan(1800);

    $jf = Group::create(['name' => 'Jugendfeuerwehr', 'sort_order' => 2]);
    Livewire::actingAs($this->pv)->test(SettingsPage::class)->call('addRule')->set('serviceRules.r0', ['group_id' => (string) $jf->id, 'rule' => 'age', 'age' => 16])->call('saveRules')->assertHasNoErrors();

    $kid = historyMember([
        ['status', 'Aktiv', '1993-06-01', null, null],
        ['group', 'Jugendfeuerwehr', '1993-06-01', '2001-05-31', $jf->id],
    ], ['birth_date' => '1983-06-01']);
    $st = ServiceTime::on($kid);
    expect($st['start']->toDateString())->toBe('1999-06-01')->and($st['years'])->toBe(28)->and($st['excluded']['Jugendfeuerwehr'])->toBeGreaterThan(2000);

    // Without birth date the JF time counts fully, with a hint
    $unknown = historyMember([['status', 'Aktiv', '1993-06-01', null, null], ['group', 'Jugendfeuerwehr', '1993-06-01', '2001-05-31', $jf->id]]);
    expect(ServiceTime::on($unknown))->years->toBe(34)->notes->toHaveCount(1);

    // "zählt nicht"
    Livewire::actingAs($this->pv)->test(SettingsPage::class)->set('serviceRules.r0.rule', 'none')->call('saveRules');
    expect(ServiceTime::on($kid)['start']->toDateString())->toBe('2001-06-01');

    $this->actingAs($this->pv)->get(route('personalverwaltung.member', $kid))->assertOk()
        ->assertSee('Anrechenbare Dienstzeit: 26 Jahre')->assertSee('Jugendfeuerwehr nicht angerechnet');
});

test('each Abteilung has its own rule: Kinderfeuerwehr not at all, Jugendfeuerwehr from an age', function () {
    $kf = Group::create(['name' => 'Kinderfeuerwehr', 'sort_order' => 3]);
    $jf = Group::create(['name' => 'Jugendfeuerwehr', 'sort_order' => 2]);
    $kid = historyMember([
        ['status', 'Aktiv', '2007-06-01', null, null],
        ['group', 'Kinderfeuerwehr', '2007-06-01', '2011-05-31', $kf->id],
        ['group', 'Jugendfeuerwehr', '2011-06-01', '2019-05-31', $jf->id],
    ], ['birth_date' => '2001-06-01']);
    expect(ServiceTime::on($kid))->years->toBe(20)->excluded->toBe([]);

    $page = Livewire::actingAs($this->pv)->test(SettingsPage::class)->assertSee('Noch keine Regel')
        ->call('addRule')->set('serviceRules.r0.group_id', (string) $kf->id)
        ->call('addRule')->set('serviceRules.r1', ['group_id' => (string) $jf->id, 'rule' => 'age', 'age' => 16])
        ->call('saveRules')->assertHasNoErrors();
    $st = ServiceTime::on($kid);
    expect($st['start']->toDateString())->toBe('2017-06-01')->and($st['years'])->toBe(10)
        ->and($st['excluded'])->toBe(['Kinderfeuerwehr' => 1461, 'Jugendfeuerwehr' => 2192])
        ->and(ServiceTime::reachedOn($kid, 25)->toDateString())->toBe('2042-06-01');
    $this->actingAs($this->pv)->get(route('personalverwaltung.member', $kid))->assertOk()
        ->assertSee('Kinderfeuerwehr nicht angerechnet')->assertSee('Jugendfeuerwehr nicht angerechnet');

    // Without a birth date only the rule with an age can't be applied
    $kid->update(['birth_date' => null]);
    expect(ServiceTime::on($kid->fresh()))->years->toBe(16)->notes->toBe(['Ohne Geburtsdatum zählt diese Zeit ganz: Jugendfeuerwehr.']);

    // A Betreuer keeps the time with "ab 18", the children don't get any
    $page->set('serviceRules.r0.rule', 'age')->set('serviceRules.r0.age', 18)->call('saveRules')->assertHasNoErrors();
    $carer = historyMember([['status', 'Aktiv', '2010-06-01', null, null], ['group', 'Kinderfeuerwehr', '2010-06-01', null, $kf->id]], ['birth_date' => '1980-01-01']);
    expect(ServiceTime::on($carer))->years->toBe(17)->excluded->toBe([]);

    // Removing a row removes only that rule
    $page->call('removeRule', 'r0')->call('saveRules')->assertHasNoErrors();
    expect(PersonnelService::serviceRules())->toBe([['group_id' => $jf->id, 'rule' => 'age', 'age' => 16]]);
});

test('time in two such Abteilungen at once is taken off only once', function () {
    [$a, $b] = [Group::create(['name' => 'Kinderfeuerwehr']), Group::create(['name' => 'Jugendfeuerwehr'])];
    $this->p->saveServiceRules($this->pv, [['group_id' => $a->id, 'rule' => 'none'], ['group_id' => $b->id, 'rule' => 'none']]);
    $kid = historyMember([
        ['status', 'Aktiv', '2020-01-01', null, null],
        ['group', 'Kinderfeuerwehr', '2020-01-01', '2020-01-10', $a->id],
        ['group', 'Jugendfeuerwehr', '2020-01-06', '2020-01-20', $b->id],
    ]);
    expect(ServiceTime::on($kid))->excluded->toBe(['Kinderfeuerwehr' => 10, 'Jugendfeuerwehr' => 10])->start->toDateString()->toBe('2020-01-21');
});

test('the former single rule for the Jugendfeuerwehr still counts and is shown', function () {
    $jf = Group::create(['name' => 'Jugendfeuerwehr']);
    Setting::set('personalverwaltung.service_rules', json_encode(['youth_group_id' => $jf->id, 'youth_rule' => 'age', 'youth_age' => 17]));
    expect(PersonnelService::serviceRules())->toBe([['group_id' => $jf->id, 'rule' => 'age', 'age' => 17]]);
    Livewire::actingAs($this->pv)->test(SettingsPage::class)->assertSet('serviceRules.r0', ['group_id' => (string) $jf->id, 'rule' => 'age', 'age' => 17])
        ->call('saveRules')->assertHasNoErrors();
    expect(PersonnelService::serviceRules())->toBe([['group_id' => $jf->id, 'rule' => 'age', 'age' => 17]]);

    // It could also be saved without an Abteilung
    Setting::set('personalverwaltung.service_rules', json_encode(['youth_group_id' => null, 'youth_rule' => 'full', 'youth_age' => 16]));
    expect(PersonnelService::serviceRules())->toBe([]);
});

test('rules are checked before saving', function (array $rows) {
    $jf = Group::create(['name' => 'Jugendfeuerwehr']);
    $rows = array_map(fn ($row) => is_array($row) && ($row['group_id'] ?? null) === 'jf' ? [...$row, 'group_id' => (string) $jf->id] : $row, $rows);
    Livewire::actingAs($this->pv)->test(SettingsPage::class)->set('serviceRules', $rows)->call('saveRules')->assertHasErrors('rules');
    expect(PersonnelService::serviceRules())->toBe([]);
})->with([
    'no Abteilung' => [['r0' => ['group_id' => '', 'rule' => 'none', 'age' => 16]]],
    'unknown Abteilung' => [['r0' => ['group_id' => '999999', 'rule' => 'none', 'age' => 16]]],
    'unknown rule' => [['r0' => ['group_id' => 'jf', 'rule' => 'half', 'age' => 16]]],
    'age too high' => [['r0' => ['group_id' => 'jf', 'rule' => 'age', 'age' => 40]]],
    'age missing' => [['r0' => ['group_id' => 'jf', 'rule' => 'age', 'age' => '']]],
    'twice' => [['r0' => ['group_id' => 'jf', 'rule' => 'none', 'age' => 16], 'r1' => ['group_id' => 'jf', 'rule' => 'full', 'age' => 16]]],
]);

test('only Personalverwalter change the rules', function () {
    $this->p->saveServiceRules(User::factory()->create(), []);
})->throws(ValidationException::class);

test('Ereignisse with one date and Nachweise at the entries', function () {
    $hanna = User::factory()->create(['name' => 'Hanna Hydrant', 'joined_at' => '2015-04-01']);
    $hanna->moduleAccess()->create(['module' => 'personalverwaltung']);

    $file = Livewire::actingAs($this->pv)->test(MemberFile::class, ['member' => $hanna])
        ->set('stage', ['kind' => 'event', 'label' => 'Verpflichtung', 'since' => '', 'until' => '', 'note' => ''])->call('addStage')->assertHasErrors('history_since')
        ->set('stage', ['kind' => 'event', 'label' => 'Verpflichtung', 'since' => '2015-05-12', 'until' => '2016-01-01', 'note' => ''])->call('addStage')->assertHasNoErrors()
        ->assertSee('Ereignisse')->assertSee('am 12.05.2015');
    $event = HistoryEntry::where('kind', 'event')->sole();
    expect($event->until)->toBeNull()->and($event->isCurrent())->toBeFalse();

    $this->travelBack();   // Livewire's temporary uploads are signed with the real clock
    $file->call('$set', 'attaching', $event->id)
        ->set('upload', UploadedFile::fake()->createWithContent('Verpflichtung.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"))->call('saveFile')->assertHasNoErrors()->assertSee('Verpflichtung.pdf');
    $doc = HistoryFile::sole();

    // The Kamerad sees and opens his own Nachweis, another Kamerad does not
    $this->actingAs($hanna)->get(route('personalverwaltung.own'))->assertSee('Verpflichtung.pdf');
    $this->get(route('personalverwaltung.history-file', $doc))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $stranger = User::factory()->create();
    $stranger->moduleAccess()->create(['module' => 'personalverwaltung']);
    $this->actingAs($stranger)->get(route('personalverwaltung.history-file', $doc))->assertForbidden();

    // An Ereignis can be deleted; its Nachweis goes with it
    Livewire::actingAs($this->pv)->test(MemberFile::class, ['member' => $hanna])->call('deleteStage', $event->id)->assertHasNoErrors();
    expect(HistoryFile::count())->toBe(0);
});
