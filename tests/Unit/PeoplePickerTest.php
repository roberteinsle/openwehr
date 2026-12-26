<?php

/*
 * Picking several entries: never <select multiple>. On a PC a plain click there drops everything picked
 * before, and it can't be searched. Use partials.people-picker (Kameraden) or partials.function-picker.
 */
test('no view uses a multiple select', function () {
    $root = dirname(__DIR__, 2);
    $found = [];

    foreach ([$root.'/resources/views', ...glob($root.'/modules/*/resources/views')] as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (preg_match('/<select\b[^>]*\smultiple\b/', file_get_contents($file->getPathname()))) {
                $found[] = str_replace($root.'/', '', $file->getPathname());
            }
        }
    }

    expect($found)->toBe([]);
});
