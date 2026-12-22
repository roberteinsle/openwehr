<?php

namespace Modules\Personalverwaltung\src\Filament\Pages;

use App\Filament\Concerns\IsModuleArea;
use App\Filament\ModuleArea;
use App\Models\Group;
use App\Models\User;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use Modules\Personalverwaltung\src\Services\PersonnelService;

/** /admin/personalverwaltung/einstellungen – Personalverwalter: which personal data is kept, self-service, Dienstausweis, Dienstzeit */
class SettingsPage extends Page implements ModuleArea
{
    use IsModuleArea;

    protected static ?string $slug = 'personalverwaltung/einstellungen';

    protected static ?string $title = 'Einstellungen Personalverwaltung';

    protected static ?string $navigationLabel = 'Einstellungen';

    protected static string|\UnitEnum|null $navigationGroup = 'Personalverwaltung';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected string $view = 'personalverwaltung::filament.pages.settings';

    public array $fields = [];

    public ?string $flash = null;

    /**
     * How the time in an Abteilung counts towards the Dienstzeit, one row per Abteilung. The keys ("r0", "r1" …)
     * stay with their row, so removing one doesn't mix up the fields of the others.
     *
     * @var array<string, array{group_id: string, rule: string, age: int|string|null}>
     */
    public array $serviceRules = [];

    public static function allows(User $user): bool
    {
        return PersonnelService::canManage($user);
    }

    public function mount(): void
    {
        $this->fields = PersonnelService::settings();
        foreach (PersonnelService::serviceRules() as $i => $rule) {
            $this->serviceRules['r'.$i] = [...$rule, 'group_id' => (string) $rule['group_id']];
        }
    }

    public function addRule(): void
    {
        $last = array_map(fn ($key) => (int) substr((string) $key, 1), array_keys($this->serviceRules));
        $this->serviceRules['r'.($last === [] ? 0 : max($last) + 1)] = ['group_id' => '', 'rule' => 'none', 'age' => 16];
    }

    public function removeRule(string $key): void
    {
        unset($this->serviceRules[$key]);
    }

    public function saveRules(PersonnelService $personnel): void
    {
        $this->resetErrorBag();
        try {
            $personnel->saveServiceRules(auth()->user(), $this->serviceRules);
        } catch (ValidationException $e) {
            $this->addError('rules', collect($e->errors())->flatten()->first());

            return;
        }
        $this->flash = 'Regeln für die Dienstzeit gespeichert.';
    }

    public function save(PersonnelService $personnel): void
    {
        $this->resetErrorBag();
        try {
            $personnel->saveSettings(auth()->user(), $this->fields);
        } catch (ValidationException $e) {
            $this->addError('settings', collect($e->errors())->flatten()->first());

            return;
        }
        $this->flash = 'Gespeichert.';
    }

    protected function getViewData(): array
    {
        return ['groups' => Group::orderBy('sort_order')->orderBy('name')->get(['id', 'name'])];
    }
}
