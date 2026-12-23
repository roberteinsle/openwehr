<?php

/*
 * Rückfragen follow one pattern (resources/js/confirm.js): the title names the action as a question, the
 * text after "\n" says what happens or gets lost, and the button repeats the action instead of "OK".
 */

/** @return list<array{string, string}> file and opening tag of every element with wire:confirm */
function confirmTags(): array
{
    $root = dirname(__DIR__, 2);
    $tags = [];
    foreach ([$root.'/resources/views', $root.'/modules'] as $dir) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            preg_match_all('/<[a-z]+\s(?:[^>"]|"[^"]*")*wire:confirm(?:[^>"]|"[^"]*")*>/', (string) file_get_contents($file->getPathname()), $found);
            foreach ($found[0] as $tag) {
                $tags[] = [substr($file->getPathname(), strlen($root) + 1), $tag];
            }
        }
    }

    return $tags;
}

test('every confirmation names its action on the button and says what happens', function () {
    $tags = confirmTags();
    expect(count($tags))->toBeGreaterThan(100);

    $wrong = [];
    foreach ($tags as [$file, $tag]) {
        preg_match('/wire:confirm="([^"]*)"/', $tag, $text);
        preg_match('/data-confirm-button="([^"]*)"/', $tag, $button);
        $ok = str_contains($text[1] ?? '', '?\n')
            && ! preg_match('/wirklich|sicher\?/i', $text[1])
            && filled($button[1] ?? null)
            && ! in_array(mb_strtolower($button[1]), ['ok', 'ja', 'nein', 'bestätigen'], true);
        if (! $ok) {
            $wrong[] = $file.': '.($text[1] ?? $tag);
        }
    }

    expect($wrong)->toBe([]);
});

test('a confirmation sits where Livewire looks for it: next to the action', function () {
    $wrong = array_filter(confirmTags(), fn (array $t) => ! preg_match('/wire:(click|submit)/', $t[1]));

    expect(array_values($wrong))->toBe([]);
});
