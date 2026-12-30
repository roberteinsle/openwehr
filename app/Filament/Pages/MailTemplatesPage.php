<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AdminOnly;
use App\Models\MailTemplate;
use App\Services\MailTemplateRegistry;
use App\Services\ModuleRegistry;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

/** E-Mail-Texte: every mail an admin may reword (MailTemplateRegistry), and which ones this Wehr has changed */
class MailTemplatesPage extends Page implements HasTable
{
    use AdminOnly, InteractsWithTable;

    protected static ?string $slug = 'e-mail-texte';

    protected static ?string $navigationLabel = 'E-Mail-Texte';

    protected static ?string $title = 'E-Mail-Texte';

    protected ?string $subheading = 'Diese E-Mails kannst du in euren Worten schreiben. Alle anderen Texte sind fest.';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    // Sub-menu of Einstellungen
    protected static ?string $navigationParentItem = 'Einstellungen';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.mail-templates';

    public function table(Table $table): Table
    {
        return $table
            ->records(function (): array {
                $changed = MailTemplate::all()->keyBy('key');
                $modules = app(ModuleRegistry::class);

                return array_map(fn (array $t) => [
                    'key' => $t['key'],
                    'name' => $t['name'],
                    'area' => $t['module'] ? $modules->get($t['module'])['name'] ?? $t['module'] : 'Allgemein',
                    'subject' => $changed->get($t['key'])->subject ?? $t['defaults']['subject'],
                    'state' => $changed->has($t['key']) ? 'Angepasst' : 'Standard',
                ], app(MailTemplateRegistry::class)->available());
            })
            ->columns([
                TextColumn::make('name')->label('E-Mail')->description(fn (array $record) => $record['area'])->weight('medium')->wrap(),
                TextColumn::make('subject')->label('Betreff')->limit(70)->visibleFrom('md'),
                TextColumn::make('state')->label('Text')->badge()->color(fn (string $state) => $state === 'Angepasst' ? 'info' : 'gray'),
            ])
            ->recordUrl(fn (array $record) => EditMailTemplatePage::getUrl(['key' => $record['key']]))
            ->actions([
                Action::make('edit')->label('Bearbeiten')->icon('heroicon-o-pencil-square')
                    ->url(fn (array $record) => EditMailTemplatePage::getUrl(['key' => $record['key']])),
            ])
            ->paginated(false);
    }
}
