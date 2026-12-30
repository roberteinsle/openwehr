<?php

use App\Models\FeedbackThread;
use App\Models\MailTemplate;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\FeedbackAnsweredNotification;
use App\Notifications\MagicLinkNotification;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Modules\Fahrzeugbuchung\src\Notifications\BookingEndReminderNotification;
use Symfony\Component\Mime\Email;

/** The last mail as it left the app */
function lastMail(): Email
{
    return Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
}

test('mails wear the colours of the app and carry no images', function () {
    $user = User::factory()->create();
    $user->notify(new MagicLinkNotification(str_repeat('a', 64), '123456'));

    expect((string) lastMail()->getHtmlBody())
        ->toContain('background-color: #ED2F12', 'background-color: #1B2645')
        ->not->toContain('#18181b')
        ->not->toContain('<img');
});

test('header, footer and sender name the Wehr from the settings', function () {
    config(['app.name' => 'Technischer Name']);
    Setting::set('org_name', 'Freiwillige Feuerwehr Musterstadt');
    Setting::set('org_short_name', 'FF Musterstadt');
    User::factory()->create()->notify(new MagicLinkNotification(str_repeat('a', 64), '123456'));

    $mail = lastMail();
    expect($mail->getFrom()[0]->getName())->toBe('FF Musterstadt')
        ->and($mail->getFrom()[0]->getAddress())->toBe(config('mail.from.address'));
    $body = preg_replace('~<head>.*?</head>~s', '', (string) $mail->getHtmlBody());
    expect($body)->toContain('FF Musterstadt', '© '.date('Y').' Freiwillige Feuerwehr Musterstadt')->not->toContain('Technischer Name')
        ->and((string) $mail->getTextBody())->toContain('© '.date('Y').' Freiwillige Feuerwehr Musterstadt')->not->toContain('Technischer Name');
});

test('without a name in the settings the sender of the environment stays', function () {
    User::factory()->create()->notify(new MagicLinkNotification(str_repeat('a', 64), '123456'));

    expect(lastMail()->getFrom()[0]->getName())->toBe(config('mail.from.name'));
});

test('typed text keeps its line breaks, in the html and the text part, and stays escaped', function () {
    $user = User::factory()->create();
    $thread = FeedbackThread::create(['user_id' => $user->id, 'subject' => 'Frage']);
    $body = "Erste & Zeile\n---\nZweite [Zeile]\r\n\r\n<script>alert(1)</script>";
    $notification = new FeedbackAnsweredNotification($thread, User::factory()->admin()->create(), $body);
    $user->notify($notification);

    $html = (string) lastMail()->getHtmlBody();
    expect(preg_replace('~\s*<br\s*/?>\s*(&#10;)?\s*~', '|', $html))->toContain('Erste &amp; Zeile|---|Zweite [Zeile]||&lt;script&gt;')
        ->and($html)->not->toContain('<script>', '<h2');
    expect((string) lastMail()->getTextBody())->toContain("Erste & Zeile\n---\nZweite [Zeile]\n\n<script>");
});

test('as a string a typed text is one line, for the bell', function () {
    expect((string) MailText::of(" Eins\n\nZwei "))->toBe('Eins Zwei')
        ->and((new MailMessage)->line(MailText::of(null))->introLines[0]->toHtml())->toBe('');
});

test('the reminder mail follows the Mail-Signatur of the settings unless an admin wrote an own one', function () {
    $template = MailTemplate::for(BookingEndReminderNotification::TEMPLATE);
    Setting::set('org_name', 'Freiwillige Feuerwehr Neustadt');
    expect($template->toMailMessage([])->salutation)->toBe('Deine Freiwillige Feuerwehr Neustadt');

    $template = MailTemplate::store(BookingEndReminderNotification::TEMPLATE, ['salutation' => 'Euer Gerätewart']);
    expect($template->toMailMessage([])->salutation)->toBe('Euer Gerätewart');
});

test('the migration empties only a stored default Grußformel', function (string $salutation, bool $edited, ?string $expected) {
    $template = MailTemplate::store(BookingEndReminderNotification::TEMPLATE, ['subject' => 'Betreff']);
    DB::table('mail_templates')->where('id', $template->id)->update(['salutation' => $salutation, 'updated_at' => $template->created_at->copy()->addMinutes($edited ? 5 : 0)]);

    (require base_path('modules/Fahrzeugbuchung/database/migrations/2027_02_03_000000_clear_stored_default_mail_salutation.php'))->up();

    expect($template->refresh()->salutation)->toBe($expected);
})->with([
    'never edited, old name' => ['Deine Feuerwehr Altstadt', false, null],
    'edited by an admin' => ['Euer Gerätewart', true, 'Euer Gerätewart'],
]);
