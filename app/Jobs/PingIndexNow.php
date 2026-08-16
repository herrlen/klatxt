<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Meldet eine neue Adresse an IndexNow.
 *
 * Warum ueberhaupt: der Bing-Index fliesst in die Suchergebnisse von ChatGPT
 * ein. Ein neuer Thread ist damit in Stunden auffindbar statt in Tagen - und
 * bei einer Plattform, deren einzige Wachstumskanaele Suche und Antwort-
 * maschinen sind (Teil F), ist das der Unterschied zwischen gelesen und
 * uebersehen.
 *
 * Nur bei einem neuen Beitrag, nie bei einem Kommentar. Ein Ping je Antwort
 * waere dieselbe Adresse dutzendfach - IndexNow wertet das als Missbrauch,
 * und der Thread stuende danach schlechter da als ohne.
 *
 * In der Queue und nicht im Antwortweg: das ist ein ausgehender Aufruf an
 * einen Dritten, und ein langsamer oder abgeschalteter Dienst darf das
 * Veroeffentlichen weder verzoegern noch scheitern lassen. Wer gerade auf
 * "veroeffentlichen" geklickt hat, wartet nicht auf Microsoft.
 *
 * Der Eintrag in docs/drittdienste.md gehoert dazu und ist nach A11 die
 * Voraussetzung dafuer, dass dieser Job ueberhaupt existieren darf.
 */
class PingIndexNow implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * Zweimal, dann Ruhe. Der Ping ist eine Beschleunigung, kein Zustand:
     * bleibt er aus, findet der Crawler die Seite ueber die Sitemap - nur
     * spaeter.
     */
    public int $tries = 2;

    public int $backoff = 60;

    public function __construct(private readonly string $url) {}

    public function handle(): void
    {
        $schluessel = (string) config('seo.indexnow.key');

        if (! (bool) config('seo.indexnow.enabled') || $schluessel === '') {
            return;
        }

        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            Log::warning('IndexNow uebersprungen: aus APP_URL laesst sich kein Host lesen.');

            return;
        }

        $antwort = Http::timeout(10)->post((string) config('seo.indexnow.endpoint'), [
            'host' => $host,
            'key' => $schluessel,

            // Der Ort der Schluesseldatei. Ohne ihn sucht der Dienst unter
            // /{key}.txt - genau dort liegt sie, aber die Angabe macht es
            // eindeutig und ueberlebt eine spaetere Routenaenderung.
            'keyLocation' => rtrim((string) config('app.url'), '/').'/'.$schluessel.'.txt',
            'urlList' => [$this->url],
        ]);

        if ($antwort->successful()) {
            return;
        }

        /*
         * Kein stiller Abbruch (E2), aber auch keine sichtbare Rueckmeldung:
         * es gibt niemanden, dem sie gaelte. Wer veroeffentlicht hat, ist
         * fertig; ob Bing schneller oder langsamer indexiert, ist nicht sein
         * Anliegen.
         *
         * Im Log steht die Adresse des Beitrags - die ist oeffentlich - und
         * der Statuscode. Kein Schluessel: er ist zwar nicht geheim im Sinne
         * eines Passworts, gehoert aber trotzdem nicht in eine Datei, die
         * per Mail als Fehlerbericht herausgeht.
         */
        Log::warning('IndexNow hat den Ping abgelehnt.', [
            'status' => $antwort->status(),
            'url' => $this->url,
        ]);
    }
}
