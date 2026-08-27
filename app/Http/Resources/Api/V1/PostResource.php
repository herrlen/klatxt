<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ein Beitrag im API-Vertrag (A9).
 *
 * Diese Klasse ist die Grenze zwischen Tabelle und Vertrag. Sie spiegelt
 * das Schema ausdruecklich nicht: eine Spalte, die dazukommt, taucht hier
 * nicht von allein auf, und eine, die verschwindet, faellt beim Bauen auf
 * statt beim Client.
 *
 * Was hier bewusst NICHT steht:
 *   - id. Ein Beitrag wird ueber seinen Slug adressiert, sonst gaebe es
 *     zwei Adressen fuer dasselbe Dokument. Die numerische id ist eine
 *     Interna der Datenbank.
 *   - user_id, topic_id. Fremdschluessel sind kein Vertrag.
 *   - removed_by, moderator_note. Moderationsinterna (A11).
 *   - Ein Punktestand, ein Rang, eine Followerzahl (A3).
 *
 * @mixin Post
 */
class PostResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'title' => $this->title,
            'body' => $this->body,

            /*
             * Das Konto kann fehlen: nach einer Kontoloeschung steht
             * user_id auf null und der Beitrag bleibt anonym stehen
             * (DeleteUserAccount). Der Client muss diesen Fall koennen -
             * deshalb ausdruecklich null und kein erfundener Platzhalter.
             */
            'author' => $this->whenLoaded(
                'user',
                fn () => $this->user === null ? null : ['pseudonym' => $this->user->pseudonym],
                null,
            ),

            'topic' => $this->whenLoaded(
                'topic',
                fn () => $this->topic === null ? null : [
                    'name' => $this->topic->name,
                    'slug' => $this->topic->slug,
                ],
                null,
            ),

            /*
             * Der Widerspruchsbalken in Zahlen.
             *
             * Aus den denormalisierten Spalten, nie aus einem COUNT ueber
             * votes (A10) - der Balken haengt an jedem Beitrag jeder Liste,
             * und eine Aggregatabfrage je Zeile waere genau die N+1, die
             * die Spalten verhindern sollen.
             *
             * Die Namen bleiben agree_count und dissent_count. Sie sind
             * Teil des Vertrags und werden nicht uebersetzt: sichtbar steht
             * "zustimmung" und "widerspruch", im Code steht Englisch (A2,
             * A13).
             */
            /*
             * Die Selbstauskunft, wie der Text entstanden ist - oder null,
             * wenn nichts gesagt wurde.
             *
             * Eine Angabe der schreibenden Person, kein Befund: klatxt
             * prueft nichts nach und kennzeichnet nichts von sich aus. Ein
             * Client zeigt den Wert an, wenn er gesetzt ist, und erfindet
             * bei null nichts - "nicht gesagt" ist nicht dasselbe wie
             * "selbst geschrieben".
             *
             * Warum es das Feld ueberhaupt gibt: Art. 50 Abs. 4 KI-VO
             * verlangt die Offenlegung von KI-erzeugtem Text zu
             * Angelegenheiten von oeffentlichem Interesse. Die Pflicht
             * trifft die schreibende Person, nicht die Plattform; die API
             * traegt die Angabe nur weiter.
             */
            'digital_source_type' => $this->digital_source_type,

            'agree_count' => $this->agree_count,
            'dissent_count' => $this->dissent_count,
            'comment_count' => $this->comment_count,

            /*
             * Der Umstrittenheitswert, vorberechnet in der Spalte.
             *
             * Er ist die Groesse, nach der "umstritten" sortiert - und er
             * misst Reibung, nicht Beliebtheit. 50/50 ist der hoechste
             * Wert, nicht der schlechteste (A1). Ein Client, der daraus
             * eine Bestenliste baut, hat das Produkt missverstanden; die
             * API liefert die Zahl trotzdem, weil sie die Sortierung
             * erklaert.
             */
            'controversy' => $this->controversy,

            /*
             * Das Bewertungsfenster (E7).
             *
             * Beide Angaben, und zwar absichtlich: "voting_open" ist die
             * Antwort auf die Frage, ob der Knopf jetzt etwas tut, und
             * "votes_close_at" erlaubt es, den verbleibenden Rest
             * anzuzeigen. Der Client soll den Zustand aus der Antwort
             * lesen und nicht aus einem fehlgeschlagenen Aufruf.
             *
             * Gerechnet wird hier nichts: die Frist steht in der Spalte,
             * serverseitig gesetzt, fuer alle Betrachter identisch. Ein
             * Client, der 48 Stunden selbst addiert, rechnet beim naechsten
             * Wert falsch.
             */
            'voting_open' => ! $this->votingClosed(),
            'votes_close_at' => $this->votes_close_at?->toAtomString(),

            'published_at' => $this->published_at?->toAtomString(),
            'edited_at' => $this->edited_at?->toAtomString(),

            /*
             * Die eigene Stimme, wenn ein Konto angemeldet ist.
             *
             * "my_vote" ist kein Personalisierungsmerkmal im Sinne von A1:
             * es aendert weder Reihenfolge noch Auswahl, sondern faerbt nur
             * den eigenen Pfeil. Ohne dieses Feld muesste der Client fuer
             * jeden Beitrag einen zweiten Aufruf machen.
             *
             * Fehlt der Wert (Gast), fehlt das Feld - nicht "null", damit
             * "nicht angemeldet" und "angemeldet, aber nicht abgestimmt"
             * unterscheidbar bleiben.
             *
             * Gesetzt wird es im Controller ueber VoteService::valuesFor(),
             * das alle Stimmen einer Liste in einer Abfrage holt. Hier
             * nachzuschlagen hiesse eine Abfrage je Beitrag.
             */
            'my_vote' => $this->when(
                $request->user() !== null,
                fn () => $this->getAttribute('my_vote'),
            ),
        ];
    }
}
