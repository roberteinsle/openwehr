<?php

namespace App\Models;

use App\Services\MailTemplateRegistry;
use App\Services\OrganizationSettings;
use App\Support\MailText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * A mail text an admin has changed. Without a row the mail uses the default text from MailTemplateRegistry.
 * Placeholders like {name} are replaced when the mail is built.
 *
 * @property string $key
 * @property string $name
 * @property string $subject
 * @property ?string $greeting
 * @property string $body
 * @property ?string $action_label
 * @property ?string $salutation empty = the Mail-Signatur of the settings
 */
class MailTemplate extends Model
{
    public const TEXTS = ['subject', 'greeting', 'body', 'action_label', 'salutation'];

    protected $fillable = ['key', ...self::TEXTS];

    protected static function booted(): void
    {
        static::saving(fn (self $template) => $template->name = app(MailTemplateRegistry::class)->get($template->key)['name']);
    }

    /** The changed text, or an unsaved one with the default text */
    public static function for(string $key): self
    {
        return static::where('key', $key)->first() ?? new self(['key' => $key, ...app(MailTemplateRegistry::class)->get($key)['defaults']]);
    }

    /**
     * Stores what differs from the default; a text equal to the default is no change, so its row goes.
     *
     * @param  array<string, ?string>  $texts
     */
    public static function store(string $key, array $texts): self
    {
        $defaults = app(MailTemplateRegistry::class)->get($key)['defaults'];
        $texts = array_map(self::clean(...), [...$defaults, ...array_intersect_key($texts, $defaults)]);
        $template = static::where('key', $key)->first() ?? new self(['key' => $key]);

        if ($texts === array_map(self::clean(...), $defaults)) {
            $template->exists && $template->delete();

            return static::for($key);
        }

        $template->fill($texts)->save();

        return $template;
    }

    public static function reset(string $key): void
    {
        static::where('key', $key)->first()?->delete();
    }

    /**
     * Placeholders in the text that this mail does not know, e.g. a mistyped "{nahme}"
     *
     * @return list<string>
     */
    public static function unknownPlaceholders(string $key, ?string $text): array
    {
        preg_match_all('/\{([^{}\r\n]*)\}/', (string) $text, $m);

        return array_values(array_unique(array_diff($m[1], array_keys(app(MailTemplateRegistry::class)->get($key)['placeholders']))));
    }

    /**
     * Builds the mail; paragraphs in the body are separated by blank lines.
     *
     * @param  array<string, ?string>  $values  placeholder => value
     */
    public function toMailMessage(array $values, ?string $actionUrl = null): MailMessage
    {
        $mail = (new MailMessage)->subject(self::replace($this->subject, $values));

        if (filled($this->greeting)) {
            $mail->greeting(self::replace($this->greeting, $values));
        }

        $this->lines($mail, preg_split('/\R\s*\R/', trim($this->body)) ?: [], $values);

        if ($actionUrl && filled($this->action_label)) {
            $mail->action(self::replace($this->action_label, $values), $actionUrl);
        }

        $this->lines($mail, app(MailTemplateRegistry::class)->get($this->key)['fixed'], $values);

        return $mail->salutation(filled($this->salutation) ? self::replace($this->salutation, $values) : app(OrganizationSettings::class)->salutation());
    }

    /**
     * @param  array<string>  $paragraphs
     * @param  array<string, ?string>  $values
     */
    private function lines(MailMessage $mail, array $paragraphs, array $values): void
    {
        foreach ($paragraphs as $paragraph) {
            if (($line = trim(self::replace($paragraph, $values))) !== '') {
                // MailMessage::line() would join the lines of a typed paragraph
                $mail->line(str_contains($line, "\n") ? MailText::of($line) : $line);
            }
        }
    }

    private static function clean(?string $text): ?string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", (string) $text));

        return $text === '' ? null : $text;
    }

    /**
     * In one pass, so a value that looks like a placeholder stays as it is. An empty value takes the space before
     * it along ("zu {titel} {datum} ist" without a date); an unknown placeholder stays visible.
     *
     * @param  array<string, ?string>  $values
     */
    private static function replace(?string $text, array $values): string
    {
        return (string) preg_replace_callback('/([ \t]*)\{([^{}\r\n]*)\}/', function (array $m) use ($values) {
            if (! array_key_exists($m[2], $values)) {
                return $m[0];
            }

            return blank($values[$m[2]]) ? '' : $m[1].$values[$m[2]];
        }, (string) $text);
    }
}
