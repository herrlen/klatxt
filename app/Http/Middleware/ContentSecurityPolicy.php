<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Nonce;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Setzt die Content-Security-Policy.
 *
 * Die Nonce wird je Anfrage erzeugt und in den Container gelegt, bevor die
 * Anfrage weiterlaeuft - das Layout liest sie dort, wenn es die
 * Inline-Skripte rendert. Umgekehrt ginge es nicht: der Header muss dieselbe
 * Nonce tragen wie das Dokument, und der Header steht fest, sobald die
 * Antwort das Haus verlaesst.
 *
 * Nur auf HTML-Antworten. Eine Sitemap oder eine robots.txt braucht keine
 * Skriptregeln, und ein Header auf einer XML-Datei kostet nur Bytes.
 */
class ContentSecurityPolicy
{
    public function handle(Request $request, Closure $next): Response
    {
        // Vor $next, damit das Rendern die Nonce schon vorfindet.
        Nonce::generate();

        $response = $next($request);

        foreach ((array) config('security.headers', []) as $name => $wert) {
            $response->headers->set((string) $name, (string) $wert);
        }

        if ($this->istHtml($response)) {
            $response->headers->set('Content-Security-Policy', $this->policy());
        }

        return $response;
    }

    /**
     * Baut den Header aus config/security.php.
     *
     * Die Analytics-Quellen kommen nur dazu, wenn der Schalter an ist -
     * nicht schon dann, wenn jemand eingewilligt hat. Der Header muss auch
     * die Anfrage tragen, in der die Einwilligung gerade erst erteilt wird.
     */
    private function policy(): string
    {
        /** @var array<string, list<string>> $direktiven */
        $direktiven = config('security.csp', []);

        $direktiven['script-src'][] = "'nonce-".Nonce::value()."'";

        if ((bool) config('analytics.enabled')) {
            /** @var array<string, list<string>> $zusatz */
            $zusatz = config('security.csp_analytics', []);

            foreach ($zusatz as $direktive => $quellen) {
                $direktiven[$direktive] = array_merge($direktiven[$direktive] ?? [], $quellen);
            }
        }

        $teile = [];

        foreach ($direktiven as $direktive => $quellen) {
            $teile[] = $direktive.' '.implode(' ', $quellen);
        }

        return implode('; ', $teile);
    }

    private function istHtml(Response $response): bool
    {
        return str_contains((string) $response->headers->get('Content-Type'), 'text/html');
    }
}
