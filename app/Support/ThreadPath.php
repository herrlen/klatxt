<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Uebersetzt zwischen dem sortierbaren Pfad und der sichtbaren Position.
 *
 * Gespeichert:  0001.0001.0002.0001
 * Angezeigt:    1.1.2.1
 *
 * Die Nullfuellung existiert nur, damit die Datenbank korrekt sortiert -
 * ohne sie stuende 1.10 vor 1.9.
 */
final class ThreadPath
{
    /** Stellen pro Segment. Vier erlauben 9999 Geschwister je Ebene. */
    public const SEGMENT_WIDTH = 4;

    /** Baut ein Segment fuer die uebergebene laufende Nummer. */
    public static function segment(int $ordinal): string
    {
        return str_pad((string) $ordinal, self::SEGMENT_WIDTH, '0', STR_PAD_LEFT);
    }

    /** Haengt ein Segment an einen bestehenden Pfad an. */
    public static function append(?string $parentPath, int $ordinal): string
    {
        $segment = self::segment($ordinal);

        return $parentPath === null || $parentPath === ''
            ? $segment
            : $parentPath.'.'.$segment;
    }

    /** Macht aus 0001.0001.0002 die sichtbare Position 1.1.2. */
    public static function toPosition(string $path): string
    {
        $segments = array_map(
            static fn (string $segment): string => (string) (int) $segment,
            explode('.', $path)
        );

        return implode('.', $segments);
    }

    /** Verschachtelungstiefe eines Pfads. */
    public static function depth(string $path): int
    {
        return substr_count($path, '.') + 1;
    }
}
