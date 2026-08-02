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
use Throwable;

/**
 * Meldet einen Seitenaufruf an die eigene Matomo-Instanz.
 *
 * In der Queue und nicht im Antwortweg. Das ist die eine Eigenschaft, an der
 * hier alles haengt: ein langsames oder nicht erreichbares Matomo darf die
 * Auslieferung von klatxt weder verzoegern noch zum Fehler machen. Der
 * Worker laeuft ohnehin jede Minute (bin/queue.sh).
 *
 * E2 verlangt: kein stiller Abbruch. Ein fehlgeschlagener Tracking-Aufruf
 * bekommt deshalb einen Logeintrag - aber keine sichtbare Rueckmeldung, denn
 * es gibt niemanden, dem sie gaelte. Wer die Seite gelesen hat, ist laengst
 * weiter, und die Messung ist nicht sein Anliegen. Die sichtbare
 * Rueckmeldung waere hier eine Stoerung ohne Adressaten.
 *
 * Im Log steht keine IP und kein User-Agent (A11) - nur dass es
 * fehlgeschlagen ist und woran.
 */
class SendMatomoPageView implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * Dreimal, dann Ruhe. Ein Zaehlwert ist es nicht wert, eine Queue zu
     * blockieren - und wenn Matomo laenger weg ist, fehlen ohnehin mehr
     * Aufrufe als dieser eine.
     */
    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        private readonly string $url,
        private readonly string $title,
        private readonly ?string $referrer,
        private readonly ?string $maskedIp,
        private readonly string $userAgent,
        private readonly string $language,
    ) {}

    public function handle(): void
    {
        $basis = rtrim((string) config('analytics.matomo.url'), '/');

        if ($basis === '') {
            return;
        }

        /*
         * Die Parameter der Tracking-API.
         *
         * Was hier bewusst fehlt:
         *   uid          - keine Nutzer-ID, keine Verknuepfung mit Konten
         *   _id          - kein selbst vergebener Besucherschluessel
         *   dimension*   - keine Custom Dimensions, also auch keine
         *                  Gelegenheit, Nutzertext hineinzureichen
         *   e_c/e_a/e_n  - keine Events
         *
         * send_image=0 laesst Matomo mit 204 antworten statt mit einem
         * GIF - wir brauchen kein Bild, wir brauchen die Zaehlung.
         */
        $parameter = array_filter([
            'idsite' => (string) config('analytics.matomo.site_id'),
            'rec' => '1',
            'apiv' => '1',
            'send_image' => '0',
            'url' => $this->url,
            'action_name' => $this->title,
            'urlref' => $this->referrer,
            'ua' => $this->userAgent,
            'lang' => $this->language,
            'cip' => $this->maskedIp,
            'token_auth' => (string) config('analytics.matomo.token_auth'),
        ], fn (?string $wert): bool => $wert !== null && $wert !== '');

        try {
            $antwort = Http::timeout((int) config('analytics.matomo.timeout'))
                ->asForm()
                ->post($basis.'/matomo.php', $parameter);

            if ($antwort->failed()) {
                Log::warning('Matomo hat den Seitenaufruf abgewiesen.', [
                    'status' => $antwort->status(),
                ]);
            }
        } catch (Throwable $fehler) {
            /*
             * Nicht erneut werfen, wenn der letzte Versuch scheitert: ein
             * fehlgeschlagener Zaehlwert ist kein Vorgang, der in der
             * failed_jobs-Tabelle Platz braucht.
             *
             * Nur die Klasse und die Meldung ins Log - die Meldung eines
             * Verbindungsfehlers enthaelt den Hostnamen von Matomo, nie
             * Daten der lesenden Person.
             */
            Log::warning('Matomo war nicht erreichbar.', [
                'fehler' => $fehler::class,
                'meldung' => $fehler->getMessage(),
            ]);
        }
    }
}
