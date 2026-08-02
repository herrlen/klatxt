<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Vote;

/**
 * Die Einordnung unter dem Widerspruchsbalken.
 *
 * Abgeleitet aus der Abweichung von 50 Prozent, nicht aus der Zahl der
 * Stimmen: 47 zu 53 ist stark umstritten, egal ob dahinter zehn oder
 * tausend Stimmen stehen. Wie viel Beteiligung dahintersteckt, sagt der
 * Umstritten-Wert (App\Support\Controversy), der die Sortierung traegt -
 * das hier ist die Beschriftung, nicht das Ranking.
 *
 * Die Schwellen stehen in docs/design-spec.md:
 *
 *   Abweichung von 50 %   Label
 *   <= 6 Punkte           stark umstritten   (farbig hervorgehoben)
 *   <= 15 Punkte          umstritten
 *   <= 28 Punkte          tendenz erkennbar
 *   darueber              weitgehend einmuetig
 *
 * Bewusst eine eigene Klasse und kein @if im Blade: Schwellenwerte, die im
 * Template stehen, lassen sich nicht testen und wandern beim naechsten
 * Umbau still mit.
 */
final class Contest
{
    /** Abweichung in Prozentpunkten von 50, ab der eine Stufe endet. */
    public const STRONGLY_CONTESTED = 6;

    public const CONTESTED = 15;

    public const LEANING = 28;

    /**
     * Prozentanteil der Zustimmung, gerundet. Ohne Stimmen gibt es keinen
     * Anteil - null statt einer erfundenen Null.
     */
    public static function agreeShare(int $agree, int $dissent): ?float
    {
        $total = $agree + $dissent;

        return $total === 0 ? null : round($agree / $total * 100, 2);
    }

    /** Abweichung von 50 Prozentpunkten, immer positiv. */
    public static function deviation(int $agree, int $dissent): ?float
    {
        $share = self::agreeShare($agree, $dissent);

        return $share === null ? null : abs($share - 50.0);
    }

    /**
     * Die Beschriftung. Null, solange niemand abgestimmt hat - dann steht
     * dort nichts, statt "weitgehend einmuetig" zu behaupten, wo es
     * schlicht keine Meinung gibt.
     */
    public static function label(int $agree, int $dissent): ?string
    {
        $deviation = self::deviation($agree, $dissent);

        if ($deviation === null) {
            return null;
        }

        return match (true) {
            $deviation <= self::STRONGLY_CONTESTED => 'stark umstritten',
            $deviation <= self::CONTESTED => 'umstritten',
            $deviation <= self::LEANING => 'tendenz erkennbar',
            default => 'weitgehend einmütig',
        };
    }

    /**
     * Nur die staerkste Stufe wird farbig hervorgehoben. Bekaeme jede Stufe
     * eine eigene Farbe, waere keine mehr auffaellig.
     */
    public static function isStronglyContested(int $agree, int $dissent): bool
    {
        $deviation = self::deviation($agree, $dissent);

        return $deviation !== null && $deviation <= self::STRONGLY_CONTESTED;
    }

    /**
     * Der Stand als einer von drei Werten: like, dislike oder equal.
     *
     * Das ist der dritte "Bewertungswert" - und er wird berechnet, nicht
     * abgegeben. Niemand stimmt "unentschieden": equal heisst, dass sich
     * Zustimmung und Widerspruch die Waage halten, und das ergibt sich aus
     * den beiden anderen.
     *
     * Die Grenze ist dieselbe wie fuer "stark umstritten" - sechs
     * Prozentpunkte um die Mitte. Ein zweiter Schwellenwert fuer denselben
     * Sachverhalt waere eine zweite Wahrheit.
     *
     * Null, solange niemand abgestimmt hat.
     */
    public static function state(int $agree, int $dissent): ?string
    {
        $share = self::agreeShare($agree, $dissent);

        if ($share === null) {
            return null;
        }

        return match (true) {
            abs($share - 50.0) <= self::STRONGLY_CONTESTED => Vote::EQUAL,
            $share > 50.0 => Vote::LIKE,
            default => Vote::DISLIKE,
        };
    }

    /**
     * Der Balken als Satz.
     *
     * Zwei Anforderungen treffen sich hier in einem Text. Fuer eine
     * Sprachausgabe ist ein reiner CSS-Balken ein leeres Kaestchen; fuer eine
     * Suchmaschine oder ein Sprachmodell ebenso. Beide brauchen den Wert als
     * Sprache, und beide sollen dieselbe Zahl bekommen wie das Auge.
     *
     * Formuliert aus der Sicht des Widerspruchs, nicht der Zustimmung: der
     * Balken misst Umstrittenheit, nicht Beliebtheit.
     *
     * Null, solange niemand abgestimmt hat - eine Null Prozent zu behaupten,
     * wo schlicht keine Meinung vorliegt, waere eine erfundene Zahl.
     */
    public static function statement(int $agree, int $dissent): ?string
    {
        $share = self::agreeShare($agree, $dissent);

        if ($share === null) {
            return null;
        }

        $total = $agree + $dissent;

        // Durchgehend klein, wie alles Sichtbare bei klatxt. Die Bausteine
        // stehen in lang/de/klatxt.php, damit der Satz an einer Stelle
        // formuliert wird und nicht an dreien.
        /*
         * Drei Angaben, durch Striche getrennt - nicht mehr als Satz mit
         * "bei" und Gedankenstrich. Der Grund ist die neue Position: die
         * Zeile steht jetzt zwischen den beiden Zahlen und hat dort die
         * Breite, die zwei Knoepfe uebrig lassen. Was kuerzer ist, bricht
         * seltener um.
         *
         * "stark umstritten" und nicht "starke umstritten": das Wort
         * beschreibt hier, wie umstritten etwas ist, und steht deshalb
         * ungebeugt.
         */
        return sprintf(
            '%d%% %s - %s - %s',
            round(100 - $share),
            __('klatxt.vote.dislike'),
            trans_choice('klatxt.vote.ratings', $total, ['count' => $total]),
            self::label($agree, $dissent),
        );
    }
}
