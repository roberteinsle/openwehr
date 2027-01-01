<?php

/*
 * Forms of the app pages: a file on its way locks the button that sends the form and says so, and every
 * field has a visible label (a placeholder disappears with the first letter). The panel has Filament's own.
 */

/** @return array<string, string> content of every app view by path, without Blade comments */
function appViews(): array
{
    $root = dirname(__DIR__, 2);
    $views = [];
    foreach ([$root.'/resources/views', ...glob($root.'/modules/*/resources/views')] as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace($root.'/', '', $file->getPathname());
            if (str_ends_with($path, '.blade.php') && ! preg_match('#/(filament|vendor|pdf)/#', $path)) {
                $views[$path] = preg_replace('/\{\{--.*?--\}\}/s', '', (string) file_get_contents($file->getPathname()));
            }
        }
    }

    return $views;
}

const FIELD_TAG = '(?:"[^"]*"|\'[^\']*\'|->|[^>"\'])*>';

test('a file on its way is announced, and the form waits for it', function () {
    $wrong = [];
    $uploads = 0;
    foreach (appViews() as $path => $html) {
        preg_match_all('/<input\b(?=[^>]*type="file")'.FIELD_TAG.'/', $html, $inputs, PREG_OFFSET_CAPTURE);
        foreach ($inputs[0] as [$tag, $position]) {
            if (! preg_match('/wire:model="(\w+)"/', $tag, $model)) {
                continue;
            }
            $uploads++;
            if (! preg_match('/<(?:span|div) wire:loading wire:target="(?:\w+,)*'.$model[1].'(?:,\w+)*"/', $html)) {
                $wrong[] = $path.': no hint while '.$model[1].' uploads';
            }
            $form = strrpos(substr($html, 0, $position), '<form');
            $end = strpos($html, '</form>', $position);
            if ($form === false || $end === false || str_contains(substr($html, $form, $position - $form), '</form>')) {
                continue;
            }
            preg_match_all('/<button\b'.FIELD_TAG.'/', substr($html, $position, $end - $position), $buttons);
            foreach (array_filter($buttons[0], fn (string $button) => str_contains($button, 'type="submit"')) as $button) {
                $target = preg_match('/wire:target="([^"]*)"/', $button, $found) ? explode(',', $found[1]) : null;
                if (! str_contains($button, 'wire:loading.attr="disabled"') || ($target && ! in_array($model[1], $target, true))) {
                    $wrong[] = $path.': the form can be sent while '.$model[1].' uploads';
                }
            }
        }
    }

    expect($uploads)->toBeGreaterThan(20)->and($wrong)->toBe([]);
});

test('a placeholder never stands in for the label', function () {
    // Chats, scan fields and the pressure on the Atemschutz board: the heading or the name beside them says what goes in
    $chats = ['situation-log', 'external-report', 'booking-comments', 'stocktake-form', 'Atemschutz.*\/board'];

    $wrong = [];
    foreach (appViews() as $path => $html) {
        preg_match_all('/<label[^>]*\bfor="([^"]+)"/', $html, $named);
        preg_match_all('/<(?:input|textarea|label)\b'.FIELD_TAG.'|<\/label>/', $html, $tags);
        $inside = false;
        foreach ($tags[0] as $tag) {
            if (str_starts_with($tag, '<label') || $tag === '</label>') {
                $inside = $tag !== '</label>';

                continue;
            }
            $id = preg_match('/\bid="([^"]+)"/', $tag, $found) ? $found[1] : null;
            $search = preg_match('/such|type="search"|x-model|wire:model(\.\w+)*="(search|filter|q|term|year)/i', $tag);
            if (! $inside && str_contains($tag, 'placeholder=') && ! in_array($id, $named[1], true) && ! $search
                && ! preg_match('/'.implode('|', $chats).'/', $path)) {
                $wrong[] = $path.': '.(preg_match('/placeholder="([^"]*)/', $tag, $found) ? $found[1] : $tag);
            }
        }
    }

    expect($wrong)->toBe([]);
});
