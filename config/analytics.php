<?php

declare(strict_types=1);

/*
 * Reichweitenmessung mit selbst gehostetem Matomo.
 *
 * Gemessen wird serverseitig ueber die Matomo HTTP Tracking API, nicht mit
 * matomo.js im Browser. Die Begruendung, die dafuer urspruenglich genannt
 * wurde - das JS-Budget aus E1 -, traegt nicht: matomo.js sind 22.162 Byte
 * gzip, klatxt liefert heute 1.148 Byte aus, zusammen 57 Prozent des
 * 40-KB-Budgets. Livewire und Alpine, die laut E1 "bereits das Budget"
 * fuellen, sind nie eingebaut worden.
 *
 * Serverseitig bleibt es trotzdem, aus Gruenden, die die Messung nicht
 * widerlegt: kein Cookie im Browser, kein Request vom Geraet zu einem
 * zweiten Host, keine zusaetzliche CSP-Quelle, und es funktioniert ohne
 * JavaScript. A11 nennt genau diesen Weg als bevorzugten.
 *
 * Der Preis steht in docs/matomo-betrieb.md: ohne Cookie und mit auf zwei
 * Bytes gekuerzter IP unterscheidet Matomo Erst- und Folgeaufrufe nur noch
 * grob. Das ist eine bewusst gewaehlte Ungenauigkeit, keine uebersehene.
 */

return [

    /*
     * Der Schalter aus A8. Aus, solange nichts anderes in der .env steht.
     *
     * Ohne ihn - oder ohne URL und Site-ID - entsteht kein einziger
     * Tracking-Job. Eine Messung, die sich versehentlich einschaltet, ist
     * genau der Fall, fuer den A8 den Standardwert "aus" vorschreibt.
     */
    'enabled' => (bool) env('KLATXT_ANALYTICS_ENABLED', false),

    'matomo' => [
        // Basisadresse der eigenen Instanz, ohne matomo.php am Ende.
        'url' => env('MATOMO_URL'),

        'site_id' => env('MATOMO_SITE_ID'),

        /*
         * Der Token gehoert nie ins Repo (A12). Er wird nur gebraucht, weil
         * die Tracking-API eine abweichende Besucher-IP ohne ihn verwirft -
         * ohne Token traege jeder Aufruf die IP unseres eigenen Servers.
         */
        'token_auth' => env('MATOMO_TOKEN_AUTH'),

        // Wie lange auf Matomo gewartet wird, in Sekunden. Der Job laeuft in
        // der Queue; ein Timeout verzoegert keine Auslieferung, er beendet
        // nur den Versuch.
        'timeout' => 5,

        /*
         * Wie viele Bytes der IP-Adresse geleert werden, bevor sie das Haus
         * verlaesst. Zwei von vier - aus 198.51.100.42 wird 198.51.0.0.
         *
         * Bis Oktober 2026 waren es drei. Matomo hat die Herkunft dann aus
         * dem einen verbliebenen Byte geraten, und die Laenderstatistik war
         * wertlos. Zwei Bytes reichen fuer das Land und ungefaehr fuer den
         * Anbieter, nicht fuer einen Anschluss.
         *
         * Matomo kann das auch selbst (ip_address_mask_length), aber dann
         * haette es die vollstaendige Adresse einmal in der Hand gehabt. Wir
         * kuerzen vorher; die Einstellung in Matomo wird zusaetzlich gesetzt
         * - und zwar auf denselben Wert, sonst kuerzt Matomo auf drei Bytes
         * nach und die Herkunft ist wieder geraten (docs/matomo-betrieb.md).
         */
        'ip_mask_bytes' => 2,

        /*
         * Bei IPv6 bleiben so viele fuehrende Bits stehen. 48 ist die
         * uebliche Zuteilung an einen Standort; bis Oktober 2026 waren es 64,
         * und /64 ist das Netz eines einzelnen Anschlusses - genauer, als
         * eine Reichweitenmessung es braucht.
         */
        'ipv6_prefix_bits' => 48,
    ],

    /*
     * Widerspruch.
     *
     * Weil serverseitig gemessen wird, funktioniert Matomos Opt-out-Iframe
     * nicht - es setzt ein Cookie in Matomos eigener Domain, und die fragt
     * hier niemand. Stattdessen ein First-Party-Cookie, das die Middleware
     * auswertet, bevor sie ueberhaupt einen Job einreiht.
     */
    'opt_out' => [
        'cookie' => 'klatxt_keine_messung',

        // Ein Jahr. Ein Widerspruch, der nach vier Wochen verfaellt, ist
        // keiner.
        'lifetime_days' => 365,
    ],

];
