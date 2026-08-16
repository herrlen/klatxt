<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Support\Crawler;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Schreibt den Besuch eines Crawlers in ein eigenes Log.
 *
 * F8 verlangt Bot-Traffic getrennt auszuwerten, und F9 macht daraus einen
 * wiederkehrenden Termin: welche Antwortmaschine holt sich welche Seite, und
 * wie oft. Ohne getrenntes Log ist das eine Suche im Anwendungslog, die
 * niemand macht.
 *
 * In der Queue, weil die Pruefung zwei DNS-Abfragen kostet. Im Anfrageweg
 * waere das ein Netzwerkgang, bevor die Antwort das Haus verlaesst - fuer
 * eine Zeile in einer Datei.
 *
 * Protokolliert wird der gepruefte Name, ob die Pruefung bestanden wurde,
 * der Pfad und der Statuscode. **Keine IP-Adresse** - sie wird fuer die
 * Auswertung nicht gebraucht, und A11 laesst sie nur gehasht zu. Kein
 * User-Agent im Klartext: die Zeichenkette identifiziert bei seltenen
 * Kombinationen mehr, als hier noetig ist.
 */
class LogCrawlerVisit implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** Einmal. Ein verlorener Logeintrag ist kein verlorener Vorgang. */
    public int $tries = 1;

    public function __construct(
        private readonly string $ip,
        private readonly string $userAgent,
        private readonly string $pfad,
        private readonly int $status,
    ) {}

    public function handle(): void
    {
        $name = Crawler::claimed($this->userAgent);

        if ($name === null) {
            return;
        }

        $bestaetigt = Crawler::verify($this->ip, $name);

        Log::channel('bots')->info('crawler', [
            'crawler' => $name,

            // Der eigentliche Wert dieses Logs. Faellt hier haeufig false,
            // gibt sich jemand als Suchmaschine aus - und dann ist die Frage
            // nicht mehr, wie oft indexiert wird, sondern wer da anfragt.
            'bestaetigt' => $bestaetigt,

            'pfad' => $this->pfad,
            'status' => $this->status,
        ]);
    }
}
