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
     * Die Seite, die der Satz nennt - und deren Farbe er traegt.
     *
     * Nicht dasselbe wie state(): beim ausgeglichenen Stand gibt state()
     * "equal" zurueck, der Satz nennt dort aber weiterhin den
     * Widerspruchsanteil. Die Zeile faerbt sich nach dem Wort, das
     * tatsaechlich dasteht - eine Zeile, die "widerspruch" sagt und
     * schwarz ist, laesst offen, wofuer die Farbe steht.
     *
     * Null, solange niemand abgestimmt hat.
     */
    public static function namedSide(int $agree, int $dissent): ?string
    {
        $state = self::state($agree, $dissent);

        if ($state === null) {
            return null;
        }

        return $state === Vote::LIKE ? Vote::LIKE : Vote::DISLIKE;
    }

    /**
     * Der Balken als Satz.
     *
     * Zwei Anforderungen treffen sich hier in einem Text. Fuer eine
     * Sprachausgabe ist ein reiner CSS-Balken ein leeres Kaestchen; fuer eine
     * Suchmaschine oder ein Sprachmodell ebenso. Beide brauchen den Wert als
     * Sprache, und beide sollen dieselbe Zahl bekommen wie das Auge.
     *
     * Genannt wird die Seite, die vorn liegt - und nur, wenn eine vorn
     * liegt.
     *
     * Das war lange anders: der Satz nannte immer den Widerspruchsanteil,
     * weil der Balken Umstrittenheit misst und nicht Beliebtheit. Der Preis
     * dafuer war eine Zeile, die bei 11 Prozent Widerspruch mit dem Wort
     * "widerspruch" begann, obwohl vier Fuenftel zugestimmt hatten - und
     * seit die Zeile die Farbe des Stands traegt, stand ein blaues
     * "widerspruch" da. Zwei Signale in entgegengesetzte Richtungen.
     *
     * Entschieden am 2. August 2026, mit offenem Preis: die Prozentwerte
     * zweier Beitraege sind nicht mehr ohne Weiteres vergleichbar, weil sie
     * sich auf verschiedene Seiten beziehen koennen. Vergleichbar bleibt,
     * was die Sortierung traegt - der Umstritten-Wert aus
     * App\Support\Controversy - und die Einordnung aus label().
     *
     * Beim ausgeglichenen Stand bleibt es beim Widerspruchsanteil. Dort
     * liegt niemand vorn; eine Seite zu nennen behauptete einen Vorsprung
     * von hoechstens sechs Punkten als Ergebnis.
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

        [$anteil, $seite] = self::namedSide($agree, $dissent) === Vote::LIKE
            ? [$share, __('klatxt.vote.like')]
            : [100 - $share, __('klatxt.vote.dislike')];

        /*
         * Zwei Angaben, nicht mehr drei. Durchgehend klein, wie alles
         * Sichtbare bei klatxt; die Bausteine stehen in
         * lang/de/klatxt.php, damit der Satz an einer Stelle formuliert
         * wird und nicht an dreien.
         *
         * Die Einordnung ("stark umstritten" ... "weitgehend einmuetig")
         * steht seit dem 3. August 2026 nicht mehr in diesem Satz. Der
         * Grund ist die Position: die Zeile steht zwischen den beiden
         * Bewertungsknoepfen und hat dort nur die Breite, die diese uebrig
         * lassen - auf 430px brach die dreiteilige Fassung um und schob
         * den rechten Knopf in eine eigene Zeile.
         *
         * Verschwunden ist sie damit nicht: label() liefert sie
         * unveraendert, und der Widerspruchsbalken gibt sie fuer
         * Sprachausgabe und Antwortmaschinen ausgeblendet mit aus. Sie
         * bleibt die seitenunabhaengige Angabe - ein Prozentwert bezieht
         * sich mal auf die eine, mal auf die andere Seite, die Einordnung
         * nie.
         */
        return sprintf(
            '%d%% %s bei %s',
            round($anteil),
            $seite,
            trans_choice('klatxt.vote.ratings', $total, ['count' => $total]),
        );
    }
}
