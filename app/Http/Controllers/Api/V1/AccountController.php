<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\DeleteUserAccount;
use App\Actions\ExportUserData;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Betroffenenrechte ueber die API (A9, A11).
 *
 * Beides ist Pflicht, nicht Kuer: ohne In-App-Kontoloeschung blockiert der
 * App-Store-Review nach Guideline 5.1.1, und Google Play verlangt es
 * ebenso. Der Datenexport folgt aus Art. 15 und 20 DSGVO.
 *
 * Die Logik steht in den Actions und wird hier nicht nachgebaut: dieselbe
 * Loeschung, dasselbe Loeschprotokoll, derselbe Export wie im Web. Was hier
 * steht, ist ausschliesslich das, was sich zwischen Browser und App
 * unterscheidet - dort die Sitzung, hier die Token.
 */
class AccountController extends Controller
{
    /**
     * Auskunft und Datenuebertragbarkeit (Art. 15 und 20 DSGVO).
     *
     * Derselbe Inhalt wie im Web, ohne den Download-Kopf: "attachment" ist
     * fuer einen App-Client sinnlos. "no-store" bleibt - ein Dokument mit
     * allen eigenen Daten hat in keinem Cache etwas verloren.
     */
    public function export(Request $request, ExportUserData $export): JsonResponse
    {
        return response()->json(
            ['data' => $export($request->user())],
            200,
            ['Cache-Control' => 'no-store, private'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    /**
     * Kontoloeschung (Art. 17 DSGVO).
     *
     * Das Passwort ist Pflicht - nicht aus Misstrauen, sondern weil ein
     * unbeaufsichtigtes Geraet sonst genuegt, um ein fremdes Konto zu
     * entfernen. Dieselbe Regel wie im Web.
     */
    public function destroy(Request $request, DeleteUserAccount $delete): JsonResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ], [], ['password' => 'Passwort']);

        $user = $request->user();

        /*
         * Erst alle Token widerrufen, dann loeschen - nicht andersherum.
         *
         * Der Grund ist derselbe wie beim Auth::logout() im Web-Controller,
         * nur eine Ebene tiefer: die Token haengen ueber tokenable am Konto,
         * und eine Loeschung ueber die Beziehung nach dem delete() liefe ins
         * Leere. Ausgeschrieben statt der Fremdschluesselregel ueberlassen,
         * damit im Loeschweg sichtbar steht, dass die Zugaenge zuerst
         * sterben.
         *
         * Alle, nicht nur das benutzte: hier meldet sich niemand ab,
         * hier verschwindet ein Konto. Ein Token, das ein geloeschtes Konto
         * ueberlebt, waere ein Zugang ins Nichts - und im schlechteren Fall
         * ein Zugang zu einem spaeter neu vergebenen Schluessel.
         */
        $user->tokens()->delete();

        $reference = $delete($user);

        return response()->json([
            'data' => [
                'deleted' => true,

                /*
                 * Die anonyme Vorgangsnummer. Mit ihr kann die betroffene
                 * Person auf den Vorgang verweisen, ohne dass wir sie
                 * identifizieren koennen - sie steht im Loeschprotokoll,
                 * das Konto selbst nicht mehr.
                 */
                'reference' => $reference,
            ],
        ]);
    }
}
