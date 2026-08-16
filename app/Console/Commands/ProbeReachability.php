<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Fragt die eigene Seite von aussen ab - ueber ihren oeffentlichen Namen.
 *
 * Der Umweg ist der Zweck. Ein `php artisan` beweist nur, dass PHP laeuft;
 * dieser Aufruf geht ueber DNS, TLS, den Webserver und PHP-FPM und faellt
 * daher auch dann auf, wenn nur eines davon steht. Genau diese Faelle
 * schreiben nichts ins Log: ein toter FPM-Pool protokolliert nicht, dass er
 * tot ist.
 *
 * Was das NICHT kann, und das gehoert dazu: steht die Maschine ganz still,
 * laeuft auch dieser Auftrag nicht, und niemand merkt etwas. Dafuer braucht
 * es eine Sonde ausserhalb - die steht in docs/go-live.md als offener Punkt
 * mit Anleitung. Diese hier deckt den haeufigeren Fall ab: Maschine lebt,
 * Anwendung nicht.
 *
 * Der Alarmweg ist schon da. Ein Fehlschlag geht als Log::error ins
 * Anwendungslog, und klatxt:fehlerbericht traegt ihn binnen 15 Minuten per
 * Mail hinaus. Ein zweiter Weg waere ein zweiter, der ausfallen kann.
 */
class ProbeReachability extends Command
{
    protected $signature = 'klatxt:erreichbarkeit
        {--pfad=/up : Der abgefragte Pfad}';

    protected $description = 'Ruft die eigene Seite ueber ihren oeffentlichen Namen ab';

    public function handle(): int
    {
        $adresse = rtrim((string) config('app.url'), '/').$this->option('pfad');

        if (! str_starts_with($adresse, 'https://')) {
            // Lokal zeigt APP_URL auf http://localhost - eine Sonde darauf
            // beweist nichts und schlaegt nur Laerm.
            $this->line("uebersprungen: {$adresse} ist keine oeffentliche adresse.");

            return self::SUCCESS;
        }

        try {
            $antwort = Http::timeout(10)
                // "monitor" steht in der Bot-Liste von TrackPageView. Ohne
                // das zaehlte die eigene Sonde alle fuenf Minuten als
                // Leserin - 288 erfundene Aufrufe am Tag.
                ->withUserAgent('klatxt-uptime-monitor')
                ->get($adresse);
        } catch (Throwable $fehler) {
            return $this->melden($adresse, $fehler->getMessage());
        }

        if (! $antwort->successful()) {
            return $this->melden($adresse, 'Status '.$antwort->status());
        }

        $this->line("erreichbar: {$adresse} ({$antwort->status()})");

        return self::SUCCESS;
    }

    private function melden(string $adresse, string $grund): int
    {
        // Kein stiller Abbruch (E2), und der Eintrag ist zugleich der Alarm:
        // der Fehlerbericht liest genau diese Stufe.
        Log::error('klatxt ist ueber die eigene Adresse nicht erreichbar.', [
            'adresse' => $adresse,
            'grund' => $grund,
        ]);

        $this->error("nicht erreichbar: {$adresse} - {$grund}");

        return self::FAILURE;
    }
}
