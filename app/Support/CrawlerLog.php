<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Fasst das Bot-Log zusammen.
 *
 * F9 verlangt einen quartalsweisen Crawler-Audit. Ein Termin im Kalender
 * waere die halbe Sache: er sagt, wann jemand nachsehen soll, aber nicht,
 * worin. Diese Klasse liefert das Worin - und der Bericht kommt von selbst,
 * statt auf jemanden zu warten, der daran denkt.
 */
final class CrawlerLog
{
    /**
     * Ein Eintrag: [date] production.INFO: crawler {"crawler":...}
     */
    private const ZEILE = '/^\[(\d{4}-\d{2}-\d{2})[^\]]*\][^{]*(?<json>\{.*\})\s*$/';

    /**
     * @return array{gesamt:int, seit:?string, bis:?string, crawler:array<string, array{gesamt:int, bestaetigt:int, unbestaetigt:int, fehlseiten:int}>}
     */
    public static function summary(string $directory, int $tage = 90): array
    {
        $grenze = now()->subDays($tage)->toDateString();

        $crawler = [];
        $gesamt = 0;
        $seit = null;
        $bis = null;

        foreach (self::dateien($directory) as $pfad) {
            $datei = @fopen($pfad, 'rb');

            if ($datei === false) {
                continue;
            }

            while (($zeile = fgets($datei)) !== false) {
                if (preg_match(self::ZEILE, rtrim($zeile, "\r\n"), $treffer) !== 1) {
                    continue;
                }

                $tag = $treffer[1];

                if ($tag < $grenze) {
                    continue;
                }

                $daten = json_decode($treffer['json'], true);

                if (! is_array($daten) || ! isset($daten['crawler'])) {
                    continue;
                }

                $name = (string) $daten['crawler'];
                $bestaetigt = (bool) ($daten['bestaetigt'] ?? false);
                $status = (int) ($daten['status'] ?? 0);

                $crawler[$name] ??= ['gesamt' => 0, 'bestaetigt' => 0, 'unbestaetigt' => 0, 'fehlseiten' => 0];
                $crawler[$name]['gesamt']++;
                $crawler[$name][$bestaetigt ? 'bestaetigt' : 'unbestaetigt']++;

                if ($status >= 400) {
                    $crawler[$name]['fehlseiten']++;
                }

                $gesamt++;
                $seit = $seit === null ? $tag : min($seit, $tag);
                $bis = $bis === null ? $tag : max($bis, $tag);
            }

            fclose($datei);
        }

        // Haeufigstes zuerst - danach liest man so einen Bericht.
        uasort($crawler, fn (array $a, array $b): int => $b['gesamt'] <=> $a['gesamt']);

        return ['gesamt' => $gesamt, 'seit' => $seit, 'bis' => $bis, 'crawler' => $crawler];
    }

    /**
     * @return list<string>
     */
    private static function dateien(string $directory): array
    {
        $pfade = glob(rtrim($directory, '/').'/bots*.log');

        if ($pfade === false) {
            return [];
        }

        sort($pfade);

        return array_values(array_filter($pfade, 'is_file'));
    }
}
