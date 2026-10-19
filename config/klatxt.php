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

        // Seit dem 5. August 2026 drei statt zwei Zeichen. Kurze
        // Zustimmung bleibt erlaubt - "ja" war aber die Laenge, bei der
        // sich nicht mehr unterscheiden laesst, ob jemand geantwortet oder
        // das Feld gestreift hat. Die Zahl steht nur hier: Server,
        // Hinweistext unter dem Feld und die Sperre der Schaltflaeche
        // lesen sie von hier, sonst laufen sie auseinander.
        'comment' => ['min' => 3, 'max' => 2000],
    ],

    /*
     * Ab diesem Anteil des Maximums wird der Zeichenzaehler sichtbar. Vorher
     * bleibt er unsichtbar, damit niemand ein Zaehlwerk abarbeitet.
     */
    'counter_reveal_at' => 0.8,

    /*
     * Das Bewertungsfenster.
     *
     * Ein Beitrag ist 48 Stunden ab Veroeffentlichung bewertbar, danach
     * steht der Stand fest. Antworten bleiben moeglich - geschlossen wird
     * die Bewertung, nicht die Diskussion.
     *
     * Die Zahl steht ausschliesslich hier (E4). Migration, Services,
     * Anzeige und Tests lesen sie von hier; sobald es /api/v1 gibt, gehoert
     * sie in die Antwort, damit iOS und Android das Ende nicht selbst
     * ausrechnen (A9). Ein Client, der 48 kennt, rechnet beim naechsten
     * Wert falsch.
     *
     * Angezeigt werden darf das Fenster nach der Fassung von E7 vom
     * 8. August 2026: die Frist ist echt, serverseitig gesetzt, fuer alle
     * Betrachter identisch und startet pro Besucher nicht neu.
     */
    'voting' => [
        'window_hours' => 48,
    ],

    /*
     * Meldungen nach Art. 16 DSA.
     *
     * Die Untergrenze ist keine Huerde, sondern die Umsetzung von Art. 16
     * Abs. 2 lit. a: verlangt ist eine "hinreichend begruendete
     * Erlaeuterung". "das geht ja wohl gar nicht" ist keine, und eine
     * Meldung ohne Begruendung koennen wir weder pruefen noch begruendet
     * bescheiden.
     *
     * Die Grenze pro Stunde haengt an der IP, weil eine Meldung ohne Konto
     * moeglich sein muss. Sie ist bewusst niedrig: das Meldeformular ist
     * der einzige Weg, auf dem eine nicht angemeldete Person Text bei uns
     * ablegen kann.
     */
    'reporting' => [
        'reason' => ['min' => 30, 'max' => 2000],
        'per_hour' => 5,

        /*
         * Die Begruendung der Entscheidung nach Art. 17 DSA. Pflichtfeld in
         * beide Richtungen: eine abgewiesene Meldung ohne Begruendung ist
         * fuer die meldende Person nicht von Willkuer zu unterscheiden.
         *
         * Die Untergrenze ist niedriger als bei der Meldung selbst. Eine
         * Entscheidung kann knapp richtig sein - "der text zitiert die
         * aussage, er stellt sie nicht auf" ist eine vollstaendige
         * Begruendung.
         */
        'decision' => ['min' => 20, 'max' => 2000],
    ],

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
     * "neu" und "alt" sind seit dem 4. August 2026 zurück - als Option,
     * nie als Standard. Eine Liste nach Eingangsdatum sagt weiterhin nichts
     * darüber, worüber gestritten wird, und sie ist weiterhin der einzige
     * Weg, auf dem ein Beitrag ohne jede Reaktion nach oben kommt. Wer
     * nichts wählt, bekommt deshalb Umstritten (A1).
     *
     * Die Reihenfolge hier ist die Reihenfolge im Pulldown: zuerst das
     * Kernversprechen, dann die Zeit, dann die Beliebtheit.
     */
    'sorts' => [
        /*
         * Seit dem 8. August 2026 'neu' (fuenfte Lockerung in A1).
         *
         * Der Einwand gegen die Zeitsortierung gilt unveraendert und steht
         * dort ausgeschrieben: eine Liste nach Eingangsdatum sagt nichts
         * darueber, worueber gestritten wird. Ausschlaggebend war der
         * Kaltstart - mit dem Bewertungsfenster ist die meiste Zeit nichts
         * Strittiges offen, und eine Startseite, die ihre Staerke erst ab
         * einer Menge zeigt, die es noch nicht gibt, zeigt sie nie.
         *
         * Zurueckgedreht wird das hier: ein Wort, und A1 wieder anpassen.
         */
        'default' => 'neu',
        'available' => ['umstritten', 'neu', 'alt', 'like', 'dislike'],
    ],

    /*
     * Ab dieser Tiefe wird nicht weiter eingerueckt, damit auf einem
     * 320px-Viewport Text uebrig bleibt. Die Position (1.1.2.1.3.2) traegt
     * die Verschachtelung dann allein.
     */
    'max_visual_depth' => 5,

    /*
     * Wurzelkommentare je Seite (F: echte Paginierung, /{slug}/seite/2).
     *
     * Gezaehlt werden Wurzeln, nicht Kommentare: eine Seite ist eine Menge
     * vollstaendiger Straenge. Einen Strang zwischen zwei Seiten zu
     * zerschneiden hiesse, eine Antwort ohne die Frage zu zeigen, auf die
     * sie antwortet - und im Foren-Markup eine Verschachtelung zu
     * behaupten, deren obere Haelfte auf einer anderen Adresse steht.
     *
     * 50 ist hoch angesetzt. Die Paginierung ist Vorsorge, kein Umbau: bei
     * den derzeitigen Straengen hat kein Beitrag eine zweite Seite, und
     * genau so soll es bleiben, bis eine Diskussion wirklich lang wird.
     */
    'comments_per_page' => 50,

    /*
     * Kuratierte Themen. Kein Freitext, keine nutzergenerierten Themen,
     * keine Hashtags. Ein Beitrag gehoert zu genau einem Thema.
     */
    /*
     * Alphabetisch, weil die Oberflaeche sie so ausgibt (Topic::orderBy).
     *
     * Zwoelf Themen, Stand 16. August 2026. Herausgenommen wurden an diesem
     * Tag "Arbeit", "Deutschland", "Digitales", "Europa", "Stadt" und
     * "Wohnen" - sechs auf einmal, weil eine Themenliste, die breiter ist
     * als das, was tatsaechlich geschrieben wird, aus lauter leeren Seiten
     * besteht. Zuvor waren schon "Digitalisierung" und "Mobilitaet" wieder
     * heraus, weil sie dieselbe Frage zweimal stellten.
     *
     * Diese Liste zu kuerzen genuegt nicht: der Seeder legt nur an, er
     * loescht nie. Das erledigt eine Migration. Zu jedem Namen hier gehoert
     * ausserdem ein Farbtoken in tokens.css (hell und dunkel) und eine
     * Regel in app.css - wer die Liste anfasst, fasst beide mit an.
     */
    'topics' => [
        'Bildung', 'Gesellschaft', 'Gesundheit', 'KI', 'Klima', 'Medien',
        'Politik', 'Recht', 'Sicherheit', 'Social Media', 'Wirtschaft',
        'Wissenschaft',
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
     * Selbstauskunft zur Entstehung des Textes.
     *
     * Eine Angabe der schreibenden Person, keine Pruefung: klatxt sieht
     * einem Text nicht an, wie er entstanden ist, und behauptet das auch
     * nicht. Das ist ausdruecklich NICHT der KI-Faktencheck, der am
     * 9. August 2026 aus dem Projekt genommen wurde - der haette Inhalte
     * maschinell bewertet. Hier sagt jemand selbst etwas ueber den eigenen
     * Text, und niemand widerspricht ihm.
     *
     * Der Grund fuer das Feld ist Art. 50 Abs. 4 KI-VO: wer einen mit KI
     * erzeugten Text zu einer Angelegenheit von oeffentlichem Interesse
     * veroeffentlicht, muss das offenlegen. Auf einer Meinungsplattform ist
     * das der Regelfall und nicht die Ausnahme. Die Pflicht trifft die
     * schreibende Person; klatxt stellt nur das Feld bereit, ueber das sie
     * ihr nachkommen kann.
     *
     * Freiwillig, und ohne Angabe steht nichts am Beitrag. Ein automatisch
     * gesetztes 'human' waere eine Behauptung, die niemand aufgestellt hat -
     * dieselbe Sorte erfundene Angabe wie ein aufgefuellter Zaehler.
     *
     * Die Werte sind an IPTC DigitalSourceType angelehnt, aber kurz
     * gespeichert statt als lange URI. Die Spalte ist bewusst ein String
     * und kein ENUM: die Liste steht hier, und ein neuer Wert soll keine
     * Migration brauchen. Server-Validierung ist die Wahrheit (E4).
     */
    'digital_source' => [
        'available' => [
            // selbst geschrieben
            'human',
            // selbst geschrieben, mit KI ueberarbeitet
            'ai_assisted',
            // von einer KI erzeugt
            'ai_generated',
        ],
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

        /*
         * Am 23. August 2026 kam ein Absatz ueber das Themen-Abo dazu, und
         * die Fassung blieb trotzdem bei 1.0 - entschieden, nicht
         * vergessen.
         *
         * Der Absatz beschreibt eine Verarbeitung, die ohne eine aktive
         * Handlung nicht stattfindet: die Einwilligung dafuer ist das
         * Haekchen selbst und wird mit eigenem Zeitstempel in
         * topic_subscriptions belegt (Art. 7 Abs. 1 DSGVO). Ein Re-Consent
         * haette jedes Konto zur erneuten Zustimmung gezwungen, auch
         * jedes, das nie ein Thema abonniert.
         *
         * Der Preis steht hier, damit er nicht in Vergessenheit geraet:
         * eine gespeicherte Zustimmung zu "privacy 1.0" verweist seither
         * auf einen Text, der einen Absatz mehr hat. Bei der naechsten
         * inhaltlichen Aenderung, die bestehende Verarbeitungen betrifft,
         * gehoert die Fassung hochgezaehlt.
         *
         * 1.1 seit dem 19. Oktober 2026: Der Absatz zur Reichweitenmessung
         * hat sich geaendert - die IP wird um zwei statt drei Bytes gekuerzt
         * (IPv6 /48 statt /64), und es steht dabei, was nicht gezaehlt
         * wird. Das ist genau so eine Aenderung, also hochgezaehlt, mit
         * erneuter Zustimmung. Entschieden von Len am selben Tag; zu dem
         * Zeitpunkt gab es nach dem Entfernen der Demo-Konten nur noch ein
         * echtes Konto.
         */
        'privacy' => ['version' => '1.1'],

        /*
         * Was sich mit der aktuellen Fassung geaendert hat.
         *
         * Steht auf der Re-Consent-Seite ueber der Schaltflaeche. Ohne
         * diesen Satz ist die erneute Zustimmung eine Zumutung: niemand
         * liest zwei Rechtstexte noch einmal ganz, um herauszufinden, was
         * anders ist.
         *
         * Wird hier von Hand gepflegt und nicht erzeugt - ein maschineller
         * Diff zweier Rechtstexte liest sich wie ein Diff und nicht wie
         * eine Erklaerung. Bleibt der Eintrag leer, steht auf der Seite
         * nur, dass sich die Fassung geaendert hat.
         *
         * Bei jeder Fassungsaenderung neu schreiben, sonst erklaert der
         * Satz eine Aenderung, die laengst nicht mehr die letzte ist.
         */
        'changes' => [
            'terms' => null,
            'privacy' => 'die reichweitenmessung kürzt deine ip-adresse jetzt stärker (um zwei statt drei bytes, bei ipv6 auf /48), und es steht dabei, was nicht gezählt wird: kein vorladen, keine hintergrundabrufe, nur seiten auf klatxt.de.',
        ],

        /*
         * Anbieterkennzeichnung nach § 5 DDG und Verantwortlicher nach
         * Art. 4 Nr. 7 DSGVO.
         *
         * Die Werte stehen hier und nicht in der .env: sie sind kein
         * Geheimnis, sondern der Text, der auf der Seite steht - und eine
         * fehlende Pflichtangabe faellt so im Diff auf und nicht erst im
         * Browser.
         *
         * Pflichtangaben:
         *   name     - Name samt Rechtsformzusatz
         *   address  - ladungsfaehige Anschrift, kein Postfach
         *   email    - unmittelbarer Kontakt
         *   representative - Vertretungsberechtigte (§ 5 Abs. 1 Nr. 1)
         *   register_court, register_number - Registergericht und
         *            Registernummer (§ 5 Abs. 1 Nr. 4)
         *   vat_id   - USt-IdNr. nach § 27a UStG, sofern vorhanden
         *
         * Was hier bewusst NICHT steht: die Steuernummer. § 5 DDG verlangt
         * die Umsatzsteuer-Identifikationsnummer, nicht die Steuernummer -
         * die ist keine Pflichtangabe und gehoert nicht auf eine
         * oeffentliche Seite. Sie identifiziert das Finanzamt und das Konto
         * dort; veroeffentlicht erleichtert sie Missbrauch, ohne eine
         * einzige Pflicht zu erfuellen.
         */
        'operator' => [
            'name' => env('KLATXT_OPERATOR_NAME', 'Studio Luy UG (haftungsbeschränkt)'),
            'address' => env('KLATXT_OPERATOR_ADDRESS', "Norderreihe 21\n22767 Hamburg"),
            'email' => env('KLATXT_OPERATOR_EMAIL', 'hello@klatxt.de'),

            // Eine UG handelt durch ihre Geschaeftsfuehrung (§ 5 Abs. 1
            // Nr. 1 DDG). Hier steht nur der Name; die Bezeichnung der
            // Funktion steht im Impressum.
            'representative' => env('KLATXT_OPERATOR_REPRESENTATIVE', 'Keren Suh'),

            // Gericht und Nummer getrennt, weil das Impressum sie in zwei
            // Zeilen nennt. Die API fuehrt sie weiter als ein Feld
            // `register` und setzt es daraus zusammen.
            'register_court' => env('KLATXT_OPERATOR_REGISTER_COURT', 'Amtsgericht Hamburg'),
            'register_number' => env('KLATXT_OPERATOR_REGISTER_NUMBER', 'HRB 195975'),

            'vat_id' => env('KLATXT_OPERATOR_VAT_ID', 'DE459298622'),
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
     * Ueberwachung.
     *
     * Sprint 6 fuehrt Error-Monitoring als P1, der Incident-Response-Plan
     * nennt sein Fehlen die schwaechste Stelle des ganzen Plans. Was hier
     * steht, ist bewusst kein eingekaufter Dienst:
     *
     * Ein Fehlerbericht enthaelt Anwendungsinterna und im Zweifel Bruchstuecke
     * von Nutzerdaten. Ein Aggregator waere damit der erste Empfaenger von
     * Anwendungsdaten neben dem Auftragsverarbeiter - mit AVV, Eintrag in
     * docs/drittdienste.md, Ergaenzung der Datenschutzerklaerung und einer
     * erneuten Durchsicht der Schwellwertanalyse. Das ist ein hoher Preis
     * fuer eine Funktion, die hier aus einem geplanten Auftrag und einer Mail
     * besteht. Selbst betrieben waere es eine zweite Anwendung, die ihrerseits
     * ueberwacht werden will - bei einem Betreiber ohne Vertretung.
     *
     * Was dadurch fehlt, ist ehrlich zu benennen: keine Gruppierung ueber
     * Wochen, keine Trendkurve, kein durchsuchbarer Stacktrace. Sollte das
     * Aufkommen so weit steigen, dass die Mail nicht mehr traegt, ist das der
     * Zeitpunkt, die Abwaegung neu zu fuehren - nicht vorher.
     */
    'monitoring' => [
        'error_report' => [
            // Wohin der Bericht geht. Leer heisst: an den Betreiber aus
            // legal.operator.email.
            'to' => env('KLATXT_ERROR_REPORT_TO'),

            'log_directory' => storage_path('logs'),

            // Bis wohin zuletzt gelesen wurde, je Logdatei als Byte-Position.
            // Faellt die Datei weg, faengt der naechste Lauf bei null an und
            // meldet nichts Vergangenes nach.
            'state_file' => storage_path('app/fehlerbericht.json'),

            // Wie viele verschiedene Meldungen in der Mail ausgeschrieben
            // werden. Der Rest wird gezaehlt genannt, nicht verschwiegen:
            // eine Mail mit hundert Meldungen liest niemand zu Ende.
            'max_groups' => 20,
        ],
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
        // Diese beiden sind bislang nur eine Absicht: es gibt keinen Code,
        // der sie liest. Wer sie baut, traegt es hier nach.
        'reply_to_post' => true,
        'reply_to_comment' => true,

        // Seit dem 23. August 2026 umgesetzt und wirksam: TopicDigestService
        // fragt diesen Schluessel, bevor er irgendetwas verschickt. Auf
        // false schweigt die taegliche Zusammenfassung vollstaendig, ohne
        // dass ein Abo verlorengeht.
        'new_in_subscribed_topic' => true,
    ],

    /*
     * Was es in klatxt bewusst nicht gibt. Die Liste ist Dokumentation und
     * Testgrundlage zugleich.
     */
    'absent_by_design' => [
        /*
         * 'folgen von personen' stand hier bis zum 23. August 2026 und war
         * seit dem 8. August falsch: Folgen ist zugelassen, in den engen
         * Grenzen aus A3 (kein Feed, keine Zahl, keine Sortierung, keine
         * Benachrichtigung). Die Liste ist Dokumentation - eine, die etwas
         * Falsches behauptet, ist schlechter als keine.
         *
         * Das Abonnieren von Themen gehoert aus demselben Grund nicht in
         * diese Liste: ein Thema gehoert niemandem, und die Mail darauf
         * gewichtet nichts.
         */
        'profilbild',
        'avatar',
        'karma',
        'punkte',
        'rangliste',
        'badges',
        'benachrichtigung ueber bewertungen',
        'hashtags',
        'klickbare links',

        /*
         * Blockieren gehoert seit dem 26. August 2026 NICHT mehr in diese
         * Liste - Apples Guideline 1.2 verlangt es, und ohne das gibt es
         * keine iOS-App. Die Grenzen stehen in A3.
         *
         * Stummschalten steht hier: es waere dieselbe Wirkung mit einer
         * zweiten Bedienung, und zwei Wege fuer dieselbe Sache sind einer
         * zu viel.
         */
        'stummschalten',
    ],

    /*
     * Die taegliche Zusammenfassung abonnierter Themen.
     *
     * Einmal am Tag, nicht je Beitrag: eine Mail pro Veroeffentlichung ist
     * bei einem lebhaften Thema der Grund, das Abo zu kuendigen.
     */
    'digest' => [
        // Wie viele Beitraege je Thema in der Mail stehen. Was darueber
        // liegt, wird gezaehlt und als "und N weitere" genannt - eine
        // stille Kappung liest sich wie Vollstaendigkeit.
        'max_posts_per_topic' => 10,

        /*
         * Wie viele Mails ein Lauf hoechstens verschickt.
         *
         * mittwald laesst 400 Mails in 24 Stunden je Postfach zu (Stand
         * 23. August 2026, FAQ "Gibt es Limits beim Versand von E-Mails").
         * Aus diesem Kontingent gehen auch Adressbestaetigung,
         * Passwort-Zuruecksetzung, Moderationsbescheide und der
         * Fehlerbericht - und das sind die Mails, deren Ausfall wehtut.
         * Eine Zusammenfassung, die zu spaet kommt, ist ein Aergernis;
         * eine Passwort-Mail, die nie ankommt, sperrt jemanden aus.
         *
         * 300 laesst rund ein Viertel des Tages fuer alles andere. Wird die
         * Grenze erreicht, steht das im Log, und die uebrigen Konten sind
         * beim naechsten Lauf zuerst an der Reihe - sortiert wird nach dem
         * laengsten Warten.
         *
         * Wer regelmaessig darueber kommt, braucht keinen groesseren Wert
         * hier, sondern einen Versanddienst. Das sagt mittwald an derselben
         * Stelle selbst.
         */
        'max_mails_per_run' => 300,
    ],

];
