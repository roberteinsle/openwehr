<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\ModuleRegistry;
use App\Support\Terms;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

/**
 * Begriffe: how this Wehr names the modules and a few core words (App\Support\Terms), with presets such
 * as Österreich. Admins only.
 */
class TermsPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $slug = 'begriffe';

    protected static ?string $navigationLabel = 'Begriffe';

    protected static ?string $title = 'Begriffe';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-language';

    // Sub-menu of Einstellungen
    protected static ?string $navigationParentItem = 'Einstellungen';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.terms';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_admin;
    }

    public function mount(): void
    {
        $this->getSchema('form')->fill([
            'preset' => Terms::preset(),
            'modules' => collect(app(ModuleRegistry::class)->all())->mapWithKeys(fn (array $def, string $key) => [$key => $def['name'] === $def['default_name'] ? null : $def['name']])->all(),
            'words' => collect(Terms::WORDS)->mapWithKeys(fn (string $default, string $key) => [$key => Terms::word($key) === $default ? null : Terms::word($key)])->all(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $defaults = $this->defaults();

        return $schema
            ->schema([
                Section::make('Vorlage')
                    ->description('Füllt die Felder unten mit den üblichen Begriffen eines Landes. Danach kannst du jeden Begriff einzeln ändern; gespeichert wird erst mit „Speichern“.')
                    ->schema([
                        Forms\Components\Select::make('preset')
                            ->label('Vorlage')
                            ->options(collect(Terms::PRESETS)->map(fn (array $preset) => $preset['label'])->all())
                            ->required()
                            ->selectablePlaceholder(false)
                            ->live()
                            ->afterStateUpdated(function (?string $state, Set $set) use ($defaults) {
                                $preset = Terms::PRESETS[$state] ?? Terms::PRESETS['de'];
                                foreach (array_keys($defaults) as $key) {
                                    $set('modules.'.$key, $preset['modules'][$key] ?? null);
                                }
                                foreach (array_keys(Terms::WORDS) as $key) {
                                    $set('words.'.$key, $preset['words'][$key] ?? null);
                                }
                            }),
                    ])
                    ->columnSpanFull(),

                Section::make('Modulnamen')
                    ->description('So heißen die Module auf der Startseite, im Menü, in der Modulleiste, in der Suche und im Admin-Bereich. Leer = Standardname. Adressen (URLs) bleiben gleich.')
                    ->schema(collect($defaults)->map(fn (string $default, string $key) => Forms\Components\TextInput::make('modules.'.$key)
                        ->label($default)
                        ->placeholder($default)
                        ->maxLength(Terms::MAX_LENGTH))->values()->all())
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make('Begriffe')
                    ->description('Vorerst nur im Admin-Bereich (Menü und Formulare unter Kameraden). Leer = Standard.')
                    ->schema(collect(Terms::WORDS)->map(fn (string $default, string $key) => Forms\Components\TextInput::make('words.'.$key)
                        ->label($default)
                        ->placeholder($default)
                        ->maxLength(Terms::MAX_LENGTH))->values()->all())
                    ->columns(2)
                    ->columnSpanFull(),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $data = $this->getSchema('form')->getState();

        Terms::save((string) ($data['preset'] ?? 'de'), $data['modules'] ?? [], $this->defaults(), $data['words'] ?? []);

        Notification::make()->title('Begriffe gespeichert')->success()->send();
    }

    /** @return array<string, string> module key => name from the code, A–Z */
    private function defaults(): array
    {
        $defaults = app(ModuleRegistry::class)->defaultNames();
        asort($defaults);

        return $defaults;
    }
}
