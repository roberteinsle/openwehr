<?php

namespace App\Http\Controllers;

use App\Models\AccessCode;
use App\Models\Guardian;
use App\Services\YouthAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/** What a child, parent or Kamerad sees after scanning the Zugangsblatt, and the link in the mail that confirms the address */
class YouthAccessController extends Controller
{
    public function __construct(private readonly YouthAccess $access) {}

    public function show(string $code): View|Response
    {
        $found = $this->access->find($code);
        if (! $found) {
            return response()->view('youth-access.invalid', ['message' => 'Dieser QR-Code gilt nicht mehr. Bitte lass dir von deiner Feuerwehr ein neues Blatt geben.'], 404);
        }

        return view('youth-access.form', [
            'code' => $code,
            'forParents' => $found->isForParents(),
            'forMember' => $found->isForMember(),
            'child' => YouthAccess::shortName($found->user),
            'known' => ($known = $this->access->knownAddress($found)) !== null ? YouthAccess::maskAddress($known) : null,
            'done' => $this->access->isDone($found),
        ]);
    }

    public function store(Request $request, string $code): View|Response|RedirectResponse
    {
        $found = $this->access->find($code);
        if (! $found) {
            return $this->show($code);
        }

        // The address is on file: nothing to type in, and nothing else is accepted
        if (($known = $this->access->knownAddress($found)) !== null) {
            return $this->send($found, $code, $known, null, YouthAccess::maskAddress($known));
        }

        $data = $request->validate([
            'name' => [$found->isForParents() ? 'required' : 'exclude', 'string', 'max:150'],
            'email' => ['required', 'string', 'max:254', 'email'],
            'email_confirmation' => ['required', 'string', 'max:254', function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                if (mb_strtolower(trim((string) $value)) !== mb_strtolower(trim((string) $request->string('email')))) {
                    $fail('Die beiden E-Mail-Adressen sind nicht gleich.');
                }
            }],
            'consent' => [$found->isForParents() || $found->isForMember() ? 'exclude' : 'accepted'],
        ], [
            'name.*' => 'Bitte gib deinen Vor- und Nachnamen ein.',
            'email.required' => 'Bitte gib deine E-Mail-Adresse ein.',
            'email.*' => 'Bitte gib eine gültige E-Mail-Adresse ein.',
            'email_confirmation.required' => 'Bitte gib die E-Mail-Adresse zur Sicherheit noch einmal ein.',
            'consent.accepted' => 'Bitte frag erst deine Eltern und setze dann den Haken.',
        ]);

        return $this->send($found, $code, $data['email'], $data['name'] ?? null, $data['email']);
    }

    /** @param  string  $shown  the address as the page may show it */
    private function send(AccessCode $found, string $code, string $email, ?string $name, string $shown): RedirectResponse
    {
        try {
            $this->access->request($found, $email, $name);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return redirect()->route('youth-access.show', ['code' => $code])->with('youth_access_sent', $shown);
    }

    /** Only shows the button: mail scanners open links */
    public function showConfirm(string $token): View|Response
    {
        $request = $this->access->findRequest($token);

        return $request
            ? view('youth-access.confirm', ['token' => $token, 'email' => $request->email, 'forParents' => $request->code->isForParents(), 'child' => YouthAccess::shortName($request->code->user)])
            : response()->view('youth-access.invalid', ['message' => 'Dieser Link ist ungültig, abgelaufen oder schon benutzt. Hast du deinen Zugang schon bestätigt, melde dich einfach an. Sonst scanne den QR-Code auf deinem Blatt noch einmal.'], 404);
    }

    public function confirm(Request $request, string $token): View|Response|RedirectResponse
    {
        try {
            $account = $this->access->confirm($token, $request);
        } catch (ValidationException $e) {
            return response()->view('youth-access.invalid', ['message' => collect($e->errors())->flatten()->first()], 422);
        }

        if ($account === null) {
            return view('youth-access.parent-member');
        }
        $request->session()->regenerate();

        if ($account instanceof Guardian) {
            return redirect()->route('parents.index');
        }

        return $request->session()->pull('first_login') ? redirect()->route('welcome') : redirect()->route('home');
    }
}
