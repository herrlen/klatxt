<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\AnalyticsOptOut;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Einstellungen, die ohne Konto gelten.
 *
 * Es gibt genau eine: der Widerspruch gegen die Reichweitenmessung. Die
 * Seite steht trotzdem offen fuer alle und nicht hinter der Anmeldung -
 * wer widersprechen will, soll dafuer kein Konto anlegen muessen.
 *
 * Was das eigene Konto betrifft, steht weiter unter /konto. Diese Seite
 * verweist darauf, statt es zu verdoppeln.
 */
class SettingsController extends Controller
{
    public function show(Request $request): View
    {
        return view('settings.show', [
            'widerspruch' => AnalyticsOptOut::active($request),
            'messungMoeglich' => AnalyticsOptOut::measurementConfigured(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $daten = $request->validate([
            'messung' => ['required', 'in:an,aus'],
        ]);

        $widerspruch = $daten['messung'] === 'aus';

        return back()
            ->with('status', $widerspruch
                ? __('klatxt.settings.measurement_off_notice')
                : __('klatxt.settings.measurement_on_notice'))
            ->withCookie(AnalyticsOptOut::cookieFor($widerspruch));
    }
}
