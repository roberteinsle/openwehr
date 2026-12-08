<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Guardian;
use App\Models\User;
use App\Services\ActivityRecorder;
use App\Support\Demo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Demo instance only: signs a visitor in as one of the sample accounts (Demo::ACCOUNTS) without a mail.
 * Outside DEMO_MODE the route answers 404, like an unknown page.
 */
class DemoLoginController extends Controller
{
    public function __invoke(Request $request, string $account): RedirectResponse
    {
        abort_unless(Demo::enabled() && isset(Demo::ACCOUNTS[$account]), 404);
        $entry = Demo::ACCOUNTS[$account];

        Auth::guard('web')->logout();
        Auth::guard('guardian')->logout();

        if ($entry['guard'] === 'guardian') {
            $guardian = Guardian::where('email', $entry['email'])->first();
            if ($guardian === null) {
                return $this->missing();
            }
            Auth::guard('guardian')->login($guardian);
            $request->session()->regenerate();
            app(ActivityRecorder::class)->record('login', Guardian::class, $guardian->id, 'Demo-Login: '.$guardian->name);

            return redirect()->route('parents.index');
        }

        $user = User::where('email', $entry['email'])->first();
        if ($user === null || ! $user->is_active) {
            return $this->missing();
        }
        Auth::login($user);
        $request->session()->regenerate();
        $user->update(['last_login_at' => now()]);
        app(ActivityRecorder::class)->record('login', User::class, $user->id, 'Demo-Login: '.$user->name, userId: $user->id);

        return redirect()->route('home');
    }

    /** A visitor deleted or deactivated the account: it comes back with the next reset */
    private function missing(): RedirectResponse
    {
        return redirect()->route('auth.magic-link.form')
            ->withErrors(['demo' => 'Dieses Demo-Konto wurde von einem anderen Besucher verändert. Nach dem nächsten nächtlichen Zurücksetzen ist es wieder da.']);
    }
}
