<?php

namespace App\Filament;

use App\Filament\Concerns\IsModuleArea;
use App\Support\Terms;
use BackedEnum;
use Filament\Pages\Dashboard;

// The start page of a module's area with widgets (/admin/<key>); its navigation group holds the
// module's resources and pages (see ModuleArea).
abstract class ModuleDashboard extends Dashboard implements ModuleArea
{
    use IsModuleArea;

    protected static ?string $navigationLabel = 'Übersicht';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?int $navigationSort = -10;

    /** The module's name as this Wehr calls it (Begriffe); the slug is the module key */
    public function getTitle(): string
    {
        return Terms::module((string) static::$slug, (string) parent::getTitle());
    }
}
