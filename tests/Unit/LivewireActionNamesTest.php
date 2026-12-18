<?php

use Livewire\Component;
use Symfony\Component\Finder\Finder;

/*
 * Livewire's browser side resolves wire:click="upload" and friends to its own
 * $wire helpers ($upload, $set, $dispatch …) before it calls the server, so a
 * component action with one of these names is never reached from a button.
 */
it('gives no Livewire action a name the browser side reserves', function () {
    $js = file_get_contents(base_path('vendor/livewire/livewire/dist/livewire.js'));
    preg_match('/var aliases = \{(.*?)\};/s', $js, $block);
    preg_match_all('/"(\w+)":\s*"\$/', $block[1] ?? '', $names);
    $reserved = array_flip($names[1]);
    expect($reserved)->toHaveKey('upload');

    $clashes = [];
    $finder = Finder::create()->files()->name('*.php')->in([app_path('Livewire'), base_path('modules')])->path('/Livewire/');
    foreach ($finder as $file) {
        $relative = str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
        $class = str_starts_with($file->getPath(), app_path()) ? 'App\\Livewire\\'.$relative : 'Modules\\'.$relative;
        if (! class_exists($class) || ! is_subclass_of($class, Component::class)) {
            continue;
        }
        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() === $class && isset($reserved[$method->getName()])) {
                $clashes[] = $class.'::'.$method->getName();
            }
        }
    }

    expect($clashes)->toBe([]);
});
