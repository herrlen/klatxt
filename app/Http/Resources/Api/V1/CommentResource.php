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
     * Kommt der Wortlaut mit?
     *
     * Zwei Gruende, ihn zurueckzuhalten, mit verschiedener Reichweite: das
     * Entfernen gilt fuer alle, die Blockade nur fuer das lesende Konto.
     */
    private function verborgen(): bool
    {
        return $this->isRemoved() || $this->getAttribute('blocked') === true;
    }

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
             * Von der Moderation entfernt.
             *
             * Der Wortlaut kommt dann NICHT mit - fuer niemanden, auch
             * nicht fuer angemeldete Konten. Das Web ersetzt ihn durch eine
             * Notiz (comment.blade.php), und die API muss dasselbe tun:
             * eine Entfernung, die sich ueber einen zweiten Kanal
             * rueckgaengig machen laesst, ist keine.
             *
             * Die Zeile stand hier zuerst nicht, und das war ein Fehler
             * derselben Sorte wie beim Meldeformular: die Schutzschicht lag
             * im Web in der View, und die API hat keine View. Der Datensatz
             * bleibt absichtlich stehen, damit die Antworten darunter
             * nachvollziehbar bleiben - also liegt der Text da und wird
             * ausgeliefert, wenn ihn niemand zurueckhaelt.
             */
            'removed' => $this->isRemoved(),

            /*
             * Vom lesenden Konto blockiert (A3). Der Text kommt dann
             * ebenfalls nicht mit - der Client zeigt an dieser Stelle eine
             * Notiz, so wie das Web es tut.
             *
             * Das Feld steht nur da, wo ein Konto angemeldet ist: fuer
             * Gaeste gibt es keine Blockade und damit auch nichts zu
             * melden.
             *
             * Anders als beim Entfernen bleiben die Zahlen hier stehen.
             * Blockieren aendert die Anzeige einer Person, nie den Stand -
             * sonst liesse sich der Widerspruchsbalken durch Blockieren
             * verschieben.
             */
            'blocked' => $this->when(
                $request->user() !== null,
                fn (): bool => (bool) $this->getAttribute('blocked'),
            ),

            'body' => $this->verborgen() ? null : $this->body,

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
             *
             * Bei einem entfernten Kommentar faellt sie weg: sie ist eine
             * Aussage ueber einen Text, den es nicht mehr gibt.
             */
            'stance' => $this->isRemoved() ? null : $this->stance,

            /*
             * Die Zahlen eines entfernten Kommentars fallen weg - das Web
             * zeigt an seiner Stelle nur die Notiz, ohne Balken und ohne
             * Zaehler. Ein Stand ohne den Text, auf den er sich bezieht,
             * ist keine Auskunft, sondern ein Rest.
             *
             * Beim blockierten Kommentar ist es umgekehrt: dort bleiben sie
             * (siehe oben).
             */
            'agree_count' => $this->isRemoved() ? null : $this->agree_count,
            'dissent_count' => $this->isRemoved() ? null : $this->dissent_count,
            'controversy' => $this->isRemoved() ? null : $this->controversy,

            // Dasselbe Fenster wie beim Beitrag, nie laenger als seines.
            'voting_open' => $this->isRemoved() ? false : ! $this->votingClosed(),
            'votes_close_at' => $this->isRemoved() ? null : $this->votes_close_at?->toAtomString(),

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
