<?php

use App\Livewire\Dashboard\Home;
use App\Models\Group;
use App\Models\MemberFunction;
use App\Models\Module;
use App\Models\User;
use App\Services\ModuleAccess;
use App\Services\OccasionRegistry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Anmeldungen\src\Models\Form;
use Modules\Aufgaben\src\Livewire\MyTasks;
use Modules\Aufgaben\src\Livewire\TaskDetail;
use Modules\Aufgaben\src\Livewire\TaskForm;
use Modules\Aufgaben\src\Livewire\TaskList;
use Modules\Aufgaben\src\Models\Task;
use Modules\Aufgaben\src\Notifications\TaskAssignedNotification;
use Modules\Aufgaben\src\Notifications\TaskDoneNotification;
use Modules\Aufgaben\src\Notifications\TaskReminderNotification;
use Modules\Aufgaben\src\Services\TaskService;
use Modules\Kalender\src\Models\Event;

beforeEach(function () {
    Module::whereIn('key', ['aufgaben', 'kalender', 'anmeldungen'])->update(['is_active' => true, 'auto_assign' => true]);
    Cache::forget('modules_active_keys');
    Notification::fake();
    $this->travelTo(Carbon::parse('2027-06-01 10:00', 'Europe/Berlin'));

    $this->wart = User::factory()->create(['name' => 'Jana Jugendwart']);
    ModuleAccess::set($this->wart, 'aufgaben', true, TaskService::ROLE);
    $this->hanna = User::factory()->create(['name' => 'Hanna Hydrant']);
    $this->bernd = User::factory()->create(['name' => 'Bernd Blaulicht']);
    $this->tasks = app(TaskService::class);
});

function aufgabe(array $data = []): Task
{
    return app(TaskService::class)->save(test()->wart, null, [
        'title' => 'Zelte aus dem Lager holen', 'due_on' => '2027-06-20',
        'user_ids' => [test()->hanna->id, test()->bernd->id], ...$data,
    ]);
}

test('an Aufgabenverteiler hands out a task to several Kameraden, who are told', function () {
    Livewire::actingAs($this->wart)->test(TaskForm::class)
        ->set('form.title', '')->set('form.due_on', '2027-05-31')->call('save')->assertHasErrors(['title', 'due_on', 'user_ids'])
        ->set('form.title', 'Zelte aus dem Lager holen')->set('form.description', 'Die großen SG 30, nicht die Kuppelzelte')
        ->set('form.due_on', '2027-06-20')->set('form.user_ids', [(string) $this->hanna->id, (string) $this->bernd->id])
        ->call('save')->assertRedirect();

    $task = Task::sole();
    expect($task->assignees->pluck('name')->all())->toBe(['Bernd Blaulicht', 'Hanna Hydrant'])
        ->and($task->created_by)->toBe($this->wart->id)->and($task->stateLabel())->toBe('Offen');
    Notification::assertSentTo([$this->hanna, $this->bernd], TaskAssignedNotification::class,
        fn ($n, $channels) => $channels === ['mail', 'database'] && str_contains($n->toMail($this->hanna)->subject, 'Zelte aus dem Lager holen'));
    Notification::assertNotSentTo($this->wart, TaskAssignedNotification::class);

    // Editing tells only the newly assigned
    $carla = User::factory()->create(['name' => 'Carla Cuttermesser']);
    Notification::fake();
    $this->tasks->save($this->wart, $task, ['title' => $task->title, 'due_on' => '2027-06-20', 'user_ids' => [$this->hanna->id, $carla->id]]);
    Notification::assertSentTo($carla, TaskAssignedNotification::class);
    Notification::assertNotSentTo([$this->hanna, $this->bernd], TaskAssignedNotification::class);
    expect($task->fresh()->assignees->pluck('id')->all())->toEqualCanonicalizing([$this->hanna->id, $carla->id]);
});

test('only Aufgabenverteiler and admins hand out tasks; Kameraden see only their own', function () {
    $task = aufgabe(['user_ids' => [$this->hanna->id]]);

    expect(fn () => $this->tasks->save($this->hanna, null, ['title' => 'x', 'due_on' => '2027-06-20', 'user_ids' => [$this->bernd->id]]))->toThrow(ValidationException::class);
    $this->actingAs($this->hanna)->get(route('aufgaben.manage'))->assertForbidden();
    $this->actingAs($this->hanna)->get(route('aufgaben.create'))->assertForbidden();
    $this->actingAs($this->hanna)->get(route('aufgaben.show', $task))->assertOk()->assertSee('Zelte aus dem Lager holen');
    $this->actingAs($this->bernd)->get(route('aufgaben.show', $task))->assertForbidden();
    $this->actingAs($this->bernd)->get(route('aufgaben.index'))->assertOk()->assertSee('keine offenen Aufgaben');
    expect(fn () => $this->tasks->complete($this->bernd, $task))->toThrow(ValidationException::class);

    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)->get(route('aufgaben.manage'))->assertOk()->assertSee('Zelte aus dem Lager holen');
    $this->actingAs($this->wart)->get(route('aufgaben.edit', $task))->assertOk();

    // Switched off: gone for everyone
    Module::where('key', 'aufgaben')->update(['is_active' => false]);
    Cache::forget('modules_active_keys');
    $this->actingAs($this->hanna)->get(route('aufgaben.index'))->assertNotFound();
});

test('each assigned Kamerad reports their part; the creator hears of each, the Vorstand once all is done', function () {
    $vorstand = User::factory()->create(['name' => 'Volker Vorstand']);
    $vorstand->functions()->attach(MemberFunction::create(['name' => 'Vorstand']));
    $task = aufgabe();

    Livewire::actingAs($this->hanna)->test(MyTasks::class)->assertSee('Zelte aus dem Lager holen')->assertSee('Zusammen mit Bernd Blaulicht · 0 von 2 erledigt')
        ->call('startComplete', $task->id)->set('note', 'Stehen im Gerätehaus')->call('complete')->assertSee('dein Teil ist als erledigt gemeldet')
        ->assertSee('dein Teil erledigt');

    $task->refresh();
    expect($task->isDone())->toBeFalse()->and($task->isDoneBy($this->hanna))->toBeTrue()->and($task->isDoneBy($this->bernd))->toBeFalse()
        ->and($task->progressLabel())->toBe('1 von 2 erledigt')
        ->and($task->assignees->firstWhere('id', $this->hanna->id)->pivot->done_note)->toBe('Stehen im Gerätehaus');
    Notification::assertSentTo($this->wart, TaskDoneNotification::class, fn ($n) => str_starts_with($n->toMail($this->wart)->subject, 'Teil erledigt')
        && str_contains(implode(' ', $n->toMail($this->wart)->introLines), 'Noch offen bei: Bernd Blaulicht'));
    Notification::assertNotSentTo($vorstand, TaskDoneNotification::class);
    expect(fn () => $this->tasks->complete($this->hanna, $task->fresh()))->toThrow(ValidationException::class);
    expect(fn () => $this->tasks->complete($this->hanna, $task->fresh(), all: true))->toThrow(ValidationException::class);

    // Reminders now go only to whoever is still open
    $this->travelTo(Carbon::parse('2027-06-18 07:20', 'Europe/Berlin'));
    $this->artisan('aufgaben:remind')->assertSuccessful();
    Notification::assertSentTo($this->bernd, TaskReminderNotification::class);
    Notification::assertNotSentTo($this->hanna, TaskReminderNotification::class);

    Notification::fake();
    Livewire::actingAs($this->bernd)->test(TaskDetail::class, ['item' => $task])->assertSee('Meinen Teil als erledigt melden')->assertDontSee('Für alle erledigt')
        ->call('complete')->assertSee('Als erledigt gemeldet');
    expect($task->fresh()->isDone())->toBeTrue()->and($task->fresh()->done_by)->toBe($this->bernd->id);
    Notification::assertSentTo([$this->wart, $vorstand], TaskDoneNotification::class, fn ($n) => str_starts_with($n->toMail($this->wart)->subject, 'Aufgabe erledigt'));
    Livewire::actingAs($this->hanna)->test(MyTasks::class)->assertSee('keine offenen Aufgaben')->assertSee('von Bernd Blaulicht');

    // The Aufgabenverteiler opens it again for everyone and deletes it
    Livewire::actingAs($this->hanna)->test(TaskDetail::class, ['item' => $task])->assertDontSee('Wieder öffnen');
    Livewire::actingAs($this->wart)->test(TaskDetail::class, ['item' => $task])->call('reopen')->assertSee('wieder offen');
    expect($task->fresh()->isDone())->toBeFalse()->and($task->fresh()->isDoneBy($this->hanna))->toBeFalse();
    Livewire::actingAs($this->wart)->test(TaskDetail::class, ['item' => $task])->call('delete')->assertRedirect(route('aufgaben.manage'));
    expect(Task::count())->toBe(0);
});

test('an Aufgabenverteiler closes a task for everyone; Jugendfeuerwehr tasks go to its Jugendwarte instead of the Vorstand', function () {
    $jf = Group::create(['name' => 'Jugendfeuerwehr', 'sort_order' => 1, 'is_youth' => true]);
    $other = Group::create(['name' => 'Jugendfeuerwehr Nachbarstadt', 'sort_order' => 2, 'is_youth' => true]);
    $this->hanna->groups()->attach($jf);
    $jugendwart = MemberFunction::create(['name' => 'Jugendwart']);
    $vorstand = User::factory()->create(['name' => 'Volker Vorstand']);
    $vorstand->functions()->attach(MemberFunction::create(['name' => 'Vorstand']));
    $own = User::factory()->create(['name' => 'Jens Jugendwart']);
    $own->functions()->attach($jugendwart);
    $own->groups()->attach($jf);
    $foreign = User::factory()->create(['name' => 'Nina Nachbar']);
    $foreign->functions()->attach($jugendwart);
    $foreign->groups()->attach($other);
    $task = aufgabe();

    Livewire::actingAs($this->wart)->test(TaskDetail::class, ['item' => $task])->set('note', 'Hat der Gerätewart schon erledigt')
        ->call('complete', true)->assertSee('für alle erledigt');
    $task->refresh();
    expect($task->isDone())->toBeTrue()->and($task->done_by)->toBe($this->wart->id)->and($task->done_note)->toBe('Hat der Gerätewart schon erledigt')
        ->and($task->isDoneBy($this->bernd))->toBeTrue();
    Notification::assertSentTo($own, TaskDoneNotification::class, fn ($n) => str_contains(implode(' ', $n->toMail($own)->introLines), 'für alle als erledigt'));
    Notification::assertNotSentTo([$foreign, $vorstand, $this->wart], TaskDoneNotification::class);
    expect(app(TaskService::class)->overseers(aufgabe(['user_ids' => [$this->bernd->id]])->load('assignees.groups'))->pluck('id')->all())->toBe([$vorstand->id]);
});

test('reminders: once before the due date and once when it has passed, each claimed once', function () {
    $task = aufgabe(['due_on' => '2027-06-10']);

    $this->travelTo(Carbon::parse('2027-06-07 07:20', 'Europe/Berlin'));
    $this->artisan('aufgaben:remind')->assertSuccessful();
    Notification::assertNotSentTo($this->hanna, TaskReminderNotification::class);

    $this->travelTo(Carbon::parse('2027-06-08 07:20', 'Europe/Berlin'));
    $this->artisan('aufgaben:remind')->assertSuccessful();
    Notification::assertSentTo([$this->hanna, $this->bernd], TaskReminderNotification::class, fn ($n) => str_starts_with($n->toMail($this->hanna)->subject, 'Erinnerung'));
    Notification::fake();
    $this->artisan('aufgaben:remind')->assertSuccessful();
    Notification::assertNothingSent();

    $this->travelTo(Carbon::parse('2027-06-11 07:20', 'Europe/Berlin'));
    $this->artisan('aufgaben:remind')->assertSuccessful();
    Notification::assertSentTo($this->hanna, TaskReminderNotification::class, fn ($n) => str_starts_with($n->toMail($this->hanna)->subject, 'Aufgabe überfällig'));
    Notification::fake();
    $this->artisan('aufgaben:remind')->assertSuccessful();
    Notification::assertNothingSent();

    // A new due date asks again; done tasks are never reminded
    $this->tasks->save($this->wart, $task->fresh(), ['title' => $task->title, 'due_on' => '2027-06-12', 'user_ids' => [$this->hanna->id]]);
    expect($task->fresh()->reminded_before_at)->toBeNull();
    $this->tasks->complete($this->hanna, $task->fresh());
    $this->travelTo(Carbon::parse('2027-06-13 07:20', 'Europe/Berlin'));
    $this->artisan('aufgaben:remind')->assertSuccessful();
    Notification::assertNotSentTo($this->hanna, TaskReminderNotification::class);
});

test('a task due within two days gets no extra reminder right after the assignment', function () {
    aufgabe(['due_on' => '2027-06-02']);
    $this->artisan('aufgaben:remind')->assertSuccessful();
    Notification::assertNotSentTo($this->hanna, TaskReminderNotification::class);
});

test('Anlässe come from the Kalender and the Anmeldungen; the list groups by Anlass', function () {
    $event = Event::create(['title' => 'Sommerfest', 'type' => 'veranstaltung', 'starts_at' => Carbon::parse('2027-07-03 14:00', 'Europe/Berlin'), 'ends_at' => Carbon::parse('2027-07-03 22:00', 'Europe/Berlin')]);
    Event::create(['title' => 'Abgesagt', 'type' => 'veranstaltung', 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHour(), 'cancelled_at' => now()]);
    $form = Form::create(['title' => 'Zeltlager', 'starts_on' => '2027-07-12', 'ends_on' => '2027-07-18', 'fields' => [], 'consents' => [], 'group_ids' => [], 'status' => 'open']);
    $admin = User::factory()->create(['is_admin' => true]);

    $options = app(OccasionRegistry::class)->options($admin)->pluck('label', 'ref');
    expect($options->all())->toBe(['kalender:'.$event->id => 'Sommerfest (Termin, 03.07.2027)', 'anmeldungen:'.$form->id => 'Zeltlager (Anmeldung, 12.07.2027)']);

    ModuleAccess::set($admin, 'aufgaben', true);
    $tent = $this->tasks->save($admin, null, ['title' => 'Zelte aus dem Lager holen', 'due_on' => '2027-07-10', 'user_ids' => [$this->hanna->id], 'occasion' => 'anmeldungen:'.$form->id]);
    $this->tasks->save($admin, null, ['title' => 'Grill reinigen', 'due_on' => '2027-07-01', 'user_ids' => [$this->bernd->id], 'occasion' => 'kalender:'.$event->id]);
    $this->tasks->save($admin, null, ['title' => 'Schläuche prüfen', 'due_on' => '2027-06-05', 'user_ids' => [$this->bernd->id]]);
    expect($tent->occasion_title)->toBe('Zeltlager (Anmeldung, 12.07.2027)');
    expect(fn () => $this->tasks->save($admin, null, ['title' => 'x', 'due_on' => '2027-07-01', 'user_ids' => [$this->bernd->id], 'occasion' => 'kalender:999999']))->toThrow(ValidationException::class);

    Livewire::actingAs($admin)->test(TaskList::class)
        ->assertSeeInOrder(['Schläuche prüfen', 'Sommerfest (Termin, 03.07.2027)', 'Grill reinigen', 'Zeltlager (Anmeldung, 12.07.2027)', 'Zelte aus dem Lager holen'])
        ->set('occasion', 'anmeldungen:'.$form->id)->assertSee('Zelte aus dem Lager holen')->assertDontSee('Grill reinigen')
        ->set('occasion', '-')->assertSee('Schläuche prüfen')->assertDontSee('Zelte aus dem Lager holen');
    $this->actingAs($this->hanna)->get(route('aufgaben.show', $tent))->assertSee('href="'.route('anmeldungen.show', $form).'"', false);

    // The Anlass's module switched off: the stored title stays, without a link
    Module::where('key', 'anmeldungen')->update(['is_active' => false]);
    Cache::forget('modules_active_keys');
    expect($tent->fresh()->occasionInfo())->toBe(['label' => 'Zeltlager (Anmeldung, 12.07.2027)', 'url' => null])
        ->and(app(OccasionRegistry::class)->find('anmeldungen:'.$form->id))->toBeNull()
        ->and(app(OccasionRegistry::class)->find("kalender:1' OR '1'='1"))->toBeNull();
});

test('the start page card shows the own open tasks, red while one is overdue', function () {
    aufgabe(['title' => 'Grill reinigen', 'due_on' => '2027-06-03', 'user_ids' => [$this->hanna->id]]);
    aufgabe(['title' => 'Zelte aus dem Lager holen', 'due_on' => '2027-06-20', 'user_ids' => [$this->hanna->id]]);

    Livewire::actingAs($this->hanna)->test(Home::class)->assertSee('2 offene Aufgaben')->assertSee('Als Nächstes: Grill reinigen');
    Livewire::actingAs($this->bernd)->test(Home::class)->assertDontSee('offene Aufgabe');

    $this->travelTo(Carbon::parse('2027-06-05 10:00', 'Europe/Berlin'));
    Livewire::actingAs($this->hanna)->test(Home::class)->assertSee('1 überfällig');
});
