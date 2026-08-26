<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Comment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Eine Antwort im Thread (A10).
 *
 * Die Verschachtelung steht im JSON und wird nicht vom Client geraten:
 * "replies" traegt die Kinder, rekursiv. Eine flache Liste mit "parent_id"
 * waere kuerzer und wuerde den Client zwingen, den Baum selbst zu bauen -
 * in jeder App noch einmal, jedes Mal etwas anders.
 *
 * "position" ist die Monospace-Nummer (1.1.2.1), die bei klatxt an der
 * Stelle steht, wo andere Plattformen ein Profilbild zeigen (A3). Sie kommt
 * aus dem Materialized Path und ist damit keine erfundene Zahl, sondern die
 * Adresse der Antwort im Strang.
 *
 * @mixin Comment
 */
class CommentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /*
             * Die id steht hier, anders als beim Beitrag: eine Antwort hat
             * keinen Slug, und der Client braucht einen Schluessel, um auf
             * sie zu antworten oder sie zu bewerten.
             */
            'id' => $this->id,
            'position' => $this->position,
            'depth' => $this->depth,

            /*
             * Vom lesenden Konto blockiert (A3). Der Text kommt dann nicht
             * mit - der Client zeigt an dieser Stelle eine Notiz, so wie
             * das Web es tut.
             *
             * Das Feld steht nur da, wo ein Konto angemeldet ist: fuer
             * Gaeste gibt es keine Blockade und damit auch nichts zu
             * melden.
             *
             * Die Zahlen darunter bleiben unberuehrt. Blockieren aendert
             * die Anzeige, nie den Stand - sonst liesse sich der
             * Widerspruchsbalken durch Blockieren verschieben.
             */
            'blocked' => $this->when(
                $request->user() !== null,
                fn (): bool => (bool) $this->getAttribute('blocked'),
            ),

            'body' => $this->getAttribute('blocked') === true ? null : $this->body,

            // Kann null sein - anonymisiert nach einer Kontoloeschung.
            'author' => $this->whenLoaded(
                'user',
                fn () => $this->user === null ? null : ['pseudonym' => $this->user->pseudonym],
                null,
            ),

            /*
             * Die Haltung, sofern der Umschalter an ist
             * (klatxt.features.stance_selector). Ist er aus, steht hier
             * null - und nicht etwa ein geratener Wert.
             */
            'stance' => $this->stance,

            'agree_count' => $this->agree_count,
            'dissent_count' => $this->dissent_count,
            'controversy' => $this->controversy,

            // Dasselbe Fenster wie beim Beitrag, nie laenger als seines.
            'voting_open' => ! $this->votingClosed(),
            'votes_close_at' => $this->votes_close_at?->toAtomString(),

            'created_at' => $this->created_at?->toAtomString(),

            'my_vote' => $this->when(
                $request->user() !== null,
                fn () => $this->getAttribute('my_vote'),
            ),

            /*
             * Die Kinder. Immer da, auch leer: ein Feld, das mal fehlt und
             * mal nicht, zwingt jeden Client zu einer Fallunterscheidung,
             * die nichts bedeutet.
             */
            'replies' => self::collection($this->whenLoaded('children', fn () => $this->children, collect())),
        ];
    }
}
