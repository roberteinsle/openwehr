<?php

namespace App\Support;

/** The link that dials a phone number, from whatever way it was typed. Use it for every "tel:" link. */
final class PhoneLink
{
    /** "0170 / 123-45" → "tel:017012345"; null when there is nothing to dial */
    public static function url(?string $number): ?string
    {
        $number = trim((string) $number);
        if (preg_match('/^(\+|00)/', $number) === 1) {
            // "+49 (0)171 …": the 0 is only for calls within the country, dialled after +49 it reaches a wrong number
            $number = (string) preg_replace('/\(\s*0\s*\)/', '', $number);
        }
        $digits = (string) preg_replace('/[^0-9+]/', '', $number);

        return preg_match('/\d/', $digits) === 1 ? 'tel:'.$digits : null;
    }
}
