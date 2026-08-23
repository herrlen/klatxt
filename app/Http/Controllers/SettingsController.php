<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\SubscribeToTopic;
use App\Models\Topic;
use App\Support\AnalyticsOptOut;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Einstellungen.
 *
 * Die Seite steht offen fuer alle und nicht hinter der Anmeldung: der
 * Widerspruch gegen die Reichweitenmessung gilt ohne Konto, und wer
 * widersprechen will, soll dafuer keines anlegen muessen.
 *
 * Seit dem 23. August 2026 steht hier zusaetzlich das Abo der Themen - das
 * braucht ein Konto und eine bestaetigte Adresse und erscheint deshalb nur
 * dort, wo beides vorliegt.
 *
 * Was das eigene Konto betrifft, steht weiter unter /konto. Diese Seite
 * verweist darauf, statt es zu verdoppeln.
 */
class SettingsController extends Controller
{
    public function show(Request $request, SubscribeToTopic $abos): View
    {
        $konto = $request->user();

        return view('settings.show', [
            'widerspruch' => AnalyticsOptOut::active($request),
            'messungMoeglich' => AnalyticsOptOut::measurementConfigured(),

            // Dieselbe Reihenfolge wie im Themen-Waehler ueber der Liste:
            // alphabetisch. Eine Sortierung nach Beitragszahl waere eine
            // Rangliste der Themen.
            'themen' => Topic::orderBy('name')->get(['id', 'name']),
            'abonniert' => $konto !== null ? $abos->subscribedTopicIds($konto) : [],
            'aboMoeglich' => config('klatxt.notifications.new_in_subscribed_topic') === true,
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
