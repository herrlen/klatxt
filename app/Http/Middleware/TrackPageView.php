<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Jobs\LogCrawlerVisit;
use App\Jobs\SendMatomoPageView;
use App\Support\AnalyticsOptOut;
use App\Support\Crawler;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reiht je Seitenaufruf einen Tracking-Job ein.
 *
 * Terminierbar, nicht im Antwortweg: `terminate` laeuft, nachdem die Antwort
 * das Haus verlassen hat. Selbst das Einreihen in die Queue soll die
 * Auslieferung nicht anfassen - und der Job selbst laeuft ohnehin erst im
 * Worker.
 *
 * Was hier NICHT getrackt wird, und warum:
 *
 * - Widerspruch gesetzt. Der Weg dazu steht unter /einstellungen.
 * - Do-Not-Track im Kopf der Anfrage. Ein Signal, das man auswerten kann,
 *   aber ignoriert, ist schlimmer als keines.
 * - Alles ausser GET. Ein POST ist eine Handlung, kein Seitenaufruf; ihn
 *   mitzuzaehlen verdoppelt jede Bewertung.
 * - Antworten, die kein HTML sind. Sitemap, robots.txt und der Datenexport
 *   sind keine gelesenen Seiten.
 * - Statuscodes ausser 2xx. Ein 404 ist kein Besuch, eine Weiterleitung
 *   auch nicht - sonst zaehlt jede Slug-Korrektur doppelt.
 * - Bots. F8 verlangt, sie getrennt auszuwerten; im Nutzer-Reporting haben
 *   sie nichts verloren. Die getrennte Auswertung laeuft ueber die
 *   Server-Logfiles (F9) und nicht ueber Matomo.
 */
class TrackPageView
{
    /**
     * Grobe Erkennung. Sie muss nicht vollstaendig sein - Matomo filtert
     * selbst noch einmal. Sie muss nur verhindern, dass die offensichtlichen
     * Faelle als Lesende gezaehlt werden.
     */
    private const BOT_MUSTER = [
        'bot', 'crawler', 'spider', 'slurp', 'crawl', 'archiver',
        'facebookexternalhit', 'preview', 'monitor', 'curl', 'wget',
        'python-requests', 'headlesschrome', 'lighthouse',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        /*
         * Crawler zuerst und unabhaengig von der Reichweitenmessung: sie
         * gehoeren nicht in den Nutzerbericht (F8), aber sehr wohl in ein
         * eigenes Log. Steht vor jeder anderen Bedingung, weil die
         * Auswertung gerade auch die Faelle braucht, die kein 200 waren -
         * ein Crawler, der reihenweise 404 bekommt, ist der interessante.
         */
        if (Crawler::claimed((string) $request->userAgent()) !== null) {
            LogCrawlerVisit::dispatch(
                (string) $request->ip(),
                (string) $request->userAgent(),
                $request->path(),
                $response->getStatusCode(),
            );
        }

        if (! $this->trackbar($request, $response)) {
            return;
        }

        SendMatomoPageView::dispatch(
            /*
             * Ohne Query-String. Das ist keine Sparsamkeit, sondern eine
             * Notwendigkeit: an /suche haengt der Suchbegriff im Parameter q,
             * und der ist Nutzertext - unveroeffentlicht noch dazu. Ihn an
             * ein Analysewerkzeug zu schicken hebt genau die Entscheidung
             * auf, die im Suchformular steht ("haelt die Suchbegriffe aus
             * den Serverlogs heraus").
             *
             * Die uebrigen Parameter fehlen dabei auch, und das passt: sort
             * und seite erzeugen laut F1 keine eigene Seite, sondern
             * dieselbe Liste in anderer Reihenfolge. Ihr Canonical zeigt
             * ohnehin auf die parameterlose Form.
             */
            url: $request->url(),
            title: $this->titel($request),
            referrer: $this->eigenerReferrer($request) ? null : $request->headers->get('referer'),
            maskedIp: $this->maskieren((string) $request->ip()),
            userAgent: (string) $request->userAgent(),
            language: (string) $request->getPreferredLanguage(['de', 'en']),
        );
    }

    private function trackbar(Request $request, Response $response): bool
    {
        return AnalyticsOptOut::measurementConfigured()
            && ! AnalyticsOptOut::active($request)
            && $request->headers->get('DNT') !== '1'
            && $request->isMethod('GET')
            && $response->isSuccessful()
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            && ! $this->istBot((string) $request->userAgent());
    }

    private function istBot(string $userAgent): bool
    {
        $klein = mb_strtolower($userAgent);

        if ($klein === '') {
            return true;
        }

        foreach (self::BOT_MUSTER as $muster) {
            if (str_contains($klein, $muster)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Der Seitenname fuer den Bericht.
     *
     * Ausdruecklich NICHT der Beitragstitel: der ist Nutzertext, und
     * Nutzertext gehoert nicht in ein Analysewerkzeug - auch nicht in ein
     * eigenes. Uebertragen wird der Pfad, der ohnehin in der Adresszeile
     * steht. Aus "/eine-these" wird "beitrag/eine-these", damit die Berichte
     * nach Bereichen gruppieren koennen, ohne dass ein Wort aus dem Beitrag
     * mitgeht.
     */
    private function titel(Request $request): string
    {
        $name = $request->route()?->getName();

        return match (true) {
            $name === null => 'sonstiges',
            $name === 'posts.show' => 'beitrag/'.$request->route('post'),
            $name === 'topics.show' => 'thema/'.$request->route('topic'),
            $name === 'profiles.show' => 'profil',
            str_starts_with($name, 'legal.') => 'rechtstext/'.substr($name, 6),
            default => $name,
        };
    }

    /** Ein Verweis von der eigenen Domain ist kein Verweis. */
    private function eigenerReferrer(Request $request): bool
    {
        $referrer = $request->headers->get('referer');

        return $referrer !== null
            && str_starts_with($referrer, (string) config('app.url'));
    }

    /**
     * Kuerzt die IP, bevor sie irgendwohin geht.
     *
     * Drei von vier Bytes bei IPv4, entsprechend viel bei IPv6. Damit bleibt
     * eine grobe Herkunft erkennbar und sonst nichts - genau die Genauigkeit,
     * die eine Reichweitenmessung braucht.
     *
     * Nicht ueber IpHash: der erzeugt ein Pseudonym fuer die
     * Missbrauchserkennung. Matomo braucht etwas, das wie eine Adresse
     * aussieht, sonst verwirft es den Wert.
     */
    private function maskieren(string $ip): ?string
    {
        $bytes = (int) config('analytics.matomo.ip_mask_bytes');

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $teile = explode('.', $ip);

            for ($i = 4 - $bytes; $i < 4; $i++) {
                $teile[$i] = '0';
            }

            return implode('.', $teile);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            // Die ersten vier Gruppen reichen fuer die Herkunft; der Rest
            // identifiziert den Anschluss.
            $gruppen = explode(':', (string) inet_ntop((string) inet_pton($ip)));

            return implode(':', array_slice($gruppen, 0, 4)).'::';
        }

        // Keine erkennbare Adresse - dann eben keine. Lieber ein Aufruf ohne
        // Herkunft als ein geratener Wert (E7).
        return null;
    }
}
