<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\RecordConsent;
use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\Consent;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request, RecordConsent $recordConsent): RedirectResponse
    {
        // Konto und Einwilligungsnachweis gehoeren in dieselbe Transaktion.
        // Ein Konto ohne Nachweis waere eine Verarbeitung ohne belegbare
        // Rechtsgrundlage - und die faellt erst auf, wenn jemand fragt.
        $user = DB::transaction(function () use ($request, $recordConsent): User {
            $user = User::create($request->safe()->only(['pseudonym', 'email', 'password']));

            $recordConsent($user, [
                Consent::TYPE_TERMS,
                Consent::TYPE_PRIVACY,
                Consent::TYPE_AGE,
            ], $request->ip());

            return $user;
        });

        // Loest den Versand der Bestaetigungsmail aus (Double-Opt-in).
        event(new Registered($user));

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('verification.notice');
    }
}
