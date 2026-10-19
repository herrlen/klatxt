<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\CanonicalHost;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Eine Adresse je Seite.
 *
 * Es gibt genau eine kanonische Form: kleingeschrieben, ohne abschliessenden
 * Schraegstrich, ohne www - und seit Oktober 2026 auf dem Host aus APP_URL.
 * Fremde Hosts wie mittwalds p-dlpp78.project.space werden mit umgeleitet,
 * ausser auf den Pfaden in seo.canonical_host.except. Alles andere wird per
 * 301 zusammengefuehrt statt per Canonical-Angabe geduldet - ein Canonical
 * ist ein Hinweis, eine Weiterleitung ist eine Tatsache.
 *
 * Das ist bei klatxt kein Feinschliff: weil Beitraege direkt hinter der Domain
 * liegen, ist /Warum-Wir-Streiten eine plausible Falschschreibung einer real
 * existierenden URL. Ohne diese Zusammenfuehrung entstuenden aus einer These
 * mehrere Dokumente.
 */
class CanonicalUrl
{
    public function handle(Request $request, Closure $next): Response
    {
        // Nur lesende Anfragen. Ein 301 auf ein POST verwandelt es in ein GET
        // und verschluckt dabei das Formular.
        if (! $request->isMethodCacheable()) {
            return $next($request);
        }

        /*
         * Die API bleibt aussen vor (A9).
         *
         * Diese Middleware loest ein SEO-Problem: mehrere Adressen fuer
         * dasselbe Dokument. Die API liefert keine Dokumente - ihre Pfade
         * stehen in keiner Sitemap, werden nicht indexiert, und niemand
         * tippt sie falsch ab.
         *
         * Sie wuerde dort aber Schaden anrichten: ein 301 traegt einen
         * HTML-Rumpf und keinen der vereinbarten Fehlerkoerper. Ein Client,
         * der Weiterleitungen nicht selbst verfolgt, saehe eine Antwort, die
         * der Vertrag nicht kennt - und einer, der sie verfolgt, verlaengert
         * jeden Aufruf um eine Runde.
         */
        if ($request->is('api/*')) {
            return $next($request);
        }

        $pfad = $request->getPathInfo();
        $ziel = $this->canonicalPath($pfad);
        $host = $request->getHost();
        $fremderHost = $this->fremderHost($request);

        if ($ziel === $pfad && ! $fremderHost && ! str_starts_with($host, 'www.')) {
            return $next($request);
        }

        /*
         * Host und Pfad in einem Schritt. Zwei Weiterleitungen hintereinander
         * (erst der Host, dann der Schraegstrich) kosten einen Umlauf mehr,
         * und Crawler folgen Ketten nur begrenzt weit.
         */
        if ($fremderHost) {
            $url = CanonicalHost::root().$ziel;
        } else {
            $url = $request->getSchemeAndHttpHost().$ziel;

            if (str_starts_with($host, 'www.')) {
                $url = str_replace('://www.', '://', $url);
            }
        }

        if ($request->getQueryString() !== null) {
            $url .= '?'.$request->getQueryString();
        }

        return redirect($url, 301);
    }

    /**
     * Kam die Anfrage ueber einen anderen Namen als den kanonischen?
     *
     * Nur wenn die Umleitung eingeschaltet ist (seo.canonical_host.redirect)
     * und der Pfad nicht ausgenommen ist. Die Ausnahmen stehen mit Grund in
     * config/seo.php.
     */
    private function fremderHost(Request $request): bool
    {
        if (! CanonicalHost::enforced() || CanonicalHost::matches($request)) {
            return false;
        }

        return ! $request->is(...(array) config('seo.canonical_host.except'));
    }

    /**
     * Kein abschliessender Schraegstrich - und bei einsegmentigen Pfaden
     * zusaetzlich Kleinschreibung.
     *
     * Die Einschraenkung auf ein Segment ist kein Zufall: einsegmentige Pfade
     * sind genau die Beitrags-Slugs und die Systemseiten, und die sind
     * durchgehend klein. Tiefere Pfade tragen dagegen Werte, bei denen
     * Gross- und Kleinschreibung bedeutungstragend ist - der Token in
     * /passwort-neu/{token} etwa waere nach einem strtolower schlicht falsch.
     *
     * Ausgenommen bleibt die Wurzel: "/" ohne Schraegstrich gibt es nicht.
     */
    private function canonicalPath(string $pfad): string
    {
        $ziel = $pfad;

        if ($ziel !== '/' && str_ends_with($ziel, '/')) {
            $ziel = rtrim($ziel, '/');
        }

        if ($ziel === '') {
            return '/';
        }

        if (substr_count($ziel, '/') === 1) {
            $ziel = mb_strtolower($ziel);
        }

        return $ziel;
    }
}
