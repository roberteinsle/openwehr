<?php

use App\Models\Module;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Modules\Atemschutz\src\Livewire\Board;
use Modules\Atemschutz\src\Services\MonitorService;
use Modules\Ausruestung\src\Livewire\StocktakeForm;
use Modules\Einsatzbericht\src\Livewire\Members;
use Modules\Einsatzbericht\src\Livewire\ReportList;
use Modules\Einsatzbericht\src\Livewire\Statistics;
use Modules\Einsatzbericht\src\Services\ReportService;
use Modules\Expositionen\src\Livewire\CrewForm;
use Modules\Kalender\src\Livewire\EventForm;
use Modules\Kalender\src\Livewire\PollForm;
use Modules\Kalender\src\Livewire\Sources;
use Modules\Kalender\src\Models\Source;
use Modules\Personalverwaltung\src\Livewire\Access;
use Modules\Schichtplan\src\Livewire\PlanCreate;
use Modules\Schichtplan\src\Livewire\PlanEditor;
use Modules\Schichtplan\src\Models\Plan;
use Modules\Schichtplan\src\Services\PlanService;
use Modules\Schluessel\src\Livewire\KeyForm;

beforeEach(function () {
    Module::query()->update(['is_active' => true]);
    Cache::forget('modules_active_keys');
    $this->user = User::factory()->admin()->create(['name' => 'Bernd Blaulicht']);
    // Keeps plain access to every module, so only the missing role can refuse
    foreach (['atemschutz', 'ausruestung', 'einsatzbericht', 'expositionen', 'kalender', 'personalverwaltung', 'schichtplan', 'schluessel'] as $module) {
        $this->user->moduleAccess()->create(['module' => $module]);
    }
});

/** The role is taken away while the page stays open */
function withdrawRole(User $user): void
{
    $user->update(['is_admin' => false]);
    test()->actingAs($user->fresh());
}

test('a page still open refuses every action once the role is gone', function (string $component) {
    $this->actingAs($this->user);
    $props = match ($component) {
        Board::class => ['operation' => app(MonitorService::class)->startOperation($this->user, 'Übung', 'einsatz', null)],
        CrewForm::class => ['report' => app(ReportService::class)->create($this->user)],
        default => [],
    };
    $page = Livewire::test($component, $props)->assertOk();
    withdrawRole($this->user);
    $page->call('$refresh')->assertForbidden();
})->with([
    Board::class, StocktakeForm::class, Members::class, ReportList::class, Statistics::class, CrewForm::class,
    EventForm::class, PollForm::class, Sources::class, Access::class, PlanCreate::class, KeyForm::class,
]);

test('without the role nothing is written: external calendar and Schichtplan', function () {
    Http::fake();
    $plan = app(PlanService::class)->create(['title' => 'Dorffest', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHours(2), 'shift_minutes' => 60], $this->user);
    $sources = Livewire::actingAs($this->user)->test(Sources::class)->set('name', 'KFV')->set('url', 'https://kfv.example.com/k.ics')->set('type', 'veranstaltung');
    $editor = Livewire::actingAs($this->user)->test(PlanEditor::class, ['plan' => $plan]);
    withdrawRole($this->user);

    $sources->call('add')->assertForbidden();
    $editor->call('delete')->assertForbidden();
    expect(Source::count())->toBe(0)->and(Plan::whereKey($plan->id)->exists())->toBeTrue();
    Http::assertNothingSent();
});
