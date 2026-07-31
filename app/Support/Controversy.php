<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Der Umstritten-Wert.
 *
 * klatxt sortiert standardmaessig nach Reibung, nicht nach Zustimmung. Ein
 * Beitrag ist umstritten, wenn viele Stimmen abgegeben wurden UND sich
 * Zustimmung und Widerspruch die Waage halten.
 *
 *   100 zu 100  -> hoch      (viel Beteiligung, maximal gespalten)
 *   100 zu   0  -> null      (einhellig, egal wie laut)
 *     3 zu   3  -> niedrig   (gespalten, aber kaum Beteiligung)
 */
final class Controversy
{
    public static function score(int $agree, int $dissent): float
    {
        $total = $agree + $dissent;

        if ($total === 0) {
            return 0.0;
        }

        $weaker = min($agree, $dissent);
        $stronger = max($agree, $dissent);

        // Einhellige Beitraege sind nie umstritten, unabhaengig von der Menge.
        if ($weaker === 0) {
            return 0.0;
        }

        $balance = $weaker / $stronger;

        return round($total * $balance, 4);
    }
}
