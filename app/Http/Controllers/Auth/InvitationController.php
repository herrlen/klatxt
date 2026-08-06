<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Invitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Nimmt einen Einladungslink entgegen.
 *
 * Der Code wandert in die Sitzung und nicht in ein verstecktes Feld: sonst
 * steht er im abgeschickten Formular und damit potenziell in Logs und
 * Fehlerberichten. Geprueft wird er beim Anlegen des Kontos noch einmal -
 * die Sitzung ist ein Transportmittel, keine Zusicherung.
 */
class InvitationController extends Controller
{
    public const SESSION_KEY = 'einladung';

    public function __invoke(Request $request, string $code): RedirectResponse
    {
        $einladung = Invitation::query()->usable()->firstWhere('code', $code);

        // Kein stiller Abbruch: ein abgelaufener oder verbrauchter Link
        // sagt das und laesst den Weg ueber die normale Registrierung offen.
        if ($einladung === null) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('register')
                ->with('status', __('klatxt.invitation.invalid'));
        }

        $request->session()->put(self::SESSION_KEY, $einladung->code);

        return redirect()->route('register');
    }
}
