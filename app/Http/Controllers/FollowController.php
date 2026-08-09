<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\FollowUser;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Folgen und Entfolgen.
 *
 * Zwei Formulare, kein JavaScript - wie das Bewerten. Ein Knopf, der ohne
 * Skript nichts tut, ist kein Knopf.
 *
 * Was hier bewusst fehlt: eine Ansicht "meine Abos" und eine Liste
 * "folgen dir". Die erste waere ein personalisierter Feed, die zweite eine
 * sichtbare Followerzahl - beides schliesst A3 aus.
 *
 * Und keine Meldung nach dem Klick. E2 verlangt eine sichtbare Rueckmeldung
 * fuer jede Handlung - die gibt der Knopf selbst: er heisst danach anders.
 * Ein Kasten ueber dem Namen sagte dasselbe ein zweites Mal und schob den
 * Kopf der Seite nach unten.
 */
class FollowController extends Controller
{
    public function __construct(private readonly FollowUser $folgen) {}

    public function store(Request $request, User $user): RedirectResponse
    {
        try {
            $this->folgen->follow($request->user(), $user);
        } catch (InvalidArgumentException) {
            // Das eigene Profil leitet ohnehin auf das Konto um; hier
            // landet nur, wer die Adresse von Hand baut.
            return redirect()->route('profiles.show', $user);
        }

        return redirect()->route('profiles.show', $user);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->folgen->unfollow($request->user(), $user);

        return redirect()->route('profiles.show', $user);
    }
}
