<?php

namespace Modules\Kleiderkammer\src\Filament\Resources\MemberResource\Pages;

use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Modules\Kleiderkammer\src\Filament\Pages\StorePage;
use Modules\Kleiderkammer\src\Filament\Resources\MemberResource;

/** @method User getRecord() */
class EditMember extends EditRecord
{
    protected static string $resource = MemberResource::class;

    public function getTitle(): string
    {
        return 'Kleiderkammerprofil: '.$this->getRecord()->name;
    }

    /** On a phone the Ausrüstung comes first, what the Kleiderwart is here for; the Kamerad's data follows below */
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getFormContentComponent()->columnOrder(['default' => 2, 'md' => 1]),
            $this->getRelationManagersContentComponent()->columnOrder(['default' => 1, 'md' => 2]),
        ]);
    }

    // Only the notes are editable here; never let anything else through to the user record.
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return ['notes' => $data['notes'] ?? null];
    }

    /** The same Zugang and Abgang as in the Lager; a Zugang can go to this Kamerad straight away */
    protected function getHeaderActions(): array
    {
        $member = $this->getRecord();

        return [
            StorePage::receiveAction(for: $member->is_active ? $member : null),
            StorePage::disposeAction(),
        ];
    }
}
