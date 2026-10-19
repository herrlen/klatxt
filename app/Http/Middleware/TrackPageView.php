<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Jobs\LogCrawlerVisit;
use App\Jobs\SendMatomoPageView;
use App\Support\AnalyticsOptOut;
use App\Support\CanonicalHost;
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
 * - Alles, was keine Navigation eines Browsers ist (seit Oktober 2026).
 *   Gezaehlt wird nur, wenn Sec-Fetch-Mode "navigate" und Sec-Fetch-Dest
 *   "document" lauten. Diese Kopfzeilen setzt der Browser selbst, Seiten-
 *   skripte koennen sie nicht veraendern; Chrome/Edge schicken sie seit
 *   Version 76, Firefox seit 90, Safari seit 16.4. Ein Monitor, ein
 *   Skript mit curl oder ein einfacher Scraper schickt sie nicht. Im
 *   Oktober 2026 kamen rund 99 Prozent der gezaehlten Aufrufe von genau so
 *   einem Client: "Chrome 112 auf Linux", alle 30 Sekunden "/", ohne
 *   Referrer - am User-Agent nicht zu erkennen, an den fehlenden
 *   Kopfzeilen schon. Der Preis: sehr alte Browser zaehlen nicht mehr.
 *   Vorabladen (Sec-Purpose: prefetch/prerender) zaehlt ebenfalls nicht -
 *   eine Seite, die vielleicht nie jemand ansieht, ist kein Aufruf.
 * - Fremde Hosts. Gezaehlt wird nur, was ueber den Host aus APP_URL kam.
 *   mittwalds p-dlpp78.project.space ist kein Ort, an dem jemand liest;
 *   CanonicalUrl leitet ihn ohnehin auf klatxt.de um.
 *
 * Das Crawler-Log oben bleibt davon unberuehrt: es greift vor diesen
 * Bedingungen und sieht auch die Aufrufe ohne Sec-Fetch-Kopfzeilen.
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
            && CanonicalHost::matches($request)
            && $this->browserNavigation($request)
            && ! $this->istBot((string) $request->userAgent());
    }

    /**
     * Hat ein Browser hier eine Seite aufgerufen?
     *
     * Gross- und Kleinschreibung zaehlen nicht: die Werte sind laut
     * Fetch Metadata klein, aber ein Proxy, der sie anfasst, soll keinen
     * echten Aufruf verschlucken.
     */
    private function browserNavigation(Request $request): bool
    {
        $modus = mb_strtolower(trim((string) $request->headers->get('Sec-Fetch-Mode')));
        $ziel = mb_strtolower(trim((string) $request->headers->get('Sec-Fetch-Dest')));

        if ($modus !== 'navigate' || $ziel !== 'document') {
            return false;
        }

        // Vorabladen. Chrome sagt es in Sec-Purpose, aeltere Fassungen in
        // Purpose; beide tragen "prefetch" (auch beim Prerendern).
        $zweck = mb_strtolower((string) $request->headers->get('Sec-Purpose', (string) $request->headers->get('Purpose')));

        return ! str_contains($zweck, 'prefetch');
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
     * Zwei von vier Bytes bei IPv4 (aus 198.51.100.42 wird 198.51.0.0), bei
     * IPv6 bleiben die ersten 48 Bit. Damit bleibt eine grobe Herkunft
     * erkennbar - etwa das Land - und sonst nichts.
     *
     * Bis Oktober 2026 waren es drei Bytes. Das war zu viel: Matomo hat aus
     * 94.0.0.0 ein Land geraten, und die Laenderstatistik war Unsinn. Bei
     * IPv6 vorher /64 - das ist das Netz eines einzelnen Anschlusses. /48
     * ist die uebliche Zuteilung an einen ganzen Standort und liegt damit
     * naeher an dem, was /16 bei IPv4 offenlegt.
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
            // Bitweise und nicht ueber die Gruppen der Textform: die ist
            // nach "::" verkuerzt, und das dritte Element waere dann nicht
            // die dritte Gruppe.
            $bits = (int) config('analytics.matomo.ipv6_prefix_bits');
            $roh = (string) inet_pton($ip);
            $gekuerzt = '';

            for ($i = 0; $i < 16; $i++) {
                $behalten = max(0, min(8, $bits - $i * 8));
                $maske = $behalten === 0 ? 0 : (0xFF << (8 - $behalten)) & 0xFF;
                $gekuerzt .= chr(ord($roh[$i]) & $maske);
            }

            return (string) inet_ntop($gekuerzt);
        }

        // Keine erkennbare Adresse - dann eben keine. Lieber ein Aufruf ohne
        // Herkunft als ein geratener Wert (E7).
        return null;
    }
}
