<?php

namespace App\Filament;

use App\Filament\Pages\AgeTransitionsPage;
use App\Filament\Resources\GuardianResource;
use App\Models\Group;
use Filament\Navigation\NavigationItem;

/**
 * Admin menu "Jugend", right below "Kameraden": everything only the Jugendfeuerwehr needs (Eltern, Altersübergänge,
 * Zugang Jugend). What concerns the whole Wehr stays under "Kameraden". Without a Jugendabteilung there is no such
 * entry, and Eltern (the only page that is useful without one) stands under "Kameraden".
 */
final class YouthNavigation
{
    public const LABEL = 'Jugend';

    public static function isShown(): bool
    {
        return (bool) auth()->user()?->is_admin && Group::where('is_youth', true)->exists();
    }

    /** The parent entry; it opens its first page, like every entry with a sub-menu */
    public static function item(): NavigationItem
    {
        return NavigationItem::make(self::LABEL)
            ->icon('heroicon-o-user-group')
            ->url(fn () => GuardianResource::getUrl())
            // The open Altersübergänge, visible while the sub-menu is closed too
            ->badge(fn () => AgeTransitionsPage::getNavigationBadge())
            // Between Kameraden (3) and Einstellungen (5)
            ->sort(4)
            ->visible(fn () => self::isShown());
    }
}
