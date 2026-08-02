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
     * Es gibt keine externe Quelle mehr. Die Richtlinie ist damit wieder
     * das, was sie sein soll: alles von hier, nichts von woanders. Kommt je
     * eine Quelle dazu, steht sie einzeln in config/security.php und hat
     * eine Begruendung in docs/drittdienste.md - kein Eintrag dort, kein
     * Eintrag hier.
     */
    private function policy(): string
    {
        /** @var array<string, list<string>> $direktiven */
        $direktiven = config('security.csp', []);

        $direktiven['script-src'][] = "'nonce-".Nonce::value()."'";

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
