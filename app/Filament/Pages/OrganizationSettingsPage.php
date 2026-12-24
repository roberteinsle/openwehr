<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Services\AvatarService;
use App\Services\OrganizationSettings;
use App\Services\ServiceSettings;
use App\Support\FireRanks;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * @property-read Schema $form
 * @property-read Schema $servicesForm
 */
class OrganizationSettingsPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $slug = 'einstellungen';

    protected static ?string $navigationLabel = 'Einstellungen';

    protected static ?string $title = 'Einstellungen';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.organization-settings';

    public string $org_name = '';

    public string $org_short_name = '';

    public string $org_salutation = '';

    public string $org_code_prefix = '';

    public ?string $org_imprint_url = null;

    public ?string $org_privacy_url = null;

    /** Bundesland: decides the Dienstgrad list (FireRanks) */
    public ?string $org_state = null;

    /** Logo formats with their file extensions */
    private const LOGO_TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/svg+xml' => 'svg'];

    /** @var array<int, TemporaryUploadedFile>|null */
    public ?array $logo = [];

    /** @var array<string, mixed> Dienste: API keys (never sent to the browser) and the AI model */
    public ?array $servicesData = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->is_admin;
    }

    public function mount(): void
    {
        $org = app(OrganizationSettings::class);

        $this->form->fill([
            'org_name' => $org->name(),
            'org_short_name' => $org->shortName(),
            'org_salutation' => $org->salutation(),
            'org_code_prefix' => $org->codePrefix(),
            'org_state' => FireRanks::preset(),
            'org_imprint_url' => $org->imprintUrl(),
            'org_privacy_url' => $org->privacyUrl(),
        ]);

        // The saved keys are never sent to the browser, only the model
        $this->servicesForm->fill(['openrouter_model' => app(ServiceSettings::class)->aiModel()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Wehrname')
                    ->schema([
                        Forms\Components\TextInput::make('org_name')
                            ->label('Vollständiger Name')
                            ->placeholder('Freiwillige Feuerwehr Musterstadt')
                            ->helperText('Wird in Mails und im Admin-Bereich angezeigt.')
                            ->maxLength(150),

                        Forms\Components\TextInput::make('org_short_name')
                            ->label('Kurzname')
                            ->placeholder('FF Musterstadt')
                            ->helperText('Kompakte Darstellung, z. B. in der Navigation.')
                            ->maxLength(60),

                        Forms\Components\TextInput::make('org_salutation')
                            ->label('Mail-Signatur')
                            ->placeholder('Deine Freiwillige Feuerwehr Musterstadt')
                            ->helperText('Schlusszeile in allen ausgehenden Mails.')
                            ->maxLength(200),
                    ])
                    ->columnSpanFull(),

                Section::make('Impressum und Datenschutz')
                    ->description('Stehen als Links auf der Anmeldeseite, im Eltern-Bereich, unter jeder Seite und auf den Seiten ohne Anmeldung. Welche Angaben die Datenschutzhinweise brauchen, steht im Handbuch unter „Datenschutz für Betreiber“.')
                    ->schema([
                        Forms\Components\TextInput::make('org_imprint_url')
                            ->label('Adresse des Impressums')
                            ->placeholder('https://www.ff-musterstadt.de/impressum')
                            ->helperText('Meist das Impressum der Wehr oder der Gemeinde.')
                            ->url()
                            ->startsWith(['https://', 'http://'])
                            ->maxLength(500),

                        Forms\Components\TextInput::make('org_privacy_url')
                            ->label('Adresse der Datenschutzhinweise')
                            ->placeholder('https://www.ff-musterstadt.de/datenschutz-app')
                            ->helperText('Eine Seite, die auch diese App beschreibt, nicht nur die Webseite.')
                            ->url()
                            ->startsWith(['https://', 'http://'])
                            ->maxLength(500),
                    ])
                    ->columnSpanFull(),

                Section::make('Bundesland und Dienstgrade')
                    ->schema([
                        Forms\Components\Select::make('org_state')
                            ->label('Bundesland')
                            ->options(FireRanks::presets())
                            ->in(array_keys(FireRanks::PRESETS))
                            ->required()
                            ->selectablePlaceholder(false)
                            ->live()
                            ->helperText(function (Get $get) {
                                $preset = FireRanks::PRESETS[$get('org_state')] ?? FireRanks::PRESETS[FireRanks::DEFAULT];

                                return 'Bestimmt die Dienstgrade bei Kameraden und beim Befördern. Liste: '
                                    .implode(', ', FireRanks::ranksOf($preset, 'male')).'. Quelle: '.$preset['source']
                                    .'. Gespeicherte Dienstgrade bleiben beim Wechsel erhalten. Die Adresssuche sucht in dem Land (Deutschland oder Österreich), in dem das Bundesland liegt.';
                            }),
                    ])
                    ->columnSpanFull(),

                Section::make('Kleiderkammer')
                    ->schema([
                        Forms\Components\TextInput::make('org_code_prefix')
                            ->label('Code-Präfix')
                            ->placeholder('WEHR')
                            ->helperText('Wird jedem Artikelcode vorangestellt, z. B. „WEHREJA0001". Nur Groß-Buchstaben und Ziffern (2–6 Zeichen). Änderungen wirken sich nur auf neue Codes aus.')
                            ->maxLength(6)
                            ->minLength(2)
                            ->regex('/^[A-Z0-9]+$/')
                            ->validationMessages([
                                'regex' => 'Nur Großbuchstaben (A–Z) und Ziffern (0–9) erlaubt.',
                            ]),
                    ])
                    ->columnSpanFull(),

                Section::make('Logo')
                    ->schema([
                        // Not stored on a disk: save() keeps the logo in the database
                        Forms\Components\FileUpload::make('logo')
                            ->label('Logo hochladen')
                            ->image()
                            ->storeFiles(false)
                            ->maxSize(2048)
                            ->acceptedFileTypes(array_keys(self::LOGO_TYPES))
                            ->helperText('PNG, JPEG, WebP oder SVG, höchstens 2 MB. Wird im Header, bei der Anmeldung und auf dem Wachen-Monitor angezeigt.')
                            ->nullable(),
                    ])
                    ->columnSpanFull(),
            ])
            ->statePath('');
    }

    public function save(AvatarService $avatarService): void
    {
        $data = $this->form->getState();
        $org = app(OrganizationSettings::class);

        Setting::set('org_name', $data['org_name'] ?: null);
        Setting::set('org_short_name', $data['org_short_name'] ?: null);
        Setting::set('org_salutation', $data['org_salutation'] ?: null);
        Setting::set('org_code_prefix', $data['org_code_prefix'] ?: null);
        Setting::set('org_imprint_url', $data['org_imprint_url'] ?: null);
        Setting::set('org_privacy_url', $data['org_privacy_url'] ?: null);
        FireRanks::choose($data['org_state'] ?? null);

        $file = collect(is_array($data['logo'] ?? null) ? $data['logo'] : [$data['logo'] ?? null])
            ->first(fn ($f) => $f instanceof TemporaryUploadedFile);
        if ($file) {
            $org->saveLogo(base64_encode((string) file_get_contents($file->getRealPath())), $this->logoMime($file));
            $this->logo = [];
        }

        Notification::make()->title($file ? 'Einstellungen und Logo gespeichert' : 'Einstellungen gespeichert')->success()->send();
    }

    /** SVGs are often detected as text/xml or image/svg; the extension decides then */
    private function logoMime(TemporaryUploadedFile $file): string
    {
        $mime = (string) $file->getMimeType();
        if (isset(self::LOGO_TYPES[$mime])) {
            return $mime;
        }

        return array_search(strtolower($file->getClientOriginalExtension()), [...self::LOGO_TYPES, 'image/jpeg' => 'jpeg'], true) ?: 'image/png';
    }

    public function deleteLogo(): void
    {
        app(OrganizationSettings::class)->deleteLogo();
        Notification::make()->title('Logo gelöscht')->success()->send();
    }

    // ─── Dienste (Google Maps, OpenRouter) ─────────────────────────────────

    public function servicesForm(Schema $schema): Schema
    {
        $services = app(ServiceSettings::class);

        return $schema
            ->components([
                Section::make('Google Maps')
                    ->description('Für Karten und Adressfunktionen. Den Schlüssel legst du in der Google Cloud Console an (Geocoding API und Places API (New) aktivieren – die Places API liefert die Adressvorschläge im Einsatzbericht).')
                    ->schema([
                        Forms\Components\TextInput::make('google_maps_key')
                            ->label('API-Schlüssel')
                            ->password()
                            ->revealable()
                            ->autocomplete('off')
                            ->placeholder($services->googleMapsKey() ? '•••••••• gespeichert – leer lassen, um ihn zu behalten' : 'AIza…')
                            ->helperText($services->googleMapsKey() ? 'Ein Schlüssel ist gespeichert (verschlüsselt). Zum Ersetzen einen neuen eingeben.' : 'Noch kein Schlüssel gespeichert.'),
                        Forms\Components\Toggle::make('remove_google_maps_key')
                            ->label('Gespeicherten Schlüssel entfernen')
                            ->visible(fn () => (bool) $services->googleMapsKey()),
                    ])
                    ->columnSpanFull(),

                Section::make('KI über OpenRouter')
                    ->description('OpenRouter gibt Zugang zu vielen KI-Modellen mit einem Schlüssel. Konto und Schlüssel unter openrouter.ai.')
                    ->schema([
                        Forms\Components\TextInput::make('openrouter_key')
                            ->label('API-Schlüssel')
                            ->password()
                            ->revealable()
                            ->autocomplete('off')
                            ->placeholder($services->openRouterKey() ? '•••••••• gespeichert – leer lassen, um ihn zu behalten' : 'sk-or-…')
                            ->helperText($services->openRouterKey() ? 'Ein Schlüssel ist gespeichert (verschlüsselt). Zum Ersetzen einen neuen eingeben.' : 'Noch kein Schlüssel gespeichert.'),
                        Forms\Components\Toggle::make('remove_openrouter_key')
                            ->label('Gespeicherten Schlüssel entfernen')
                            ->visible(fn () => (bool) $services->openRouterKey()),
                        Forms\Components\Select::make('openrouter_model')
                            ->label('Modell')
                            ->options(fn () => $services->aiModels())
                            ->searchable()
                            ->placeholder('Modell wählen')
                            ->helperText('Die Liste kommt von OpenRouter und ist nach Namen sortiert; Preise stehen bei OpenRouter.'),
                    ])
                    ->columnSpanFull(),
            ])
            ->statePath('servicesData');
    }

    public function saveServices(): void
    {
        $data = $this->servicesForm->getState();
        $services = app(ServiceSettings::class);

        if (! empty($data['remove_google_maps_key'])) {
            $services->saveGoogleMapsKey(null);
        } elseif (filled($data['google_maps_key'] ?? null)) {
            $services->saveGoogleMapsKey($data['google_maps_key']);
        }

        if (! empty($data['remove_openrouter_key'])) {
            $services->saveOpenRouterKey(null);
        } elseif (filled($data['openrouter_key'] ?? null)) {
            $services->saveOpenRouterKey($data['openrouter_key']);
        }

        $services->saveAiModel($data['openrouter_model'] ?? null);

        $this->servicesForm->fill(['openrouter_model' => $services->aiModel()]);

        Notification::make()->title('Dienste gespeichert')->success()->send();
    }

    /** Tests the key typed in the form, otherwise the saved one */
    public function testGoogleMaps(): void
    {
        $key = $this->servicesData['google_maps_key'] ?? null ?: app(ServiceSettings::class)->googleMapsKey();

        $this->report($key, fn (string $key) => app(ServiceSettings::class)->testGoogleMaps($key));
    }

    public function testOpenRouter(): void
    {
        $key = $this->servicesData['openrouter_key'] ?? null ?: app(ServiceSettings::class)->openRouterKey();

        $this->report($key, fn (string $key) => app(ServiceSettings::class)->testOpenRouter($key));
    }

    private function report(?string $key, callable $test): void
    {
        if (blank($key)) {
            Notification::make()->title('Kein Schlüssel vorhanden')->warning()->send();

            return;
        }

        $result = $test($key);

        Notification::make()
            ->title($result['ok'] ? 'Verbindung erfolgreich' : 'Verbindung fehlgeschlagen')
            ->body($result['message'])
            ->{$result['ok'] ? 'success' : 'danger'}()
            ->send();
    }
}
