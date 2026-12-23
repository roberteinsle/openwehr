<?php

use App\Support\PhoneLink;

test('a phone number becomes a link that dials it, however it was typed', function (?string $number, ?string $url) {
    expect(PhoneLink::url($number))->toBe($url);
})->with([
    'national' => ['0170 1234567', 'tel:01701234567'],
    'slash and dash' => ['0170 / 123-4567', 'tel:01701234567'],
    'international' => ['+49 170 1234567', 'tel:+491701234567'],
    'plus with (0)' => ['+49 (0)170 1234567', 'tel:+491701234567'],
    'plus with ( 0 ) and leading space' => [' +49 ( 0 ) 170 1234567', 'tel:+491701234567'],
    '00 with (0)' => ['0049 (0)170 1234567', 'tel:00491701234567'],
    'national with (0) keeps the 0' => ['(0)170 1234567', 'tel:01701234567'],
    'area code in brackets' => ['(040) 55512', 'tel:04055512'],
    'zeros within the number stay' => ['+49 40 5000', 'tel:+49405000'],
    'no number' => ['–', null],
    'only a plus' => ['+', null],
    'empty' => ['', null],
    'null' => [null, null],
]);
