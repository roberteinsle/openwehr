<?php

namespace App\Listeners;

use App\Services\OrganizationSettings;
use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Address;
use Throwable;

/** Mails come from the Wehr as named in the settings; without a name there, MAIL_FROM_NAME stays */
class SetMailSenderName
{
    public function handle(MessageSending $event): void
    {
        try {
            $name = app(OrganizationSettings::class)->storedShortName();
            $from = $event->message->getFrom();
            if ($name !== null && count($from) === 1 && $from[0]->getAddress() === config('mail.from.address')) {
                $event->message->from(new Address($from[0]->getAddress(), $name));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
