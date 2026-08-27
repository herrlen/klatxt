<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\BlockUser;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Blockieren und Blockade aufheben (A3, seit dem 26. August 2026).
 *
 * Es gibt bewusst keine Route, die Blockaden auflistet - weder die eigenen
 * noch fremde. Der Zustand steht am Profil, an dem er gilt, und sonst
 * nirgends: eine Liste waere eine Sammlung von Aussagen ueber Personen, die
 * diese Personen nie zu sehen bekommen.
 */
class BlockController extends Controller
{
    public function __construct(private readonly BlockUser $blocks) {}

    public function store(Request $request, User $user): RedirectResponse
    {
        try {
            $this->blocks->block($request->user(), $user);
        } catch (InvalidArgumentException) {
            // Das eigene Profil leitet ohnehin auf das Konto um; hier
            // landet nur, wer die Adresse von Hand baut.
            return redirect()->route('profiles.show', $user);
        }

        return redirect()->route('profiles.show', $user)
            ->with('status', __('klatxt.blocked.action'));
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->blocks->unblock($request->user(), $user);

        return redirect()->route('profiles.show', $user)
            ->with('status', __('klatxt.blocked.undo'));
    }
}
