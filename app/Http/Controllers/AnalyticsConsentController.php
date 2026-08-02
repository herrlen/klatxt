<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\AnalyticsConsent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Zustimmung und Widerruf zur Reichweitenmessung.
 *
 * Ein gewoehnliches Formular, kein Skript. Das ist hier nicht nur Haltung:
 * eine Einwilligung, die ohne JavaScript nicht widerrufbar waere, waere
 * keine wirksame Einwilligung - Art. 7 Abs. 3 DSGVO verlangt, dass der
 * Widerruf so einfach ist wie die Erteilung.
 *
 * Beide Richtungen laufen durch denselben Endpunkt. Ein eigener Weg fuers
 * Ablehnen waere ein Weg, den man vergessen kann.
 */
class AnalyticsConsentController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $daten = $request->validate([
            'entscheidung' => ['required', Rule::in([
                AnalyticsConsent::GRANTED,
                AnalyticsConsent::DENIED,
            ])],
        ]);

        $meldung = $daten['entscheidung'] === AnalyticsConsent::GRANTED
            ? __('klatxt.analytics.granted_notice')
            : __('klatxt.analytics.denied_notice');

        // Zurueck auf die Seite, auf der entschieden wurde. Wer mitten im
        // Lesen auf "ablehnen" tippt, soll nicht auf der Startseite landen.
        return back()
            ->with('status', $meldung)
            ->withCookie(AnalyticsConsent::cookieFor($daten['entscheidung']));
    }
}
