<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * The mails an admin may reword under Admin → Einstellungen → E-Mail-Texte: the core and the modules register
 * them here with default text, placeholders and sample values for the preview. The text itself is built by
 * App\Models\MailTemplate; only changed texts are stored, so everything else follows the default in the code.
 *
 * @phpstan-type Texts array{subject: string, greeting: ?string, body: string, action_label: ?string, salutation: ?string}
 * @phpstan-type Definition array{key: string, module: ?string, name: string, description: string, defaults: Texts, placeholders: array<string, string>, sample: array<string, string>, fixed: list<string>, action_optional: bool, in_app: bool}
 */
class MailTemplateRegistry
{
    /** @var array<string, Definition> */
    private array $templates = [];

    /**
     * $placeholders: name => [description, sample value]. $fixed: lines after the button that no admin can take
     * out (expiry, how to sign in); they are filled with the same values. $actionOptional: an empty button label
     * leaves the button out. $inApp: subject and first paragraph also reach the bell and push.
     *
     * @param  array{subject: string, greeting?: ?string, body: string, action_label?: ?string, salutation?: ?string}  $defaults
     * @param  array<string, array{0: string, 1: string}>  $placeholders
     * @param  list<string>  $fixed
     */
    public function register(string $key, ?string $module, string $name, string $description, array $defaults, array $placeholders, array $fixed = [], bool $actionOptional = false, bool $inApp = false): void
    {
        $this->templates[$key] = [
            'key' => $key,
            'module' => $module,
            'name' => $name,
            'description' => $description,
            'defaults' => [
                'subject' => $defaults['subject'],
                'greeting' => $defaults['greeting'] ?? null,
                'body' => $defaults['body'],
                'action_label' => $defaults['action_label'] ?? null,
                'salutation' => $defaults['salutation'] ?? null,
            ],
            'placeholders' => array_map(fn (array $p) => $p[0], $placeholders),
            'sample' => array_map(fn (array $p) => $p[1], $placeholders),
            'fixed' => $fixed,
            'action_optional' => $actionOptional,
            'in_app' => $inApp,
        ];
    }

    /** @return Definition */
    public function get(string $key): array
    {
        return $this->templates[$key] ?? throw new InvalidArgumentException("Unknown mail template [{$key}].");
    }

    /**
     * What the admin sees: mails of the core and of the active modules, in the order of registration
     *
     * @return array<string, Definition>
     */
    public function available(): array
    {
        $modules = app(ModuleRegistry::class);

        return array_filter($this->templates, fn (array $t) => $t['module'] === null || $modules->isActive($t['module']));
    }
}
