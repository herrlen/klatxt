<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Notifications\CrawlerReportMail;
use App\Support\CrawlerLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Der quartalsweise Crawler-Audit aus F9.
 *
 * Die Frage dahinter ist nicht "wie oft werden wir gecrawlt", sondern: holt
 * sich jede Antwortmaschine, auf die es ankommt, ueberhaupt noch die Seiten?
 * Verschwindet klatxt aus den KI-Antworten, faellt das sonst erst auf, wenn
 * der Zulauf ausbleibt - und dann ist es Monate her.
 *
 * Zwei Spalten tragen den Bericht:
 *
 * - **unbestaetigt**: der User-Agent behauptet einen Crawler, die
 *   Rueckwaertsaufloesung widerspricht. Steht hier eine grosse Zahl, ist die
 *   Frage nicht mehr, wie oft indexiert wird, sondern wer da anfragt.
 * - **fehlseiten**: ein Crawler, der reihenweise 404 oder 410 bekommt,
 *   arbeitet eine Liste ab, die nicht mehr stimmt.
 */
class CrawlerReport extends Command
{
    protected $signature = 'klatxt:crawler-bericht
        {--tage=90 : Betrachteter Zeitraum}
        {--mail : Zusaetzlich an den Betreiber schicken}';

    protected $description = 'Fasst zusammen, welche Crawler die Seite geholt haben';

    public function handle(): int
    {
        $tage = max(1, (int) $this->option('tage'));
        $bericht = CrawlerLog::summary(storage_path('logs'), $tage);

        if ($bericht['gesamt'] === 0) {
            /*
             * Kein stiller Abbruch: dass gar kein Crawler vorbeikam, ist
             * kein leeres Ergebnis, sondern der auffaelligste Befund, den
             * dieser Bericht haben kann. Eine Plattform ohne klickbare Links
             * lebt von genau diesen Besuchen.
             */
            $this->warn("keine crawler-besuche in den letzten {$tage} tagen. das ist kein gutes zeichen.");

            if ($this->option('mail')) {
                $this->verschicken($bericht, $tage);
            }

            return self::SUCCESS;
        }

        $this->line("{$bericht['gesamt']} besuche, {$bericht['seit']} bis {$bericht['bis']}.");

        $this->table(
            ['Crawler', 'Besuche', 'bestaetigt', 'unbestaetigt', 'Fehlseiten'],
            array_map(
                fn (string $name, array $z): array => [
                    $name, $z['gesamt'], $z['bestaetigt'], $z['unbestaetigt'], $z['fehlseiten'],
                ],
                array_keys($bericht['crawler']),
                $bericht['crawler'],
            ),
        );

        foreach ((array) config('seo.crawlers') as $name => $angaben) {
            if (! isset($bericht['crawler'][$name])) {
                $this->warn("{$name} war in diesem Zeitraum nicht da.");
            }
        }

        if ($this->option('mail')) {
            $this->verschicken($bericht, $tage);
        }

        return self::SUCCESS;
    }

    /**
     * @param  array{gesamt:int, seit:?string, bis:?string, crawler:array<string, array{gesamt:int, bestaetigt:int, unbestaetigt:int, fehlseiten:int}>}  $bericht
     */
    private function verschicken(array $bericht, int $tage): void
    {
        $empfaenger = (string) (config('klatxt.monitoring.error_report.to')
            ?: config('klatxt.legal.operator.email'));

        if ($empfaenger === '') {
            $this->error('Abbruch: kein Empfaenger fuer den Bericht konfiguriert.');

            return;
        }

        Notification::route('mail', $empfaenger)->notify(new CrawlerReportMail($bericht, $tage));

        $this->line('bericht verschickt.');
    }
}
