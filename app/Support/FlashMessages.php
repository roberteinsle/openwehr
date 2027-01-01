<?php

namespace App\Support;

use Closure;
use Livewire\Component;

use function Livewire\on;

/**
 * Messages of an action (`public ?string $flash`, shown with <x-flash>): every action starts without the message
 * of the one before, and a new message is announced to the browser, which shows it at the bottom of the screen
 * when its place on the page is out of sight (resources/js/flash.js).
 * A failure sets `public bool $flashFailed`, so it is shown in red.
 */
class FlashMessages
{
    public const EVENT = 'flash-set';

    public static function register(): void
    {
        on('call', fn ($component, $method, $params, $context, $returnEarly, $metadata = []) => self::watch($component, (string) $method, (array) $metadata));
    }

    private static function watch(mixed $component, string $method, array $metadata): ?Closure
    {
        // $refresh, uploads (_startUpload …) and polls are no action of the Kamerad
        if (! $component instanceof Component || ! property_exists($component, 'flash')
            || str_starts_with($method, '$') || str_starts_with($method, '_') || ($metadata['type'] ?? null) === 'poll') {
            return null;
        }

        $component->flash = null;
        if (property_exists($component, 'flashFailed')) {
            $component->flashFailed = false;
        }

        return function () use ($component): void {
            if (filled($component->flash)) {
                $component->dispatch(self::EVENT, text: $component->flash, failed: (bool) ($component->flashFailed ?? false));
            }
        };
    }
}
