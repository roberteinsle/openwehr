<?php

namespace App\Support;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\EncodedHtmlString;
use Stringable;

/**
 * A text somebody typed (feedback, a note, a description) as a line of a mail: MailMessage::line() joins
 * the lines of a plain string, this keeps them. Escaped like every other line, at the time of rendering.
 * As a string (bell entry, push) it stays on one line, as before.
 */
final class MailText implements Htmlable, Stringable
{
    /** @var list<string> */
    private readonly array $lines;

    public function __construct(?string $text)
    {
        $this->lines = array_map(trim(...), preg_split('/\r\n|\r|\n/', trim((string) $text)) ?: []);
    }

    public static function of(?string $text): self
    {
        return new self($text);
    }

    /**
     * The line break is a <br> plus an encoded one: Markdown never sees a new line (a typed "---" stays text),
     * and the plain-text part, where tags are stripped and entities decoded, breaks at the same place.
     */
    public function toHtml(): string
    {
        return implode('<br>&#10;', array_map(fn (string $line) => EncodedHtmlString::encode($line), $this->lines));
    }

    public function __toString(): string
    {
        return implode(' ', array_filter($this->lines, fn (string $line) => $line !== ''));
    }
}
