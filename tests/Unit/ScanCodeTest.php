<?php

use App\Support\ScanCode;

test('the code of a label is taken out of the address', function (string $text, string $code) {
    expect(ScanCode::fromLabel($text))->toBe($code);
})->with([
    'plain code' => [' WEHREJA0001 ', 'WEHREJA0001'],
    'address' => ['https://ff-musterstadt.example.com/i/PA-01?x=1', 'PA-01'],
    'encoded' => ['https://example.com/i/Tor%202', 'Tor 2'],
    'foreign address' => ['https://example.com/start', 'https://example.com/start'],
    'broken bytes' => ['https://example.com/i/A%FF', 'A?'],
    'far too long' => [str_repeat('A', 500), str_repeat('A', 200)],
]);
