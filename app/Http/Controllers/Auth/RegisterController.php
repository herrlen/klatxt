<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\RecordConsent;
use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\Consent;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(Request $request): View
    {
        return view('auth.register', [
            'eingeladen' => $this->invitation($request) !== null,
        ]);
    }

    public function store(RegisterRequest $request, RecordConsent $recordConsent): RedirectResponse
    {
        $einladung = $this->invitation($request);

        // Konto und Einwilligungsnachweis gehoeren in dieselbe Transaktion.
        // Ein Konto ohne Nachweis waere eine Verarbeitung ohne belegbare
        // Rechtsgrundlage - und die faellt erst auf, wenn jemand fragt.
        $user = DB::transaction(function () use ($request, $recordConsent, $einladung): User {
            $user = User::create($request->safe()->only(['pseudonym', 'email', 'password']));

            $recordConsent($user, [
                Consent::TYPE_TERMS,
                Consent::TYPE_PRIVACY,
                Consent::TYPE_AGE,
            ], $request->ip());

            $einladung?->redeem($user);

            return $user;
        });

        $request->session()->forget(InvitationController::SESSION_KEY);

        // Loest den Versand der Bestaetigungsmail aus (Double-Opt-in).
        event(new Registered($user));

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('verification.notice');
    }

    /**
     * Die Einladung aus der Sitzung, sofern sie noch gilt.
     *
     * Ein abgelaufener Link blockiert die Anmeldung nicht: die
     * Registrierung ist ohnehin offen, und wer hier steht, hat das Formular
     * schon ausgefuellt. Die Einladung bleibt dann schlicht unbenutzt.
     */
    private function invitation(Request $request): ?Invitation
    {
        $code = $request->session()->get(InvitationController::SESSION_KEY);

        if (! is_string($code)) {
            return null;
        }

        return Invitation::query()->usable()->firstWhere('code', $code);
    }
}
