<?php

use App\Filament\Widgets\SetupChecklistWidget;
use App\Models\Group;
use App\Models\MailLog;
use App\Models\MemberFunction;
use App\Models\Module;
use App\Models\Setting;
use App\Models\User;
use App\Services\OrganizationSettings;
use App\Services\SetupChecklist;
use App\Services\SystemStatus;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->admin = User::factory()->admin()->create(['name' => 'Anna Admin']);
    $this->actingAs($this->admin);
});

/** @return array<string, bool> */
function setupState(): array
{
    return collect(app(SetupChecklist::class)->steps())->mapWithKeys(fn (array $s) => [$s['key'] => $s['done']])->all();
}

test('a new installation shows the open first steps on the admin dashboard', function () {
    expect(setupState())->each->toBeFalse()
        ->and(SetupChecklistWidget::canView())->toBeTrue();

    $this->get('/admin')->assertOk()->assertSee('Einrichtung')->assertSee('Name der Wehr')->assertSee('Backup melden');

    Livewire::test(SetupChecklistWidget::class)
        ->assertSee('0 von 9 Schritten erledigt')
        ->assertSee('(optional)');
});

test('the steps tick themselves and the widget disappears once all required ones are done', function () {
    Setting::set('org_name', 'Freiwillige Feuerwehr Musterstadt');
    app(OrganizationSettings::class)->saveLogo(base64_encode('logo'), 'image/png');
    Setting::set('org_imprint_url', 'https://www.ff-musterstadt.de/impressum');
    Setting::set('org_privacy_url', 'https://www.ff-musterstadt.de/datenschutz');
    config(['mail.default' => 'smtp']);
    MailLog::create(['sent_at' => now(), 'to' => 'hanna@example.com', 'subject' => 'Willkommen']);
    Group::create(['name' => 'Einsatzabteilung']);
    MemberFunction::create(['name' => 'Wehrführer']);
    $module = Module::firstOrCreate(['key' => 'kalender'], ['is_active' => false, 'auto_assign' => false]);
    $module->update(['is_active' => ! $module->is_active]);
    Cache::forget('modules_active_keys');
    User::factory()->create(['name' => 'Hanna Hydrant'])->forceFill(['last_login_at' => now()])->save();

    Livewire::test(SetupChecklistWidget::class)->assertSee('8 von 9 Schritten erledigt');
    expect(SetupChecklistWidget::canView())->toBeTrue();

    app(SystemStatus::class)->reportBackup('test');

    // DISPLAY_TOKEN is optional: without it the list is complete
    expect(setupState())->toMatchArray(['name' => true, 'logo' => true, 'legal' => true, 'mail' => true, 'groups' => true, 'functions' => true,
        'modules' => true, 'invite' => true, 'backup' => true, 'display' => false])
        ->and(app(SetupChecklist::class)->complete())->toBeTrue()
        ->and(SetupChecklistWidget::canView())->toBeFalse();
    $this->get('/admin')->assertOk()->assertDontSee('Schritten erledigt');
});

test('mails that only go to the log do not count as a working mail setup', function () {
    config(['mail.default' => 'log']);
    MailLog::create(['sent_at' => now(), 'to' => 'hanna@example.com', 'subject' => 'Willkommen']);

    expect(setupState()['mail'])->toBeFalse();
});

test('an admin who logged in is no invited Kamerad, and module managers never see the list', function () {
    $this->admin->forceFill(['last_login_at' => now()])->save();
    expect(setupState()['invite'])->toBeFalse();

    $manager = User::factory()->create(['name' => 'Bernd Blaulicht']);
    $this->actingAs($manager);
    expect(SetupChecklistWidget::canView())->toBeFalse();
});
