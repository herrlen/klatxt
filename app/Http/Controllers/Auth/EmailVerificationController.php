<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Double-Opt-in: das Konto existiert nach der Registrierung, darf aber
 * erst schreiben, wenn die Adresse bestaetigt ist. Lesen geht sofort.
 */
class EmailVerificationController extends Controller
{
    public function notice(Request $request): RedirectResponse|View
    {
        return $request->user()->hasVerifiedEmail()
            ? redirect()->route('posts.index')
            : view('auth.verify-email');
    }

    /**
     * EmailVerificationRequest prueft die signierte URL selbst - der
     * Link traegt eine Signatur ueber ID und E-Mail-Hash und laesst sich
     * weder faelschen noch auf ein anderes Konto umbiegen.
     */
    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('posts.index');
        }

        if ($request->user()->markEmailAsVerified()) {
            event(new Verified($request->user()));
        }

        return redirect()->route('posts.index')
            ->with('status', 'deine adresse ist bestaetigt.');
    }

    public function send(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('posts.index');
        }

        $request->user()->sendEmailVerificationNotification();

        return back()->with('status', 'die mail ist unterwegs.');
    }
}
