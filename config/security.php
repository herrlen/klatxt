<?php

declare(strict_types=1);

/*
 * Content-Security-Policy.
 *
 * A12 verlangt eine explizite Allowlist statt eines Pauschalverbots: jede
 * externe Quelle steht einzeln hier und hat eine Begruendung in
 * docs/drittdienste.md. Kein Eintrag dort, kein Eintrag hier.
 *
 * `script-src` kommt ohne 'unsafe-inline' aus. Die einzigen Inline-Skripte
 * im Dokument sind der JSON-LD-Block und der Bootstrap der
 * Reichweitenmessung; beide tragen eine Nonce, die je Anfrage neu erzeugt
 * wird. Eine CSP mit 'unsafe-inline' im Skriptbereich schuetzt vor nichts -
 * genau davor, was sie verhindern soll, naemlich eingeschleustem Inline-Code.
 *
 * `style-src` traegt 'unsafe-inline' dagegen sehr wohl, und das ist eine
 * bewusste Abwaegung: die Oberflaeche setzt Abstaende und Balkenbreiten ueber
 * style-Attribute. Ein eingeschleustes style-Attribut kann Layout
 * verschieben, aber keinen Code ausfuehren.
 */

return [

    /*
     * Aus dieser Liste wird der Header gebaut. Die Nonce kommt aus der
     * Middleware und wird an script-src angehaengt.
     *
     * @var array<string, list<string>>
     */
    'csp' => [
        'default-src' => ["'self'"],

        'script-src' => ["'self'"],

        // Abstaende und Balkenbreiten stehen in style-Attributen.
        'style-src' => ["'self'", "'unsafe-inline'"],

        // data: fuer das Favicon-Fallback, sonst nur eigene Bilder.
        'img-src' => ["'self'", 'data:'],

        // Die Hausschrift liegt im eigenen Build. Kein CDN.
        'font-src' => ["'self'"],

        'connect-src' => ["'self'"],

        // Formulare gehen nirgendwo anders hin.
        'form-action' => ["'self'"],

        'base-uri' => ["'self'"],

        // Keine Einbettung in fremde Seiten - Clickjacking-Schutz.
        'frame-ancestors' => ["'none'"],

        'object-src' => ["'none'"],
    ],

    /*
     * Weitere Kopfzeilen, die nichts kosten und einiges abfangen.
     *
     * Strict-Transport-Security fehlt hier nicht, sondern ist am
     * 10. August 2026 bewusst weggelassen worden. Das ist keine Luecke, die
     * jemand nachtraegt.
     *
     * Was damit offen bleibt: der allererste Aufruf einer Adresse geht
     * unverschluesselt hinaus, bevor die Umleitung auf HTTPS greift. Wer
     * das Netz kontrolliert, in dem der Aufruf startet, kann ihn abfangen
     * und eine Kopie ausliefern - und ein Passwort mitnehmen, das dort
     * eingegeben wird. Der Angriff ist echt, aber unwahrscheinlich, und
     * klatxt verarbeitet keine Zahlungsdaten.
     *
     * Was gegen ein schnelles Setzen sprach: HSTS ist die eine Kopfzeile,
     * die sich nicht zuruecknehmen laesst. Browser merken sie sich fuer die
     * volle angegebene Dauer, und mit "preload" auch ueber die eigene
     * Domain hinaus.
     *
     * Wieder ansehen, sobald einer dieser Faelle eintritt: es gibt eine
     * zweite Subdomain, es gibt einen Login-Bereich mit mehr als
     * Pseudonymen, oder klatxt nimmt Zahlungen entgegen. Dann mit kurzer
     * Laufzeit anfangen, nicht mit einem Jahr.
     */
    'headers' => [
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'X-Frame-Options' => 'DENY',
    ],

];
