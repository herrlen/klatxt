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

        return redirect()->route('profiles.show', $user)
            ->with('status', __('klatxt.follow.now_following', ['pseudonym' => $user->pseudonym]));
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->folgen->unfollow($request->user(), $user);

        return redirect()->route('profiles.show', $user)
            ->with('status', __('klatxt.follow.no_longer', ['pseudonym' => $user->pseudonym]));
    }
}
