<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Str;

/**
 * Who helps with openwehr in this Wehr: printed for the parents on the back of the Zugangsblätter (App\Services\YouthAccess).
 * Entered by an admin on the page "Zugang Jugend"; every field is optional, without a way to get in touch the page is left out.
 */
final class SupportContact
{
    private const KEY = 'support_contact';

    public const FIELDS = ['name', 'email', 'email_2', 'phone', 'whatsapp', 'note'];

    /** The introduction as long as the Wehr has none of its own */
    public const DEFAULT_NOTE = 'openwehr ist für uns alle noch neu. Es kann sein, dass am Anfang nicht alles sofort klappt. Meldet euch dann bitte einfach, auch bei Kleinigkeiten. Wir kümmern uns schnell darum.';

    /** @return array{name: string, email: string, email_2: string, phone: string, whatsapp: string, note: string} */
    public static function get(): array
    {
        $stored = json_decode((string) Setting::get(self::KEY, ''), true);
        $stored = is_array($stored) ? $stored : [];
        $value = fn (string $field): string => is_string($stored[$field] ?? null) ? $stored[$field] : '';

        return ['name' => $value('name'), 'email' => $value('email'), 'email_2' => $value('email_2'), 'phone' => $value('phone'), 'whatsapp' => $value('whatsapp'), 'note' => $value('note')];
    }

    /** @param array<string, string> $contact */
    public static function isReachable(array $contact): bool
    {
        return array_filter([$contact['email'], $contact['email_2'], $contact['phone'], $contact['whatsapp']]) !== [];
    }

    /** @param array<string, mixed> $values */
    public static function save(array $values): void
    {
        $clean = [];
        foreach (self::FIELDS as $field) {
            // One line each, also the note: line breaks would push the page onto a third one
            $clean[$field] = Str::squish((string) ($values[$field] ?? ''));
        }
        array_filter($clean) === [] ? Setting::forget(self::KEY) : Setting::set(self::KEY, json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * The link that opens a WhatsApp chat with a number, or null if it is no phone number. WhatsApp wants it
     * international and digits only; a number without country code ("0171 …") is taken as a German one.
     */
    public static function whatsappUrl(string $number): ?string
    {
        if (! preg_match('#^[\d\s()+/.-]+$#', $number)) {
            return null;
        }
        $international = preg_match('/^\s*(\+|00)/', $number) === 1;
        $digits = (string) preg_replace('/\D/', '', str_replace('(0)', '', $number));
        $digits = $international ? ltrim($digits, '0') : (str_starts_with($digits, '0') ? '49'.ltrim($digits, '0') : '');

        return preg_match('/^[1-9]\d{8,14}$/', $digits) ? 'https://wa.me/'.$digits : null;
    }
}
