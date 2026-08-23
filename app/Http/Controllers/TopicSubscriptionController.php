<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\SubscribeToTopic;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Themen abonnieren und abbestellen.
 *
 * Der Controller nimmt entgegen und leitet weiter; was ein Abo ist und was
 * beim Speichern mit dem Einwilligungszeitpunkt passiert, entscheidet
 * App\Actions\SubscribeToTopic (E4).
 */
class TopicSubscriptionController extends Controller
{
    public function update(Request $request, SubscribeToTopic $abos): RedirectResponse
    {
        $daten = $request->validate([
            'themen' => ['array'],
            'themen.*' => ['integer'],
        ]);

        $abos->sync($request->user(), $daten['themen'] ?? []);

        return redirect()
            ->route('settings.show')
            ->with('status', __('klatxt.subscriptions.saved'));
    }

    /**
     * Der Weg aus der Mail: ein Klick, kein Login.
     *
     * Die Signatur haengt am Konto und wird von der Route geprueft
     * ('signed'). Mehr als die eigenen Abos laesst sich damit nicht
     * beenden - das Konto bleibt, die Beitraege bleiben, nur die Mails
     * hoeren auf.
     *
     * Bewusst ohne Bestaetigungsseite mit Knopf: wer in einer Mail auf
     * "abbestellen" klickt, hat sich entschieden. Eine Rueckfrage waere
     * die zweite Huerde vor einer Sache, die ohne Huerde funktionieren
     * muss - und der Weg zurueck steht in den Einstellungen.
     */
    public function unsubscribe(User $user, SubscribeToTopic $abos): RedirectResponse
    {
        $abos->unsubscribeAll($user);

        return redirect()
            ->route('settings.show')
            ->with('status', __('klatxt.digest.unsubscribed'));
    }
}
