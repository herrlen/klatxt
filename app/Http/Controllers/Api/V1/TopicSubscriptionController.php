<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\SubscribeToTopic;
use App\Http\Controllers\Controller;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Themen im Abo (A3, seit dem 23. August 2026).
 *
 * Ein Konto hakt Themen an und bekommt einmal taeglich eine Mail mit den
 * neuen Beitraegen darin. Kein Widerspruch zum Folgen-Verbot, sondern sein
 * Gegenstueck: ein Thema gehoert niemandem, jeder Beitrag darin loest
 * dieselbe Mail aus, und es gibt nichts zu gewichten.
 *
 * Die Grenzen, damit das so bleibt: keine Sofortmail je Beitrag, keine
 * Mail auf Beitraege gefolgter Personen, keine sichtbare Abonnentenzahl je
 * Thema, keine Sortierung und keine Empfehlung, die darauf zugreift.
 *
 * Die Beziehung ist ein personenbezogener Datensatz - der Zeitstempel ist
 * der Einwilligungsnachweis nach Art. 7 Abs. 1 DSGVO und steht deshalb
 * auch im Datenexport.
 */
class TopicSubscriptionController extends Controller
{
    public function __construct(private readonly SubscribeToTopic $abos) {}

    public function show(Request $request): JsonResponse
    {
        $abonniert = $this->abos->subscribedTopicIds($request->user());

        return response()->json([
            'data' => [
                'topics' => Topic::query()
                    ->whereIn('id', $abonniert)
                    ->orderBy('name')
                    ->pluck('slug')
                    ->all(),
            ],
        ]);
    }

    /**
     * Die Auswahl setzen.
     *
     * PUT und nicht POST: der Aufruf beschreibt den Zustand vollstaendig,
     * nicht eine Ergaenzung. Wer alle Haken entfernt, schickt eine leere
     * Liste - und genau das beendet alle Abos.
     *
     * Adressiert ueber Slugs, nicht ueber ids: die id ist eine Interna der
     * Datenbank und steht in keiner API-Antwort.
     */
    public function update(Request $request): JsonResponse
    {
        $daten = $request->validate([
            'topics' => ['present', 'array'],
            'topics.*' => ['string', Rule::exists('topics', 'slug')],
        ]);

        $ids = Topic::query()
            ->whereIn('slug', $daten['topics'])
            ->pluck('id')
            ->all();

        $this->abos->sync($request->user(), $ids);

        return response()->json([
            'data' => ['topics' => array_values($daten['topics'])],
        ]);
    }
}
