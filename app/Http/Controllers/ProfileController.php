<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\BlockUser;
use App\Actions\FollowUser;
use App\Models\User;
use App\Services\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(
        private readonly ProfileService $profiles,
        private readonly FollowUser $folgen,
        private readonly BlockUser $blocks,
    ) {}

    /**
     * Das oeffentliche Profil eines Kontos. Erreichbar ueber das Pseudonym,
     * nicht ueber die ID - eine fortlaufende Nummer in der URL verriete,
     * wie viele Konten es gibt und in welcher Reihenfolge sie entstanden.
     */
    public function show(Request $request, User $user): View|RedirectResponse
    {
        // Das eigene Profil hat eine eigene Ansicht mit Entwuerfen und
        // Kontoeinstellungen - hier landet niemand auf einer halben
        // Fassung seiner selbst.
        if ($request->user()?->is($user)) {
            return redirect()->route('account.show');
        }

        /*
         * Vier Reiter, einer je Zahl im Kopf. Ein unbekannter Wert landet
         * bei den Beitraegen und nicht in einem Fehler: ein Tippfehler im
         * Parameter ist kein Grund, eine Seite zu verweigern.
         */
        $reiter = match ($request->query('reiter')) {
            'kommentare' => 'kommentare',
            'antworten' => 'antworten',
            'bewertungen' => 'bewertungen',
            default => 'beitraege',
        };

        return view('profiles.show', [
            'user' => $user,
            'statistik' => $this->profiles->statistics($user),
            'reiter' => $reiter,

            // Nur die eigene Beziehung zu diesem Konto - nie eine Zahl.
            // "Wie viele folgen dieser Person" wird nicht abgefragt, weil
            // es nicht angezeigt werden darf (A3).
            'folgeIch' => $this->folgen->follows($request->user(), $user),

            /*
             * Blockiere ich dieses Konto? (A3)
             *
             * Nur der eigene Zustand - nicht, ob dieses Konto mich
             * blockiert hat. Das waere eine Auskunft ueber eine fremde
             * Entscheidung und wuerde das stille Blockieren aufheben.
             */
            'blockiereIch' => $this->blocks->blocks($request->user(), $user),

            // Geladen wird nur, was der gewaehlte Reiter auch zeigt.
            'posts' => $reiter === 'beitraege' ? $this->profiles->posts($user) : null,
            'comments' => $reiter === 'kommentare' ? $this->profiles->comments($user) : null,
            'antworten' => $reiter === 'antworten' ? $this->profiles->repliesReceived($user) : null,
            'bewertet' => $reiter === 'bewertungen' ? $this->profiles->rated($user) : null,
        ]);
    }
}
