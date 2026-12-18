<?php

namespace Modules\Warnungen;

use Filament\Contracts\Plugin;
use Filament\Panel;

class WarnungenPlugin implements Plugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'warnungen';
    }

    public function register(Panel $panel): void
    {
        $panel->discoverPages(in: __DIR__.'/src/Filament/Pages', for: 'Modules\\Warnungen\\src\\Filament\\Pages');
    }

    public function boot(Panel $panel): void
    {
        //
    }
}
