<?php

declare(strict_types=1);

/*
 * Auffindbarkeit: Suchmaschinen und Antwortmaschinen.
 *
 * klatxt hat kaum interne Wachstumsmechanik - kein Folgen, keine Hashtags,
 * keine klickbaren Links. Suche und KI-Assistenten sind damit der wichtigste
 * dauerhafte Zulaufkanal und kein Nachgedanke nach dem Launch.
 *
 * robots.txt und Sitemap werden aus dieser Datei erzeugt, nicht als statische
 * Dateien gepflegt: eine handgeschriebene robots.txt driftet vom Routing weg,
 * sobald jemand eine Route umbenennt.
 *
 * Siehe docs/entwicklerregeln.md, Teil F.
 */

return [

    /*
     * Slugs der Beitraege.
     *
     * Beitraege liegen direkt hinter der Domain (/{slug}). Das ist die kuerzeste
     * und stabilste Form - und der Grund, warum die Sperrliste unten kein Detail
     * ist, sondern ein Blocker: jeder Beitragsslug konkurriert mit jeder
     * Systemroute.
     */
    'slug' => [
        // Nach der Wortgrenze gekuerzt. Laenger bringt nichts: was hinter dem
        // achtzigsten Zeichen steht, liest weder Mensch noch Maschine.
        'max_length' => 80,

        /*
         * Reservierte erste Pfadsegmente.
         *
         * Enthaelt drei Gruppen: was heute Route ist, was laut Sprintplan noch
         * Route wird (Rechtstexte, Meldeverfahren, Suche), und was auf einer
         * Domain ueblicherweise erwartet wird. Ein Slug wird gegen diese Liste
         * geprueft, bevor er vergeben wird - nachtraeglich laesst er sich nicht
         * mehr aendern, ohne Verlinkungen zu brechen.
         */
        'reserved' => [
            // Bestehende Routen
            'anmelden', 'abmelden', 'registrieren', 'passwort-vergessen',
            'passwort-neu', 'adresse-bestaetigen', 'konto', 'profil',
            'einladung', 'zustimmung', 'gesperrt',
            'schreiben', 'entwurf', 'bearbeiten', 'beitrag', 'kommentar',
            'thema', 'stimme', 'antwort', 'up',

            // Geplante Routen (Sprint 4 und 5)
            'impressum', 'datenschutz', 'nutzungsbedingungen', 'richtlinien',
            'melden', 'meldung', 'moderation', 'suche', 'ueber', 'kontakt',
            'darstellung',
            'einstellungen', 'archiv', 'themen', 'hilfe',

            // Der Abmeldeweg aus der Themen-Zusammenfassung (23. August 2026).
            // Er steht bewusst auf oberster Ebene: der Link steht in einer
            // Mail, und was dort steht, soll kurz und vorlesbar sein.
            'abo-beenden',

            // Erwartete Konventionen und Infrastruktur
            'api', 'feed', 'rss', 'atom', 'sitemap', 'sitemap.xml', 'robots',
            'robots.txt', 'favicon.ico', 'assets', 'build', 'fonts', 'storage',
            'images', 'img', 'css', 'js', '.well-known', 'admin', 'login',
            'logout', 'register', 'account', 'settings', 'search', 'index',
        ],
    ],

    /*
     * robots.txt.
     *
     * Die wichtigste Unterscheidung steht in der Bot-Tabelle weiter unten:
     * Trainings-Crawler und Antwort-Crawler sind getrennte User-Agents. Wer
     * pauschal "die KI-Bots" sperrt, verschwindet aus den Antworten und
     * verhindert das Training trotzdem nicht zuverlaessig.
     */
    'robots' => [
        /*
         * Fuer alle Crawler gesperrt. Kein Inhalt, nur Zustand: Kontobereich,
         * Formulare, Entwuerfe. Die Sortier- und Cursor-Parameter stehen hier,
         * weil sie dieselbe Liste unter anderer Reihenfolge zeigen.
         */
        'disallow' => [
            '/konto',
            '/schreiben',
            '/entwurf/',
            '/bearbeiten/',
            '/anmelden',
            '/abmelden',
            '/registrieren',
            '/einladung/',
            '/zustimmung',
            '/gesperrt',
            '/passwort-vergessen',
            '/passwort-neu/',
            '/adresse-bestaetigen',
            '/beitrag/*/antwort',
            '/moderation',
            '/suche',

            /*
             * Die API (A9). Kein Inhalt fuer einen Index, sondern dieselben
             * Texte ein zweites Mal in JSON - genau die Dublette, gegen die
             * F6 sonst kanonisiert. Ein Crawler, der /api/v1/posts/{slug}
             * neben /{slug} einliest, findet denselben Beitrag unter zwei
             * Adressen.
             */
            '/api/',
            '/*?sort=',
            '/*?thema=',
            '/*?seite=',
            '/*?reiter=',
        ],

        /*
         * Antwort- und Suchbots: erlaubt.
         *
         * Das ist die Entscheidung, an der die meisten Seiten sich selbst aus
         * den KI-Antworten werfen. Wer OAI-SearchBot oder Claude-SearchBot
         * sperrt, verschwindet aus ChatGPT und Claude - und verhindert damit
         * kein einziges Trainingsbeispiel, weil dafuer andere Agents zustaendig
         * sind. Diese Liste ist Dokumentation: sie erzeugt keine Direktive,
         * sondern haelt fest, wer bewusst nicht gesperrt wurde.
         */
        'answer_agents' => [
            'Googlebot',
            'Bingbot',
            'OAI-SearchBot',
            'ChatGPT-User',
            'Claude-SearchBot',
            'Claude-User',
            'PerplexityBot',
            'Perplexity-User',
            'DuckAssistBot',
        ],

        /*
         * Trainings-Crawler.
         *
         * TODO(entscheidung): Die Inhalte gehoeren den Nutzerinnen und Nutzern,
         * nicht klatxt. Ob die Plattform sie fuer das Training Dritter
         * freigeben darf, entscheiden die Nutzungsbedingungen (Sprint 5) - nicht
         * diese Datei. Bis diese Frage beantwortet ist, steht der Vorbehalt auf
         * "gesperrt": das ist die Richtung, die sich spaeter ohne
         * Rechtsaenderung wieder oeffnen laesst. Umgekehrt ginge es nicht.
         *
         * Ein Nutzungsvorbehalt nach § 44b Abs. 3 UrhG muss maschinenlesbar
         * erklaert werden; robots.txt ist dafuer der uebliche Ort, gehoert aber
         * zusaetzlich in die Rechtstexte.
         */
        'training_agents' => [
            'GPTBot',
            'ClaudeBot',
            'Google-Extended',
            'Applebot-Extended',
            'CCBot',
            'meta-externalagent',
            'Bytespider',
        ],

        // Steuert nur die Trainings-Crawler oben. Die Antwortbots bleiben davon
        // unberuehrt - das ist der ganze Sinn der Trennung.
        'allow_training' => env('KLATXT_ALLOW_TRAINING_CRAWLERS', false),
    ],

    /*
     * Sitemap.
     *
     * Erzeugt wird sie aus der Datenbank, ausgeliefert aus dem Cache - nie pro
     * Request aufgebaut. Enthalten sind ausschliesslich kanonische,
     * indexierbare URLs mit Status 200.
     */
    'sitemap' => [
        // Google erlaubt 50.000 URLs je Teilsitemap. Kleiner geschnitten, damit
        // eine einzelne Datei auf einem Managed Hosting nicht in ein
        // Speicherlimit laeuft.
        'chunk' => 10000,

        // Wie lange die erzeugte Sitemap aus dem Cache kommt, in Sekunden.
        'cache_ttl' => 3600,
    ],

    /*
     * Indexierungshygiene.
     *
     * Eine Schwelle gegen duenne Seiten, seit dem 23. August 2026 nur noch
     * fuer Profile: In der Kaltstartphase entsteht sonst ein Index aus
     * Karteileichen.
     */
    'index' => [
        /*
         * Jeder veroeffentlichte Beitrag ist indexierbar und steht in der
         * Sitemap - seit dem 23. August 2026 auf ausdrueckliche Entscheidung.
         *
         * Bis dahin stand hier 1: ein Beitrag ohne jede Antwort galt als
         * These ohne Diskussion und blieb "noindex, follow", bis jemand
         * widersprach. Das Argument war Thin Content. Dagegen stand die
         * Rechnung dieser Plattform: von sieben Beitraegen waren drei
         * unsichtbar, und sichtbar wurden sie erst durch etwas, das sie
         * ohne Sichtbarkeit kaum bekommen - eine Antwort.
         *
         * Der Wert bleibt als Schalter stehen und faellt nicht weg. Kippt
         * die Rechnung mit dem Bestand, ist eine 1 hier wieder die ganze
         * Aenderung.
         *
         * Was weiterhin draussen bleibt, haengt nicht an dieser Zahl:
         * Entwuerfe, zurueckgezogene und entfernte Beitraege stehen weder
         * im Index noch in der Sitemap (F6).
         */
        'min_comments_for_post' => 0,

        // Ein Profil wird erst indexierbar, wenn dahinter sichtbare Beitraege
        // stehen. Darunter "noindex, follow" - die Autorenverknuepfung aus dem
        // Beitrags-Markup bleibt trotzdem intakt.
        'min_contributions_for_profile' => 3,
    ],

    /*
     * Angaben zur Marke.
     *
     * "klatxt" ist ein kleingeschriebenes Kunstwort, das phonetisch nah an einem
     * gebraeuchlichen deutschen Wort liegt. Ohne konsistente Entitaetssignale
     * ordnen Suchsysteme Aussagen der falschen Sache zu - bei diesem Namen ein
     * realer Risikofaktor, kein Schoenheitsfehler.
     */
    'organization' => [
        'name' => 'klatxt',
        'description' => 'Meinungsplattform. Was strittig ist, steht oben.',

        // Offizielle Profile fuer sameAs. Leer lassen ist besser als raten:
        // ein falsches Profil verknuepft die Marke mit der falschen Entitaet.
        'same_as' => array_filter([
            env('KLATXT_PROFILE_LINKEDIN'),
            env('KLATXT_PROFILE_MASTODON'),
        ]),
    ],

    /*
     * Meta-Description.
     *
     * Gebildet aus den ersten Saetzen des Beitrags, an der Wortgrenze gekuerzt.
     * Nie zwei gleiche ueber mehrere Seiten - deshalb keine Vorlage, sondern
     * echter Text.
     */
    'description' => [
        'min' => 150,
        'max' => 160,
    ],

    /*
     * Crawler, die sich nachweisen lassen.
     *
     * `agents` sind Fragmente des User-Agent - sie sagen, was jemand
     * behauptet. `hosts` sind die Domains, unter denen die Adresse
     * rueckwaerts aufloesen muss, damit die Behauptung stimmt. Beide Wege
     * sind noetig: der erste ist frei erfunden, der zweite ist es nicht.
     *
     * Die Endungen stammen aus den Angaben der Anbieter selbst. Wer einen
     * Crawler ergaenzt, traegt beides ein - ein Eintrag nur mit `agents`
     * waere eine Erkennung ohne Nachweis und damit schlechter als keine,
     * weil sie nach Pruefung aussieht.
     */
    'crawlers' => [
        'googlebot' => [
            'agents' => ['Googlebot', 'Google-InspectionTool', 'Storebot-Google'],
            'hosts' => ['googlebot.com', 'google.com'],
        ],
        'bingbot' => [
            'agents' => ['bingbot', 'BingPreview'],
            'hosts' => ['search.msn.com'],
        ],
        'openai' => [
            'agents' => ['OAI-SearchBot', 'ChatGPT-User', 'GPTBot'],
            'hosts' => ['openai.com'],
        ],
        'anthropic' => [
            'agents' => ['Claude-SearchBot', 'Claude-User', 'ClaudeBot'],
            'hosts' => ['anthropic.com'],
        ],
        'duckduckgo' => [
            'agents' => ['DuckDuckBot', 'DuckAssistBot'],
            'hosts' => ['duckduckgo.com'],
        ],
        'applebot' => [
            'agents' => ['Applebot'],
            'hosts' => ['applebot.apple.com'],
        ],
    ],

    /*
     * IndexNow.
     *
     * Ein Ping an Microsoft, sobald ein Beitrag veroeffentlicht wird. Der
     * Bing-Index fliesst in die Suchergebnisse von ChatGPT ein; ein neuer
     * Thread ist damit in Stunden auffindbar statt in Tagen.
     *
     * Der Schluessel ist kein Geheimnis, sondern ein Eigentumsnachweis: er
     * liegt zugleich unter /{key}.txt auf dieser Domain, und nur wer dort
     * ablegen kann, darf Adressen dieser Domain melden. Selbst erzeugt, kein
     * Konto noetig - erzeugen mit `php artisan klatxt:indexnow-schluessel`.
     *
     * Ohne Schluessel passiert nichts. Das ist der Normalzustand in
     * Entwicklung und Tests: ein ausgehender Aufruf an einen Dritten soll
     * nicht deshalb entstehen, weil jemand die Suite laufen laesst.
     */
    'indexnow' => [
        'enabled' => (bool) env('KLATXT_INDEXNOW_ENABLED', true),

        // 8 bis 128 Zeichen aus [a-zA-Z0-9-], so verlangt es die Spezifikation.
        'key' => env('KLATXT_INDEXNOW_KEY'),

        // Der gemeinsame Endpunkt. Er verteilt an alle teilnehmenden
        // Suchmaschinen; ein eigener Aufruf je Anbieter waere derselbe
        // Inhalt mehrfach.
        'endpoint' => env('KLATXT_INDEXNOW_ENDPOINT', 'https://api.indexnow.org/indexnow'),
    ],

    /*
     * Nachweise fuer die Webmaster-Werkzeuge.
     *
     * Google Search Console und Bing Webmaster Tools brauchen je einen
     * Nachweis, dass die Domain uns gehoert. Der Weg ueber ein Meta-Tag ist
     * der einzige, der ohne Zugriff auf die DNS-Zone auskommt und ein
     * Deployment ueberlebt.
     *
     * Leer heisst: das Tag steht nicht im Dokument. Ein leeres
     * verification-Tag ist schlechter als keins - es behauptet einen
     * Nachweis, den niemand fuehren kann.
     */
    'verification' => [
        'google' => env('KLATXT_VERIFY_GOOGLE'),
        'bing' => env('KLATXT_VERIFY_BING'),
    ],

    /*
     * Ein Host je Seite (Oktober 2026).
     *
     * Der kanonische Host ist der aus APP_URL - kein eigener Wert, siehe
     * App\Support\CanonicalHost. Jeder andere Name, unter dem die App
     * antwortet (mittwalds p-dlpp78.project.space, www.klatxt.de, falls es
     * je bis zur App durchkommt), wird per 301 dorthin umgeleitet. Sonst
     * stehen dieselben Thesen unter einem zweiten Namen im Index, samt
     * eigener Sitemap.
     *
     * Standardmaessig nur in der Produktion. Lokal laeuft die App unter
     * localhost, 127.0.0.1 oder einem .test-Namen, und eine Umleitung von
     * dem einen auf den anderen hilft dort niemandem.
     */
    'canonical_host' => [
        'redirect' => (bool) env('KLATXT_CANONICAL_REDIRECT', env('APP_ENV', 'production') === 'production'),

        /*
         * Pfade, die auf jedem Host unveraendert antworten.
         *
         * up            - der Gesundheitspruefpunkt. Eine Sonde, die
         *                 p-dlpp78.project.space/up abfragt, will wissen, ob
         *                 genau diese App lebt - nicht, ob klatxt.de es tut.
         * api/*         - der API-Vertrag (A9) kennt keine Weiterleitung;
         *                 ein 301 mit HTML-Rumpf ist kein vereinbarter
         *                 Fehlerkoerper. CanonicalUrl nimmt die API ohnehin
         *                 ganz aus.
         * .well-known/* - Zertifikatspruefungen und aehnliche
         *                 Betreiberabfragen, die den angefragten Namen selbst
         *                 bestaetigen muessen.
         *
         * Cronjobs stehen hier nicht: sie laufen als Shell-Skripte (bin/),
         * nicht als URL-Aufrufe. Die Matomo-Archivierung spricht
         * analytics.klatxt.de an, nicht diese App.
         */
        'except' => ['up', 'api/*', '.well-known/*'],
    ],
];
