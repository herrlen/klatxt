<?php

declare(strict_types=1);

/*
 * Die harten Produktregeln von klatxt an einer Stelle.
 *
 * Web-Formulare und die API lesen dieselben Werte, damit die Grenzen nicht
 * auseinanderlaufen koennen.
 */

return [

    /*
     * Textlaengen in Zeichen. Zaehlung erfolgt ueber mb_strlen, nicht in Bytes.
     * Die 200-Zeichen-Mindestlaenge gilt ausdruecklich nur fuer Beitraege -
     * kurze Zustimmung im Kommentar ist erlaubt.
     */
    'lengths' => [
        'title' => ['min' => 15, 'max' => 120],
        'post' => ['min' => 200, 'max' => 5000],
        'comment' => ['min' => 2, 'max' => 2000],
    ],

    /*
     * Ab diesem Anteil des Maximums wird der Zeichenzaehler sichtbar. Vorher
     * bleibt er unsichtbar, damit niemand ein Zaehlwerk abarbeitet.
     */
    'counter_reveal_at' => 0.8,

    /*
     * Sortierungen der Beitragsliste.
     *
     * "umstritten" steht an erster Stelle und ist der Ausgangszustand: ohne
     * ?sort= sortiert klatxt nach Reibung. Das ist keine Voreinstellung unter
     * mehreren gleichwertigen, sondern das Kernversprechen - was strittig
     * ist, steht oben (A1).
     *
     * Die beiden anderen tragen die Namen der Bewertungswerte. Nach
     * Zustimmung zu sortieren ist eine Beliebtheitssortierung und damit eine
     * bewusste Lockerung von A1: zulässig als Option, nie als Standard.
     *
     * "neu" gibt es nicht mehr - weder hier noch in Post::scopeSorted. Eine
     * Liste nach Eingangsdatum sagt nichts darüber, worüber gestritten wird.
     */
    'sorts' => [
        'default' => 'umstritten',
        'available' => ['umstritten', 'like', 'dislike'],
    ],

    /*
     * Ab dieser Tiefe wird nicht weiter eingerueckt, damit auf einem
     * 320px-Viewport Text uebrig bleibt. Die Position (1.1.2.1.3.2) traegt
     * die Verschachtelung dann allein.
     */
    'max_visual_depth' => 5,

    /*
     * Kuratierte Themen. Kein Freitext, keine nutzergenerierten Themen,
     * keine Hashtags. Ein Beitrag gehoert zu genau einem Thema.
     */
    'topics' => [
        'Arbeit', 'Bildung', 'Digitales', 'Klima',
        'Medien', 'Politik', 'Recht', 'Social Media',
        'Stadt', 'Wissenschaft',
    ],

    /*
     * Wie viel ein Konto pro Zeitraum schreiben darf. Nicht als Schikane,
     * sondern damit ein uebernommenes Konto nicht in einer Nacht die halbe
     * Plattform vollschreiben kann. Wer legitim mehr schreibt als das,
     * schreibt nicht mehr, sondern flutet.
     */
    'writing' => [
        'posts_per_day' => 10,
        'comments_per_hour' => 60,
    ],

    /*
     * Konto und Registrierung.
     */
    'account' => [
        // Pseudonym statt Klarname. Slug-faehig, damit es in einer
        // Profil-URL stehen kann, ohne kodiert zu werden.
        'pseudonym' => ['min' => 3, 'max' => 30],

        // Art. 8 DSGVO setzt die Grenze bei 16 Jahren; Deutschland hat
        // nicht auf 13 abgesenkt. Selbstauskunft beim Registrieren.
        'min_age' => 16,
    ],

    /*
     * Versionen der Rechtstexte. Beim Registrieren wird festgehalten,
     * welche Fassung akzeptiert wurde - eine spaetere Aenderung loest den
     * Re-Consent aus. Die Texte selbst kommen in Sprint 5 dazu; die
     * Versionsnummer muss aber schon jetzt mitlaufen, sonst fehlt sie
     * rueckwirkend fuer alle frueh registrierten Konten.
     */
    'legal' => [
        'terms' => ['version' => '1.0'],
        'privacy' => ['version' => '1.0'],

        /*
         * Anbieterkennzeichnung nach § 5 DDG und Verantwortlicher nach
         * Art. 4 Nr. 7 DSGVO.
         *
         * TODO(entscheidung): Diese Werte sind leer und muessen vor dem
         * naechsten Deployment gefuellt werden. Sie stehen hier und nicht
         * in der .env, weil sie kein Geheimnis sind, sondern der Text, der
         * auf der Seite steht - und weil eine fehlende Anschrift dann im
         * Diff auffaellt und nicht erst im Browser.
         *
         * Ein Impressum mit erfundenen oder platzhaltenden Angaben ist
         * schlechter als keins: es ist dann nicht unvollstaendig, sondern
         * falsch. Deshalb steht hier nichts, was nach einer Adresse
         * aussieht.
         *
         * Pflichtangaben:
         *   name    - Name der natuerlichen oder juristischen Person
         *   address - ladungsfaehige Anschrift, kein Postfach
         *   email   - unmittelbarer Kontakt
         *   vat_id  - USt-IdNr. nach § 27a UStG, sofern vorhanden
         */
        'operator' => [
            'name' => env('KLATXT_OPERATOR_NAME', ''),
            'address' => env('KLATXT_OPERATOR_ADDRESS', ''),
            'email' => env('KLATXT_OPERATOR_EMAIL', ''),
            'vat_id' => env('KLATXT_OPERATOR_VAT_ID', ''),
        ],
    ],

    /*
     * Datenschutz-Parameter.
     */
    'privacy' => [
        // Pepper fuer IP-Hashes. Ein blosser SHA-256 ueber eine IPv4 ist
        // in Minuten durchprobiert - der gesamte Raum hat nur 2^32
        // Elemente. Erst der geheime Pepper macht den Hash zu einem
        // Pseudonym statt zu einer Umkodierung.
        'ip_pepper' => env('KLATXT_IP_PEPPER'),

        // Aufbewahrung der IP-Hashes im Consent-Log in Tagen. Der
        // Consent-Eintrag selbst bleibt als Nachweis bestehen, der
        // IP-Hash wird nach Ablauf geleert.
        'ip_retention_days' => 7,
    ],

    /*
     * Noch nicht entschiedene Bausteine. Beide sind bewusst abschaltbar
     * gebaut, weil die Produktentscheidung darueber aussteht.
     */
    'features' => [
        // Haltung beim Kommentar (Zustimmung / Widerspruch / Nachfrage).
        // Verlangt eine Festlegung vor dem Formulieren - genau das ist
        // gewollt: wer antwortet, sagt zuerst, in welche Richtung.
        'stance_selector' => env('KLATXT_STANCE_SELECTOR', true),

        // Widerspruchsschnitt ueber alle Beitraege eines Kontos. Ersetzt
        // kein Karma und kennt keine Rangliste, ist aber eine Kennzahl an
        // einer Person - deshalb aus, bis entschieden.
        'profile_dissent_average' => env('KLATXT_PROFILE_DISSENT_AVERAGE', false),
    ],

    /*
     * Worueber benachrichtigt wird. Ueber Bewertungen nie - wer wissen will,
     * wie ein Beitrag ankommt, ruft ihn auf. Es gibt hier bewusst keinen
     * Schluessel fuer Bewertungen, auch nicht auf false: die Option soll
     * nicht existieren, nicht bloss ausgeschaltet sein.
     */
    'notifications' => [
        'reply_to_post' => true,
        'reply_to_comment' => true,
        'new_in_subscribed_topic' => true,
    ],

    /*
     * Was es in klatxt bewusst nicht gibt. Die Liste ist Dokumentation und
     * Testgrundlage zugleich.
     */
    'absent_by_design' => [
        'folgen von personen',
        'profilbild',
        'avatar',
        'karma',
        'punkte',
        'rangliste',
        'badges',
        'benachrichtigung ueber bewertungen',
        'hashtags',
        'klickbare links',
    ],
];
