<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\RecordConsent;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Erneute Zustimmung nach einer Aenderung der Rechtstexte.
 *
 * Kein Wegklicken: es gibt genau zwei Wege von dieser Seite - zustimmen
 * oder abmelden. Ein dritter waere eine stillschweigende Zustimmung, und
 * die ist nach Art. 4 Nr. 11 DSGVO keine.
 */
class ConsentController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $offen = RecordConsent::outstanding($request->user());

        // Wer hier landet, ohne dass etwas offen ist, hat schon zugestimmt -
        // dann ist diese Seite eine Sackgasse und keine Aufgabe.
        if ($offen === []) {
            return redirect()->route('posts.index');
        }

        return view('auth.consent', [
            'offen' => $offen,
            'aenderungen' => (array) config('klatxt.legal.changes'),
        ]);
    }

    public function store(Request $request, RecordConsent $recordConsent): RedirectResponse
    {
        $offen = RecordConsent::outstanding($request->user());

        if ($offen === []) {
            return redirect()->route('posts.index');
        }

        $request->validate(['accepted' => ['accepted']]);

        $recordConsent($request->user(), $offen, $request->ip());

        return redirect()->route('posts.index')
            ->with('status', __('klatxt.consent.recorded'));
    }
}
