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
     * Strict-Transport-Security steht nicht in dieser Liste, weil die
     * Anwendung ihn nicht setzt - ausgeliefert wird er trotzdem. Die
     * Plattform haengt ihn an jede Antwort:
     *
     *     strict-transport-security: max-age=31536000; includeSubDomains
     *
     * Nachgeprueft am 23. August 2026. Nachpruefbar bleibt es so: der
     * Header liegt auch an /favicon.ico an, wo keine einzige Kopfzeile aus
     * dieser Datei ankommt. Er stammt also vom Webserver, nicht von hier.
     *
     *     curl -sI https://klatxt.de/favicon.ico | grep -i strict-transport
     *
     * Damit ist die Abwaegung vom 10. August 2026 hinfaellig, die hier
     * stand. Sie wollte vermeiden, sich auf ein Jahr festzulegen, weil HSTS
     * die eine Kopfzeile ist, die sich nicht zuruecknehmen laesst - Browser
     * merken sie sich fuer die volle Dauer. Genau dieser Zustand besteht
     * seit unbekannter Zeit bereits, und niemand im Projekt hat ihn
     * beschlossen. Er stand nur nirgends.
     *
     * Was daraus folgt: der erste unverschluesselte Aufruf, den die alte
     * Begruendung als offenen Punkt fuehrte, ist geschlossen. Neu offen ist
     * die Gegenrichtung - "includeSubDomains" gilt fuer jede Subdomain, die
     * es je geben wird, auch fuer eine, die nur kurz zum Ausprobieren
     * existiert und kein Zertifikat hat. Die faellt dann aus, nicht nur
     * halb.
     *
     * Den Header hier zusaetzlich zu setzen, braechte nichts: er stuende
     * doppelt, und die Laufzeit bestimmt weiterhin der Webserver.
     *
     * TODO(entscheidung): beim Hoster klaeren, ob die Kopfzeile
     * abschaltbar ist und wer ueber ihre Laufzeit bestimmt. Erst danach
     * laesst sich entscheiden, ob klatxt sie selbst in die Hand nimmt.
     */
    'headers' => [
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'X-Frame-Options' => 'DENY',

        // klatxt braucht keine einzige Geraeteschnittstelle. Was hier zu
        // ist, kann auch eingeschleuster Code nicht anfragen.
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), browsing-topics=()',
    ],

];
