<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Sammelt Fehlereintraege aus den Logdateien seit dem letzten Blick.
 *
 * Der Incident-Response-Plan fuehrt das Log als eine der drei Quellen auf,
 * aus denen ueberhaupt Kenntnis von einem Vorfall entsteht - mit der
 * Einschraenkung "niemand sieht hinein, solange niemand hineinsieht". Diese
 * Klasse loest genau diese Einschraenkung auf: sie macht aus einer Bringschuld
 * des Betreibers eine Holschuld des Systems.
 *
 * Gelesen wird ueber Byte-Positionen, nicht ueber Zeitstempel. Ein Zeitstempel
 * im Log ist sekundengenau; zwei Fehler in derselben Sekunde waeren an der
 * Grenze zwischen zwei Laeufen entweder doppelt gemeldet oder verloren. Eine
 * Byte-Position kennt diese Grenze nicht.
 */
final class ErrorLog
{
    /**
     * Stufen, die einen Bericht ausloesen.
     *
     * Unterhalb von 'error' nicht: eine 'warning' ist im Betrieb Normalfall -
     * abgewiesene Anmeldeversuche, abgelaufene Formulare, ein Bot auf einer
     * Adresse, die es nicht gibt. Ein Bericht, der taeglich kommt, wird nach
     * einer Woche nicht mehr geoeffnet, und dann faellt auch der eine Eintrag
     * nicht mehr auf, auf den es ankommt.
     */
    public const LEVELS = ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'];

    /** Laenge, auf die eine Meldung im Bericht gekuerzt wird. */
    public const MESSAGE_LIMIT = 200;

    /**
     * Anfang eines Logeintrags: [2026-08-16 10:00:00] production.ERROR: text
     *
     * Fortsetzungszeilen eines Stacktrace passen absichtlich nicht darauf.
     * Sie gehoeren nicht in eine Mail - der Bericht sagt, dass und was
     * passiert ist, das Log sagt, wo.
     */
    private const ENTRY = '/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})[^\]]*\]\s+[^\s.]+\.([A-Z]+):\s*(.*)$/';

    /**
     * Liest alles, was seit den uebergebenen Positionen dazugekommen ist.
     *
     * @param  array<string,int>  $offsets  Dateiname => zuletzt gelesene Byte-Position
     * @return array{total:int,distinct:int,groups:list<array{level:string,message:string,count:int,first:string,last:string}>,offsets:array<string,int>}
     */
    public static function scan(string $directory, array $offsets, int $maxGroups = 20): array
    {
        $gefunden = [];
        $gesamt = 0;
        $neu = [];

        foreach (self::files($directory) as $pfad) {
            $name = basename($pfad);
            $groesse = @filesize($pfad);

            if ($groesse === false) {
                continue;
            }

            $start = $offsets[$name] ?? 0;

            // Eine gekuerzte Datei faengt von vorn an. Das passiert beim
            // Rotieren und beim Leeren von Hand; ohne diese Zeile wuerde ab
            // da nie wieder etwas gelesen.
            if ($start > $groesse) {
                $start = 0;
            }

            $neu[$name] = $start;

            if ($start === $groesse) {
                continue;
            }

            $datei = @fopen($pfad, 'rb');

            if ($datei === false) {
                continue;
            }

            fseek($datei, $start);
            $position = $start;

            while (($zeile = fgets($datei)) !== false) {
                // Eine Zeile ohne Zeilenumbruch am Ende wird gerade
                // geschrieben. Sie bleibt liegen und wird beim naechsten Lauf
                // vollstaendig gelesen, statt hier halbiert anzukommen.
                if (! str_ends_with($zeile, "\n")) {
                    break;
                }

                $position += strlen($zeile);

                if (preg_match(self::ENTRY, rtrim($zeile, "\r\n"), $treffer) !== 1) {
                    continue;
                }

                [, $zeitpunkt, $stufe, $meldung] = $treffer;

                if (! in_array($stufe, self::LEVELS, true)) {
                    continue;
                }

                $gesamt++;

                $kurz = self::shorten($meldung);
                $schluessel = $stufe.'|'.$kurz;

                if (! isset($gefunden[$schluessel])) {
                    $gefunden[$schluessel] = [
                        'level' => $stufe,
                        'message' => $kurz,
                        'count' => 0,
                        'first' => $zeitpunkt,
                        'last' => $zeitpunkt,
                    ];
                }

                $gefunden[$schluessel]['count']++;
                $gefunden[$schluessel]['last'] = $zeitpunkt;
            }

            fclose($datei);

            $neu[$name] = $position;
        }

        // Haeufigstes zuerst: bei einem Ausfall stehen hundert gleiche
        // Eintraege neben einem einzelnen, und der haeufige ist die Ursache.
        $gruppen = array_values($gefunden);
        usort($gruppen, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        return [
            'total' => $gesamt,
            'distinct' => count($gruppen),
            'groups' => array_slice($gruppen, 0, $maxGroups),
            'offsets' => $neu,
        ];
    }

    /**
     * Die aktuellen Dateienden, ohne etwas zu lesen.
     *
     * Der Startpunkt beim allerersten Lauf: was vor dem Einschalten im Log
     * stand, ist Vergangenheit und keine Meldung wert.
     *
     * @return array<string,int>
     */
    public static function positions(string $directory): array
    {
        $positionen = [];

        foreach (self::files($directory) as $pfad) {
            $groesse = @filesize($pfad);
            $positionen[basename($pfad)] = $groesse === false ? 0 : $groesse;
        }

        return $positionen;
    }

    /**
     * Alle Logdateien, in stabiler Reihenfolge.
     *
     * Deckt 'single' (laravel.log) und 'daily' (laravel-2026-08-16.log) ab -
     * die Produktion steht seit dem 10. August auf 'daily', lokal laeuft
     * weiterhin beides.
     *
     * @return list<string>
     */
    public static function files(string $directory): array
    {
        $pfade = glob(rtrim($directory, '/').'/laravel*.log');

        if ($pfade === false) {
            return [];
        }

        sort($pfade);

        return array_values(array_filter($pfade, 'is_file'));
    }

    /**
     * Kuerzt eine Meldung auf das, was in eine Mail gehoert.
     */
    private static function shorten(string $message): string
    {
        // Hinter der Meldung haengt Laravel den Kontext als JSON an, und darin
        // steht der ganze Stacktrace. Der gehoert nicht in eine Mail: er ist
        // lang, er ist im Log nachlesbar, und je weniger davon das Haus
        // verlaesst, desto weniger kann darin stehen, was dort nicht hingehoert.
        $position = strpos($message, ' {"');

        if ($position !== false) {
            $message = substr($message, 0, $position);
        }

        $message = trim($message);

        if (mb_strlen($message) > self::MESSAGE_LIMIT) {
            $message = mb_substr($message, 0, self::MESSAGE_LIMIT).' …';
        }

        return $message;
    }
}
