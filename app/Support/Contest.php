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

        return sprintf(
            '%d %% Widerspruch bei %d %s',
            round(100 - $share),
            $total,
            $total === 1 ? 'Bewertung' : 'Bewertungen',
        );
    }

    /**
     * Der Text fuer aria-label. Nennt beide Anteile in Prozent, wie in der
     * Spezifikation verlangt - eine Sprachausgabe kann einen Balken sonst
     * nur als "Bild" ansagen.
     */
    public static function ariaLabel(int $agree, int $dissent): string
    {
        $share = self::agreeShare($agree, $dissent);

        if ($share === null) {
            return 'Noch keine Stimmen';
        }

        $total = $agree + $dissent;

        // Der Anteil allein sagt nichts ueber das Gewicht: 100 Prozent
        // Zustimmung bei einer Stimme klingt vorgelesen wie ein Ergebnis.
        // Deshalb steht die Zahl der Bewertungen mit im Label.
        return sprintf(
            '%d Prozent Zustimmung, %d Prozent Widerspruch bei %d %s - %s',
            round($share),
            round(100 - $share),
            $total,
            $total === 1 ? 'Bewertung' : 'Bewertungen',
            self::label($agree, $dissent),
        );
    }
}
