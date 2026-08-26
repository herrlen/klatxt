<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\DeleteUserAccount;
use App\Actions\ExportUserData;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CommentResource;
use App\Http\Resources\Api\V1\PostResource;
use App\Services\ProfileService;
use App\Support\ThreadPath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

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
    public function __construct(private readonly ProfileService $profiles) {}

    /**
     * Die eigenen Listen - dieselben Reiter wie unter /konto im Web.
     *
     * Ein Endpunkt mit Parameter statt fuenf Adressen: es ist eine Ansicht
     * mit einem Umschalter, und fuenf Adressen fuer eine Ansicht waeren
     * fuenf Stellen, an denen dieselbe Regel stehen muesste.
     *
     * Entwuerfe stehen ausdruecklich mit drin. Sie sind der einzige Inhalt,
     * den ein Konto hat und ueber die API sonst nirgends sehen koennte:
     * ein Entwurf hat keinen Slug und taucht in keiner Liste auf.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $reiter = match ($request->query('list')) {
            'comments' => 'comments',
            'replies' => 'replies',
            'ratings' => 'ratings',
            'drafts' => 'drafts',
            default => 'posts',
        };

        $seite = match ($reiter) {
            'comments' => $this->profiles->comments($user),
            'replies' => $this->profiles->repliesReceived($user),
            'ratings' => $this->profiles->rated($user),
            'drafts' => $this->profiles->drafts($user),
            default => $this->profiles->posts($user),
        };

        /*
         * Beitraege und Entwuerfe sind Beitraege, Kommentare und erhaltene
         * Antworten sind Antworten. Die Zuordnung steht hier und nicht in
         * der Resource: die Resource kennt ihren Typ, nicht den Reiter.
         *
         * "ratings" ist der Sonderfall und braucht eine eigene Abbildung:
         * ProfileService::rated() vereinigt Beitraege und Antworten in
         * einer Query und liefert deshalb rohe Zeilen, keine Models. Sie in
         * eine Model-Resource zu geben endete in einem 500er - die Resource
         * rief Methoden auf, die es auf stdClass nicht gibt.
         */
        $daten = match ($reiter) {
            // items() und nicht getCollection(): nur die konkrete Klasse
            // kennt getCollection(), der Vertrag kennt items().
            'posts', 'drafts' => PostResource::collection($seite->items())->resolve($request),
            'ratings' => array_map($this->bewertetes(...), $seite->items()),
            default => CommentResource::collection($seite->items())->resolve($request),
        };

        return response()->json([
            'data' => $daten,
            'meta' => [
                'list' => $reiter,
                'page' => $seite->currentPage(),
                'pages' => $seite->lastPage(),
                'total' => $seite->total(),
            ],
        ]);
    }

    /**
     * Eine Zeile der Bewertungsliste.
     *
     * Beitrag und Antwort in einer Liste, deshalb eine gemeinsame Form mit
     * einem "type"-Feld statt zweier Varianten: der Client sortiert sie
     * ohnehin gemeinsam nach Umstrittenheit.
     *
     * Adressiert wird ueber den Slug des Beitrags und - bei einer Antwort -
     * ihre Position. Das ist genau das, was ein Client braucht, um
     * hinzuspringen; die id einer Antwort kommt mit, weil das Fragment im
     * Web an ihr haengt.
     *
     * @return array<string, mixed>
     */
    private function bewertetes(object $zeile): array
    {
        $istBeitrag = $zeile->art === 'post';

        return [
            'type' => $istBeitrag ? 'post' : 'comment',
            'id' => $istBeitrag ? null : (int) $zeile->id,
            'slug' => $zeile->slug,
            'title' => $istBeitrag ? $zeile->titel : $zeile->beitrag_titel,
            'position' => $istBeitrag ? null : ThreadPath::toPosition((string) $zeile->pfad),
            'body' => $zeile->text,
            'agree_count' => (int) $zeile->agree_count,
            'dissent_count' => (int) $zeile->dissent_count,
            'controversy' => (float) $zeile->controversy,
            'created_at' => Carbon::parse($zeile->created_at)->toAtomString(),
        ];
    }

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
