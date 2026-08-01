<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Bildung und Pruefung der Beitrags-Slugs.
 *
 * Beitraege liegen direkt hinter der Domain (/{slug}). Daraus folgen zwei
 * Dinge, die hier zusammengehoeren: die Umwandlung eines deutschen Titels in
 * reines ASCII - und die Pruefung gegen die Sperrliste der Systemrouten.
 *
 * Umlaute werden transliteriert (ae/oe/ue/ss), nicht prozentkodiert. Eine URL
 * mit %C3%BC darin laesst sich nicht vorlesen, nicht abtippen und in keiner
 * Mail sauber umbrechen.
 */
final class Slug
{
    /**
     * Bildet den Slug aus einem Titel. Ohne Eindeutigkeitspruefung - die
     * gehoert an die Datenbank, nicht in eine reine Funktion.
     */
    public static function fromTitle(string $title): string
    {
        // 'de' schaltet in Laravels Transliteration die deutschen Regeln frei:
        // ae statt a, ss statt s. Ohne den Sprachparameter wuerde aus
        // "Grüße" ein "gruse".
        $slug = Str::slug($title, '-', 'de', []);

        $slug = self::truncateAtWordBoundary($slug, self::maxLength());

        // Ein Titel aus lauter Satzzeichen ergibt keinen Slug. Statt einer
        // leeren URL ein neutrales Wort - die Eindeutigkeit haengt dann am
        // Zaehler-Suffix.
        return $slug === '' ? 'these' : $slug;
    }

    /**
     * Kuerzt an der letzten Wortgrenze innerhalb der Grenze. Mitten im Wort
     * abzuschneiden erzeugt Wortfragmente, die niemand wiedererkennt.
     */
    public static function truncateAtWordBoundary(string $slug, int $max): string
    {
        if (mb_strlen($slug) <= $max) {
            return trim($slug, '-');
        }

        $cut = mb_substr($slug, 0, $max);
        $lastSeparator = mb_strrpos($cut, '-');

        // Kein Trennstrich im erlaubten Bereich: dann bleibt nur der harte
        // Schnitt. Ein einzelnes Wort mit 80 Zeichen ist ohnehin ein Fall
        // fuer die Titelredaktion, nicht fuer die Slug-Logik.
        if ($lastSeparator !== false && $lastSeparator > 0) {
            $cut = mb_substr($cut, 0, $lastSeparator);
        }

        return trim($cut, '-');
    }

    /**
     * Kollidiert der Slug mit einer Systemroute?
     *
     * Weil Beitraege auf der Wurzelebene liegen, ist das kein Randfall: ein
     * Beitrag mit dem Titel "Impressum oder Irrtum" wuerde sonst die
     * Impressumsroute verdecken - oder umgekehrt nie erreichbar sein.
     */
    public static function isReserved(string $slug): bool
    {
        $reserved = array_map(
            static fn (string $entry): string => mb_strtolower($entry),
            (array) config('seo.slug.reserved', []),
        );

        return in_array(mb_strtolower($slug), $reserved, true);
    }

    public static function maxLength(): int
    {
        return (int) config('seo.slug.max_length', 80);
    }
}
