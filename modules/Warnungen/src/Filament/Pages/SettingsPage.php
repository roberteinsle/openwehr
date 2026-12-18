<?php

namespace Modules\Warnungen\src\Filament\Pages;

use App\Filament\Concerns\IsModuleArea;
use App\Filament\ModuleArea;
use App\Models\MemberFunction;
use App\Models\User;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use Modules\Warnungen\src\Models\Warning;
use Modules\Warnungen\src\Services\WarningService;
use Modules\Warnungen\WarnungenServiceProvider;

/** /admin/warnungen – admins: which sources are asked with which key, who is told, and how the sources are doing */
class SettingsPage extends Page implements ModuleArea
{
    use IsModuleArea;

    protected static ?string $slug = 'warnungen';

    protected static ?string $title = 'Warnungen';

    protected static ?string $navigationLabel = 'Einstellungen';

    protected static string|\UnitEnum|null $navigationGroup = 'Warnungen';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected string $view = 'warnungen::filament.pages.settings';

    /** @var array<string, mixed> */
    public array $form = [];

    public ?string $flash = null;

    /** @var array<string, string> */
    public array $scanResult = [];

    public static function allows(User $user): bool
    {
        return WarningService::canManage($user);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return WarningService::moduleActive() && parent::shouldRegisterNavigation();
    }

    public function mount(): void
    {
        $s = WarningService::settings();
        $this->form = [...$s, 'odl_threshold' => $s['odl_threshold'] === null ? '' : WarningService::number($s['odl_threshold']),
            'function_ids' => array_map('strval', $s['function_ids'])];
    }

    public function save(): void
    {
        $this->validate([
            'form.nina' => ['boolean'], 'form.dwd' => ['boolean'], 'form.odl' => ['boolean'],
            'form.nina_ars' => ['nullable', 'string', 'max:20'],
            'form.dwd_warncell' => ['nullable', 'string', 'max:20'],
            'form.odl_kenn' => ['nullable', 'string', 'max:20'],
            'form.odl_threshold' => ['nullable', 'string', 'max:10'],
            'form.nina_min_level' => ['required', 'integer', 'in:1,2,3,4'],
            'form.dwd_min_level' => ['required', 'integer', 'in:1,2,3,4'],
            'form.push' => ['required', 'string', 'in:'.implode(',', array_keys(WarningService::PUSH_MODES))],
            'form.function_ids' => ['array'],
            'form.function_ids.*' => ['integer', 'exists:member_functions,id'],
            'form.mail_level' => ['required', 'integer', 'in:'.implode(',', array_keys(WarningService::MAIL_LEVELS))],
        ]);

        try {
            WarningService::saveSettings([
                ...$this->form,
                'nina' => (bool) $this->form['nina'], 'dwd' => (bool) $this->form['dwd'], 'odl' => (bool) $this->form['odl'],
                'nina_ars' => (string) ($this->form['nina_ars'] ?? ''), 'dwd_warncell' => (string) ($this->form['dwd_warncell'] ?? ''),
                'odl_kenn' => (string) ($this->form['odl_kenn'] ?? ''), 'odl_threshold' => (string) ($this->form['odl_threshold'] ?? ''),
                'function_ids' => array_map('intval', (array) ($this->form['function_ids'] ?? [])),
            ]);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ['form.'.$k => $m])->all());
        }

        $this->mount();
        $this->flash = WarningService::enabledSources() === [] ? 'Gespeichert. Es ist noch keine Quelle eingeschaltet.' : 'Gespeichert. Die Quellen werden alle '.WarnungenServiceProvider::SCAN_MINUTES.' Minuten abgefragt.';
    }

    /** Ask the sources now, e.g. to check a new key */
    public function scanNow(WarningService $service): void
    {
        $this->scanResult = WarningService::enabledSources() === [] ? ['–' => 'Keine Quelle eingeschaltet.'] : $service->scan();
    }

    protected function getViewData(): array
    {
        return [
            'functions' => MemberFunction::orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all(),
            'status' => WarningService::status(),
            'enabled' => WarningService::enabledSources(),
            'sources' => Warning::SOURCES,
            'current' => WarningService::current(),
            'log' => WarningService::log(),
            'recipients' => app(WarningService::class)->recipients()->count(),
        ];
    }
}
