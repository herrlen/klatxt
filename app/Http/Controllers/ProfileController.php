<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(private readonly ProfileService $profiles) {}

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

        $reiter = $request->query('reiter') === 'kommentare' ? 'kommentare' : 'beitraege';

        return view('profiles.show', [
            'user' => $user,
            'statistik' => $this->profiles->statistics($user),
            'reiter' => $reiter,
            'posts' => $reiter === 'beitraege' ? $this->profiles->posts($user) : null,
            'comments' => $reiter === 'kommentare' ? $this->profiles->comments($user) : null,
        ]);
    }
}
