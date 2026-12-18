<?php

namespace Modules\Warnungen\src\Sources;

/** What the sources share: the user agent and plain text out of their (sometimes HTML) fields */
final class Client
{
    public const USER_AGENT = 'openwehr (self-hosted fire brigade app)';

    public static function text(mixed $value, int $max): string
    {
        $text = is_string($value) ? $value : '';
        $text = (string) preg_replace('/<br\s*\/?>/i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace("/[ \t]+/", ' ', (string) preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $text))));

        return mb_substr($text, 0, $max);
    }
}
