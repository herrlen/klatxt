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
     * Zusaetzliche Quellen, sobald die Reichweitenmessung eingeschaltet ist.
     *
     * Sie stehen getrennt und werden nur dann angehaengt: ist der Schalter
     * aus, taucht Google in keinem Header auf. Ein Header, der eine Quelle
     * erlaubt, die niemand laedt, ist zwar harmlos - aber er behauptet
     * etwas ueber die Seite, das nicht stimmt.
     *
     * Begruendung je Quelle:
     *
     *   googletagmanager.com  - liefert gtag.js aus. Trotz des Namens ist
     *                           das nicht der Tag Manager: die GT-ID wird
     *                           bewusst nicht verwendet, nur die G-ID.
     *   *.google-analytics.com,
     *   *.analytics.google.com - Ziel der Messungs-Requests.
     *   Bilder von beiden       - GA4 faellt auf Pixel-Requests zurueck,
     *                             wenn fetch/beacon nicht durchgehen.
     *
     * @var array<string, list<string>>
     */
    'csp_analytics' => [
        'script-src' => ['https://www.googletagmanager.com'],
        'connect-src' => [
            'https://*.google-analytics.com',
            'https://*.analytics.google.com',
            'https://*.googletagmanager.com',
        ],
        'img-src' => [
            'https://*.google-analytics.com',
            'https://*.googletagmanager.com',
        ],
    ],

    /*
     * Weitere Kopfzeilen, die nichts kosten und einiges abfangen.
     */
    'headers' => [
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'X-Frame-Options' => 'DENY',
    ],

];
