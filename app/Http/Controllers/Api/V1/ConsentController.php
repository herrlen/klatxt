<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\RecordConsent;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Erneute Zustimmung nach einer Aenderung der Rechtstexte.
 *
 * Ohne diesen Weg waere "consent_required" eine Sackgasse: die
 * Schreib-Middleware lehnt ab, und die App haette keine Moeglichkeit, den
 * Zustand aufzuloesen - der Fehlertext muesste den Nutzer in den Browser
 * schicken. Genau das ist die zweite Wahrheit, die A9 ausschliesst.
 */
class ConsentController extends Controller
{
    /**
     * Was offen ist - und was sich geaendert hat.
     *
     * Die Aenderungsbeschreibung gehoert dazu und wird nicht weggelassen:
     * eine erneute Zustimmung ohne Angabe, was anders ist, ist eine
     * Zumutung. Niemand liest zwei Rechtstexte noch einmal ganz, um
     * herauszufinden, was sich geaendert hat.
     */
    public function show(Request $request): JsonResponse
    {
        $offen = RecordConsent::outstanding($request->user());

        /** @var array<string, ?string> $aenderungen */
        $aenderungen = (array) config('klatxt.legal.changes');

        return response()->json([
            'data' => [
                'outstanding' => array_map(
                    fn (string $dokument): array => [
                        'document' => $dokument,
                        'version' => RecordConsent::versionOf($dokument),
                        'changes' => $aenderungen[$dokument] ?? null,
                    ],
                    $offen,
                ),
            ],
        ]);
    }

    /**
     * Zustimmen.
     *
     * "accepted" ist Pflicht und muss wahr sein - dieselbe Regel wie im
     * Web. Eine Zustimmung, die der Client stillschweigend mitschickt,
     * waere keine.
     */
    public function store(Request $request, RecordConsent $recordConsent): JsonResponse
    {
        $offen = RecordConsent::outstanding($request->user());

        if ($offen === []) {
            // Nichts offen ist kein Fehler: der Client hat entweder schon
            // zugestimmt oder war nie betroffen.
            return response()->json(['data' => ['recorded' => [], 'outstanding' => []]]);
        }

        $request->validate(['accepted' => ['accepted']]);

        $recordConsent($request->user(), $offen, $request->ip());

        return response()->json([
            'data' => [
                'recorded' => $offen,
                'outstanding' => [],
            ],
        ]);
    }
}
