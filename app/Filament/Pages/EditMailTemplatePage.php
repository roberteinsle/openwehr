<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AdminOnly;
use App\Models\MailTemplate;
use App\Services\MailTemplateRegistry;
use App\Support\MailText;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;

/** One E-Mail-Text: the fields next to a preview with sample data, which follows the typing before anything is saved */
class EditMailTemplatePage extends Page implements HasForms
{
    use AdminOnly, InteractsWithForms;

    protected static ?string $slug = 'e-mail-texte/{key}';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.edit-mail-template';

    #[Locked]
    public string $key = '';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function getRelativeRouteName(Panel $panel): string
    {
        return 'e-mail-text';
    }

    public function mount(string $key): void
    {
        abort_unless(isset(app(MailTemplateRegistry::class)->available()[$key]), 404);

        $this->key = $key;
        $this->fillTexts();
    }

    public function getTitle(): string
    {
        return app(MailTemplateRegistry::class)->get($this->key)['name'];
    }

    public function getSubheading(): string
    {
        return app(MailTemplateRegistry::class)->get($this->key)['description'];
    }

    public function getBreadcrumbs(): array
    {
        return [MailTemplatesPage::getUrl() => 'E-Mail-Texte', $this->getTitle()];
    }

    public function form(Schema $schema): Schema
    {
        $definition = app(MailTemplateRegistry::class)->get($this->key);
        $known = fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($definition) {
            if ($unknown = MailTemplate::unknownPlaceholders($this->key, (string) $value)) {
                $fail('Diesen Platzhalter gibt es hier nicht: {'.implode('}, {', $unknown).'}. Möglich sind {'.implode('}, {', array_keys($definition['placeholders'])).'}.');
            }
        };

        return $schema
            ->schema([
                Section::make('Text')
                    ->schema([
                        TextInput::make('subject')->label('Betreff')->required()->maxLength(255)->rule($known)->live(debounce: 500),
                        TextInput::make('greeting')->label('Anrede')->maxLength(255)->rule($known)->live(debounce: 500),
                        Textarea::make('body')->label('Text')->required()->maxLength(5000)->rows(9)->rule($known)->live(debounce: 500)
                            ->helperText('Absätze durch eine Leerzeile trennen. **Text** wird fett dargestellt.'),
                        TextInput::make('action_label')->label('Button-Beschriftung')->required(! $definition['action_optional'])->maxLength(255)->rule($known)->live(debounce: 500)
                            ->helperText($definition['action_optional'] ? 'Leer lassen, um keinen Button anzuzeigen.' : null),
                        TextInput::make('salutation')->label('Grußformel')->maxLength(255)->rule($known)->live(debounce: 500)
                            ->helperText('Leer lassen für die Mail-Signatur aus den Einstellungen.'),
                    ]),
                Section::make('Platzhalter')
                    ->description('Sie werden beim Versand ersetzt.')
                    ->schema([
                        Placeholder::make('placeholders')->hiddenLabel()->content(new HtmlString(
                            collect($definition['placeholders'])->map(fn (string $description, string $name) => '<code>{'.e($name).'}</code> – '.e($description))->implode('<br>')
                        )),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        MailTemplate::store($this->key, $this->getSchema('form')->getState());
        $this->fillTexts();

        Notification::make()->title('E-Mail-Text gespeichert')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reset')
                ->label('Standard wiederherstellen')
                ->color('gray')
                ->visible(fn () => MailTemplate::for($this->key)->exists)
                ->requiresConfirmation()
                ->modalHeading('Standard wiederherstellen?')
                ->modalDescription('Euer eigener Text geht verloren. Die E-Mail folgt danach wieder dem Text von openwehr, auch nach Updates.')
                ->action(function () {
                    MailTemplate::reset($this->key);
                    $this->fillTexts();
                    $this->resetValidation();
                    Notification::make()->title('Standardtext wiederhergestellt')->success()->send();
                }),
        ];
    }

    /** @return array{subject: string, html: string, bell: ?string, fixed: bool} */
    protected function getViewData(): array
    {
        $definition = app(MailTemplateRegistry::class)->get($this->key);
        $texts = array_map(fn ($text) => is_string($text) ? $text : null, array_intersect_key($this->data ?? [], array_flip(MailTemplate::TEXTS)));
        $mail = (new MailTemplate(['key' => $this->key, ...$texts]))->toMailMessage($definition['sample'], url('/'));

        return [
            'subject' => (string) $mail->subject,
            // Shown in a sandboxed frame without scripts; the links in it do nothing
            'html' => str_replace('</head>', '<style>a { pointer-events: none; }</style></head>', (string) $mail->render()),
            'bell' => $definition['in_app'] ? MailText::firstLine($mail) : null,
            'fixed' => $definition['fixed'] !== [],
        ];
    }

    private function fillTexts(): void
    {
        $this->getSchema('form')->fill(MailTemplate::for($this->key)->only(MailTemplate::TEXTS));
    }
}
