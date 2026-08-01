<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Kontrastberechnung nach WCAG 2.1.
 *
 * Eine eigene Klasse, damit sich die Rechnung testen laesst. Ein Kontrastwert,
 * der nur in einem Befehl steht, wird beim naechsten Farbwechsel stillschweigend
 * falsch - und Kontrast ist die eine Gestaltungsfrage, bei der Geschmack nicht
 * zaehlt.
 */
final class Contrast
{
    /** Mindestverhaeltnis fuer Text in normaler Groesse. */
    public const TEXT_MIN = 4.5;

    /**
     * Mindestverhaeltnis fuer Umrisse von Bedienelementen und
     * bedeutungstragende Linien. Text faellt nie unter TEXT_MIN, auch wenn
     * er gross gesetzt ist - die Skala aus A5 kennt keine Groesse, die die
     * Ausnahme fuer "large text" erreichen wuerde.
     */
    public const NON_TEXT_MIN = 3.0;

    /**
     * Verhaeltnis zwischen zwei Farben, immer >= 1.
     *
     * (L_hell + 0,05) / (L_dunkel + 0,05)
     */
    public static function ratio(string $a, string $b): float
    {
        $first = self::luminance($a);
        $second = self::luminance($b);

        $lighter = max($first, $second);
        $darker = min($first, $second);

        return round(($lighter + 0.05) / ($darker + 0.05), 2);
    }

    /**
     * Relative Leuchtdichte nach WCAG.
     *
     * Die Gammakorrektur ist der Grund, warum sich Kontrast nicht im Kopf
     * ueberschlagen laesst: zwei Farben mit demselben Helligkeitsabstand im
     * Hexwert koennen sehr unterschiedliche Verhaeltnisse ergeben.
     */
    public static function luminance(string $hex): float
    {
        [$r, $g, $b] = self::channels($hex);

        return 0.2126 * self::linearise($r)
            + 0.7152 * self::linearise($g)
            + 0.0722 * self::linearise($b);
    }

    /**
     * @return array{0: float, 1: float, 2: float} Kanaele von 0 bis 1
     */
    private static function channels(string $hex): array
    {
        $hex = ltrim(trim($hex), '#');

        // Kurzschreibweise auf sechs Stellen aufziehen.
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        if (preg_match('/^[0-9a-fA-F]{6}$/', $hex) !== 1) {
            throw new InvalidArgumentException("Kein Hexwert: {$hex}");
        }

        return [
            hexdec(substr($hex, 0, 2)) / 255,
            hexdec(substr($hex, 2, 2)) / 255,
            hexdec(substr($hex, 4, 2)) / 255,
        ];
    }

    private static function linearise(float $channel): float
    {
        return $channel <= 0.04045
            ? $channel / 12.92
            : (($channel + 0.055) / 1.055) ** 2.4;
    }
}
