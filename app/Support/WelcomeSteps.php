<?php

namespace App\Support;

use App\Models\Contact;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\ModuleRegistry;
use Modules\Fuehrerscheine\src\Models\License;
use Modules\Personalverwaltung\src\Services\PersonnelService;

/**
 * The first steps on /willkommen, each ticked from existing data; nothing is stored. The page, the hint on
 * the Profil and (after a visit to /willkommen, for that session) the card on the start page read them here.
 */
class WelcomeSteps
{
    /** Session flag set by /willkommen: the start page then offers the way back while steps are open */
    public const SESSION_KEY = 'welcome_started';

    /** @param list<array{title: string, text: string, url: string, done: bool}> $steps */
    private function __construct(public readonly array $steps) {}

    public static function for(User $user): self
    {
        $modules = app(ModuleRegistry::class);
        $uses = fn (string $key) => $modules->isActive($key) && $user->canUseModule($key);

        return new self(array_values(array_filter([
            self::step('Profilfoto hochladen', 'Damit dich alle erkennen – es steht auch auf dem digitalen Dienstausweis.', route('profile'), $user->avatar_updated_at !== null),
            self::step('Als App auf den Startbildschirm', 'Die Startseite zeigt dir, wie es auf deinem Handy geht – auf Android mit einem Knopf, auf dem iPhone Schritt für Schritt.', route('home'), $user->app_installed_at !== null),
            Demo::enabled() ? null : self::step('Passkey einrichten', 'Danach meldest du dich per Fingerabdruck oder Gesicht an – ohne Login-Link aus dem Postfach.', route('profile').'#passkeys', $user->passkeys()->exists()),
            self::step('Push-Benachrichtigungen einschalten', 'Neue Termine, Mitteilungen und Antworten kommen dann aufs Handy.', route('profile').'#push', PushSubscription::where('user_id', $user->id)->exists()),
            $uses('personalverwaltung') && PersonnelService::selfService()
                ? self::step('Persönliche Daten eintragen', 'Anschrift, Geburtsdatum, Mobilnummer – nur die Personalverwaltung sieht sie.', route('personalverwaltung.own-data'), filled($user->street) || filled($user->phone) || filled($user->birth_date)) : null,
            $uses('fuehrerscheine')
                ? self::step('Führerschein hinterlegen', 'Einmal fotografieren statt zur Kontrolle in die Wache kommen.', route('fuehrerscheine.index'), License::where('user_id', $user->id)->exists()) : null,
        ])));
    }

    /** Looking at the Ansprechpartner can't be ticked off, so it is an offer below the steps */
    public static function hasContacts(User $user): bool
    {
        return Contact::anyFor($user);
    }

    public function total(): int
    {
        return count($this->steps);
    }

    public function done(): int
    {
        return count(array_filter($this->steps, fn (array $step) => $step['done']));
    }

    public function complete(): bool
    {
        return $this->done() === $this->total();
    }

    public function label(): string
    {
        return $this->done().' von '.$this->total().' erledigt';
    }

    /** Position of the first open step, null when all are done */
    public function next(): ?int
    {
        foreach ($this->steps as $index => $step) {
            if (! $step['done']) {
                return $index;
            }
        }

        return null;
    }

    /** @return array{title: string, text: string, url: string, done: bool} */
    private static function step(string $title, string $text, string $url, bool $done): array
    {
        return compact('title', 'text', 'url', 'done');
    }
}
