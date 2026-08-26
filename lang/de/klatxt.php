<?php

declare(strict_types=1);

/*
 * Eigene Texte von klatxt. Bewusst eine eigene Datei und nicht de.json:
 * de.json kommt aus laravel-lang und wird von "php artisan lang:update"
 * ueberschrieben.
 *
 * Alles klein - das ist Teil der Marke, kein Versehen. Umlaute dagegen
 * werden ausgeschrieben: ä, ö, ü, ß, nie ae/oe/ue/ss.
 */
return [

    // Steht da, wo ein Pseudonym stuende, wenn das Konto noch existierte.
    'deleted_author' => '[gelöscht]',

    /*
     * Die Anrede unter der Wortmarke. Steht auf jeder Seite.
     *
     * Der Name ist hier bewusst gewöhnlicher Text und nicht die zweifarbige
     * Wortmarke: die steht eine Zeile darüber. Zweimal gesetzt hätte sie
     * zwei Auftritte in zwei Größen, und die Zeile ist eine Aussage, kein
     * zweites Logo.
     *
     * Hier stand im Entwurf "wir reden klartext". Das Wort kommt in der
     * Oberfläche nicht vor (A2): es kollidiert mit dem Markennamen, und ein
     * Satz, in dem beide nebeneinander stehen, macht aus der Marke einen
     * Tippfehler. Vorgesehene Ersatzwörter sind "deutlich",
     * "unmissverständlich" und "ohne Umschweife".
     */
    /*
     * Die taegliche Zusammenfassung abonnierter Themen.
     *
     * Wie alles Sichtbare klein geschrieben, sachlich, ohne
     * Ausrufezeichen. Kein "verpasse nichts", kein "jetzt mitreden": eine
     * Mail, die zum Klicken ueberredet, ist Werbung, und dann waere die
     * Einwilligung eine andere.
     */
    'digest' => [
        'subject' => ':anzahl neue beiträge in deinen themen',
        'greeting' => 'hallo,',
        'intro' => 'seit der letzten zusammenfassung ist das hier dazugekommen.',

        // Was die Grenze je Thema abschneidet. Gezaehlt und genannt - eine
        // stille Kappung liest sich wie Vollstaendigkeit.
        'more' => 'und :anzahl weitere in diesem thema.',

        'no_votes' => 'noch keine bewertungen',
        'manage' => 'du bekommst diese mail, weil du themen abonniert hast. welche das sind, änderst du in den einstellungen.',
        'unsubscribe' => 'alle themen abbestellen',
        'unsubscribed' => 'du bekommst keine zusammenfassung mehr. deine themen sind abbestellt, dein konto bleibt.',
    ],

    /*
     * Themen im Abo - der Abschnitt in den Einstellungen.
     */
    'subscriptions' => [
        'title' => 'themen im abo',
        'body' => 'einmal am tag eine mail mit dem, was in deinen themen dazugekommen ist. gibt es nichts neues, kommt keine mail.',
        'none' => 'du hast kein thema abonniert.',
        'save' => 'auswahl speichern',
        'saved' => 'gespeichert.',
        'guest' => 'themen abonnieren geht mit einem konto.',
        'unverified' => 'bestätige zuerst deine adresse - ohne bestätigung schickt klatxt keine mail.',
    ],

    'home' => [
        'subline' => 'wir reden klatxt - deine meinung zählt',

        /*
         * Der Weg in den Beitrag, am Ende eines Blocks in der Liste.
         *
         * Der Titel darüber führt zum selben Ziel. Das ist keine Dopplung
         * ohne Zweck: der Titel ist die These, "mehr" ist der Weg dorthin,
         * und wer eine Liste mit der Tastatur durchgeht, findet den Weg
         * dort, wo der Block endet. Für die Sprachausgabe steht der Titel
         * ausgeschrieben dahinter - zwanzig Links, die alle "mehr" heißen,
         * sind zwanzig Links ohne Ziel.
         */
        'more' => 'mehr',
        'more_about' => 'mehr zu: :titel',
    ],

    /*
     * Einstellungen und Reichweitenmessung.
     *
     * Formuliert als Widerspruch, nicht als Einwilligung: gemessen wird
     * cookiefrei und serverseitig. Der Text beschreibt den tatsächlichen
     * Vorgang und behauptet nicht, dass die Rechtsfrage dahinter geklärt
     * wäre - die steht als TODO(entscheidung) in docs/matomo-betrieb.md.
     */
    'settings' => [
        'title' => 'einstellungen',
        'measurement' => 'reichweitenmessung',
        'measurement_body' => 'klatxt zählt seitenaufrufe auf einem eigenen '
            .'server. dabei wird kein cookie gesetzt, nichts an dritte '
            .'weitergegeben und deine adresse um drei viertel gekürzt, bevor '
            .'sie gespeichert wird. wenn du auch das nicht willst, schalte es '
            .'hier ab.',
        'measurement_is_on' => 'zählung ist eingeschaltet',
        'measurement_is_off' => 'zählung ist ausgeschaltet',
        'measurement_deny' => 'zählung abschalten',
        'measurement_allow' => 'zählung wieder einschalten',
        'measurement_details' => 'was dabei gespeichert wird, steht in der datenschutzerklärung',
        'measurement_none' => 'derzeit wird nichts gezählt.',
        'measurement_off_notice' => 'zählung abgeschaltet.',
        'measurement_on_notice' => 'zählung eingeschaltet.',
        'account' => 'konto',
        'account_body' => 'pseudonym, datenexport und löschung stehen unter',
    ],

    // Rückfrage vor einer Handlung, die sich nicht rückgängig machen lässt.
    'draft' => [
        'confirm_delete' => 'entwurf löschen? das lässt sich nicht rückgängig machen.',
    ],

    'post' => [
        // Ein veröffentlichter Beitrag lässt sich korrigieren. Der Hinweis
        // steht sichtbar am Beitrag und nicht nur im Markup: wer eine
        // Antwort liest, die neben einem geänderten Satz steht, soll das
        // erkennen können.
        'edit' => 'bearbeiten',
        'edited' => 'bearbeitet',
        'saved' => 'änderungen gespeichert.',
        'edit_hint' => 'der beitrag ist veröffentlicht. eine änderung ist sichtbar als bearbeitung vermerkt, die adresse bleibt dieselbe.',

        /*
         * Selbstauskunft zur Entstehung des Textes.
         *
         * Der Hinweis am Beitrag sagt "laut angabe" und nicht einfach "mit
         * ki erzeugt": klatxt prüft nichts nach, und ein Hinweis, der wie
         * ein Befund klingt, würde eine Prüfung behaupten, die es nicht
         * gibt.
         *
         * Ohne Angabe steht nichts da - weder ein Hinweis noch ein
         * Platzhalter.
         */
        'source' => [
            'label' => 'entstehung — freiwillig',
            'hint' => 'wer mit ki gearbeitet hat, sagt es hier selbst. niemand prüft das nach, und ohne angabe steht nichts am beitrag.',
            'none' => 'keine angabe',

            'option' => [
                'human' => 'selbst geschrieben',
                'ai_assisted' => 'selbst geschrieben, mit ki überarbeitet',
                'ai_generated' => 'von einer ki erzeugt',
            ],

            'notice' => [
                'human' => 'laut angabe der schreibenden person selbst geschrieben.',
                'ai_assisted' => 'laut angabe der schreibenden person selbst geschrieben und mit ki überarbeitet.',
                'ai_generated' => 'laut angabe der schreibenden person von einer ki erzeugt.',
            ],
        ],

        /*
         * Löschen des eigenen Beitrags.
         *
         * Zwei Ausgänge, weil es zwei Sachverhalte sind: ohne Antworten
         * verschwindet der Beitrag wirklich, mit Antworten bleibt der
         * Strang stehen. Die Rückfrage sagt vorher, welcher der beiden
         * Fälle gerade zutrifft - hinterher wäre es zu spät.
         */
        'delete' => 'löschen',
        'confirm_delete' => 'diesen beitrag löschen? das lässt sich nicht rückgängig machen.',
        'confirm_withdraw' => 'diesen beitrag löschen? die antworten darunter bleiben stehen - sie gehören anderen. dein text verschwindet.',
        'deleted' => 'beitrag gelöscht.',
        'draft_deleted' => 'entwurf gelöscht.',
        'withdrawn' => 'dein text ist entfernt. der strang bleibt stehen.',
        'withdrawn_note' => 'dieser beitrag wurde vom schreibenden konto gelöscht. die antworten darunter bleiben stehen.',
    ],

    'auth' => [
        'register' => 'konto anlegen',
        'login' => 'anmelden',
        'logout' => 'abmelden',
        'account' => 'mein konto',
        'pseudonym' => 'pseudonym',
        'email' => 'e-mail-adresse',
        'password' => 'passwort',
        'password_repeat' => 'passwort wiederholen',
        'password_current' => 'aktuelles passwort',
        'remember' => 'angemeldet bleiben',
        'forgot' => 'passwort vergessen?',
    ],

    /*
     * Einladungslinks.
     *
     * Der Link nimmt keinen Schritt ab - er sagt nur, dass jemand
     * eingeladen wurde. Deshalb steht hier kein Willkommensversprechen,
     * sondern ein Satz, der erklärt, was der Link ändert: nichts am
     * Verfahren.
     */
    'invitation' => [
        'welcome' => 'du bist eingeladen worden. das konto legst du wie jedes andere an - die einladung ändert daran nichts.',
        'invalid' => 'dieser einladungslink ist abgelaufen oder wurde schon benutzt. du kannst dich trotzdem anmelden.',
    ],

    /*
     * Erneute Zustimmung nach einer Textänderung.
     *
     * Der Ton ist knapp und nennt den Ausweg mit: eine Seite, die den Weg
     * versperrt und dabei freundlich klingt, ist unangenehmer als eine, die
     * sagt, was Sache ist.
     */
    'consent' => [
        'title' => 'die rechtstexte haben sich geändert',
        'intro' => 'bevor es weitergeht, brauchen wir deine zustimmung zur neuen fassung. lesen kannst du sie über die links unten - abmelden und dein konto löschen geht weiterhin ohne zustimmung.',
        'changed' => 'was sich geändert hat',
        'unspecified' => 'zu dieser fassung ist keine zusammenfassung hinterlegt. der vollständige text steht unter dem link.',
        'accept' => 'ich stimme der neuen fassung zu.',
        'submit' => 'zustimmen',
        'leave' => 'abmelden',
        'recorded' => 'danke - deine zustimmung ist festgehalten.',

        'documents' => [
            'terms' => 'nutzungsbedingungen',
            'privacy' => 'datenschutzerklärung',
        ],
    ],

    /*
     * Moderation.
     *
     * Nur eine Person sieht diese Texte, trotzdem stehen sie hier und nicht
     * im Blade: eine Ausnahme von A2 wäre nach der dritten Ansicht keine
     * Ausnahme mehr.
     */
    'moderation' => [
        'title' => 'moderation',
        'queue' => 'offene meldungen',
        'decided' => 'zuletzt entschieden',
        'empty' => 'nichts offen.',
        'none_decided' => 'noch keine entscheidung getroffen.',

        'reported_at' => 'gemeldet',
        'category' => 'kategorie',
        'reason' => 'begründung der meldung',
        'reporter' => 'meldende person',
        'reporter_account' => 'konto',
        'reporter_anonymous' => 'ohne konto',
        'reporter_no_contact' => 'ohne adresse - es kann keine rückmeldung geben',
        'content' => 'gemeldeter inhalt',
        'context' => 'im strang ansehen',
        'already_removed' => 'dieser inhalt ist bereits entfernt.',
        'content_gone' => 'der gemeldete inhalt existiert nicht mehr.',

        'decision' => 'entscheidung',
        'remove' => 'inhalt entfernen',
        'reject' => 'meldung abweisen',
        'reason_label' => 'begründung',
        'reason_hint' => 'geht im wortlaut an die meldende person und - beim entfernen - an das betroffene konto. mindestens :min zeichen.',

        'decided_by' => 'entschieden von',
        'decided_at' => 'entschieden',
        'outcome_upheld' => 'inhalt entfernt',
        'outcome_rejected' => 'meldung abgewiesen',

        // Nicht "decided": so heißt schon die Überschrift der Liste weiter
        // oben, und der zweite Schlüssel hätte den ersten überschrieben.
        'decision_saved' => 'entschieden. vorgang :reference ist abgeschlossen.',
        'already_decided' => 'über diese meldung ist bereits entschieden.',

        'note' => 'interne notiz',
        'note_hint' => 'nur für die moderation. steht in keiner mail und in keinem datenexport.',
        'note_save' => 'notiz speichern',
        'note_saved' => 'notiz gespeichert.',

        'suspend' => 'konto sperren',
        'suspend_hint' => 'nimmt das schreibrecht, nicht den zugang. lesen, datenexport und löschen bleiben offen. die begründung geht im wortlaut an das konto.',
        'suspend_days' => 'dauer in tagen',
        'suspend_days_hint' => 'leer lassen sperrt unbefristet.',
        'suspend_reason' => 'begründung der sperre',
        'suspended' => ':pseudonym kann vorerst nicht mehr schreiben.',
        'already_suspended' => 'dieses konto ist bereits gesperrt, bis :datum.',
        'already_suspended_permanent' => 'dieses konto ist unbefristet gesperrt.',
        'no_account' => 'hinter diesem inhalt steht kein konto mehr.',
        'author' => 'schreibendes konto',
    ],

    /*
     * Die eigene Sperre.
     *
     * Der Text nennt Grund und Dauer und sagt in einem Satz, was weiterhin
     * geht. Eine Sperrseite ohne diesen Satz liest sich wie das Ende des
     * Kontos - und die Betroffenenrechte sind gerade nicht gesperrt.
     */
    'suspension' => [
        'title' => 'dein konto kann vorerst nicht schreiben',
        'reason' => 'begründung',
        'until' => 'die sperre endet am :datum.',
        'permanent' => 'die sperre ist unbefristet.',
        'still_possible' => 'lesen kannst du weiterhin. der export deiner daten und das löschen deines kontos bleiben ebenfalls offen.',
        'appeal' => 'hältst du die maßnahme für falsch, wende dich an die kontaktstelle. der weg zu den gerichten steht unabhängig davon offen.',
    ],

    /*
     * Was an der Stelle eines entfernten Inhalts steht.
     *
     * Kein Platzhaltertext, der so tut, als stünde dort noch etwas: die
     * Notiz sagt, dass entfernt wurde, und sonst nichts. Der Grund steht
     * nicht dabei - er ginge die Lesenden nichts an und wäre ohne den
     * entfernten Text ohnehin nicht einzuordnen.
     */
    'removed' => [
        'post' => 'dieser beitrag wurde nach einer meldung entfernt. die antworten darunter bleiben stehen.',
        'comment' => 'diese antwort wurde nach einer meldung entfernt.',
    ],

    /*
     * Blockieren (A3, seit dem 26. August 2026).
     *
     * Der Ton ist bewusst nüchtern und ohne Wertung über die blockierte
     * Person: die Blockade ist eine Entscheidung des lesenden Kontos, keine
     * Feststellung über jemanden.
     *
     * Und die Notiz sagt, dass etwas ausgeblendet ist, statt die Stelle
     * kommentarlos zu übergehen. Ein Thread mit unsichtbaren Lücken ist
     * schwerer zu lesen als einer, der seine Lücken benennt - besonders
     * hier, wo die Antwortkette die Aussage ist.
     */
    'blocked' => [
        'action' => 'blockieren',
        'undo' => 'blockade aufheben',
        'comment' => 'diese antwort ist ausgeblendet, weil du das konto blockiert hast.',
        'post' => 'dieser beitrag ist ausgeblendet, weil du das konto blockiert hast.',
        'confirm' => 'du siehst beiträge und antworten dieses kontos dann nicht mehr, und es kann nicht mehr auf deine beiträge antworten. das konto erfährt davon nichts.',
        'blocked_you' => 'auf diesen beitrag kannst du nicht antworten.',
        'self' => 'sich selbst kann man nicht blockieren.',

        /*
         * Der Hinweis, dass Blockieren keine Meldung ersetzt. Er steht
         * neben dem Knopf, weil die Verwechslung sonst der Normalfall ist:
         * beides fühlt sich an wie "damit muss ich mich nicht befassen",
         * aber nur eines davon führt zu einer Prüfung.
         */
        'not_a_report' => 'geht es um rechtswidrige inhalte, melde sie - blockieren wird nicht geprüft.',
    ],

    /*
     * Meldeverfahren nach Art. 16 DSA.
     *
     * Der Ton ist hier nüchterner als sonst auf der Seite und das mit
     * Absicht: wer etwas meldet, soll nicht raten müssen, was als Nächstes
     * passiert. Kein Versprechen auf ein bestimmtes Ergebnis, keine
     * Beschwichtigung.
     *
     * "widerspruch" heißt auf klatxt eine Bewertung. Deshalb steht hier
     * nirgends "melden, wenn du widersprichst" - gemeldet wird, was
     * rechtswidrig ist, nicht, was einem nicht passt. Der Hinweistext sagt
     * genau das.
     */
    'report' => [
        'link' => 'melden',
        'title' => 'inhalt melden',
        'submit' => 'meldung abschicken',
        'cancel' => 'zurück, ohne zu melden',

        'intro' => 'hier meldest du inhalte, die gegen geltendes recht verstoßen. eine meldung ist kein widerspruch: wenn du anderer meinung bist, antworte im thread oder bewerte den beitrag.',

        'reported_content' => 'gemeldeter inhalt',

        'category' => 'worum geht es',
        'reason' => 'begründung',
        'reason_hint' => 'beschreibe, was an diesem inhalt rechtswidrig ist. je genauer, desto schneller lässt sich das prüfen. mindestens :min zeichen.',

        'email' => 'e-mail-adresse für die rückmeldung',
        'email_hint' => 'freiwillig. ohne adresse können wir dir die entscheidung nicht mitteilen - die meldung wird trotzdem geprüft.',
        'email_from_account' => 'du bist angemeldet - die entscheidung geht an die adresse deines kontos.',
        'email_account_note' => 'die entscheidung geht an die adresse deines kontos.',

        'notice' => 'jede meldung wird geprüft. gibst du eine adresse an, bekommst du die entscheidung mit begründung. missbräuchliche meldungen können zur sperrung führen.',

        'received' => 'deine meldung ist eingegangen. vorgangsnummer: :reference',

        'categories' => [
            'illegal_content' => 'rechtswidriger inhalt',
            'hate_speech' => 'volksverhetzung',
            'harassment' => 'beleidigung oder bedrohung',
            'copyright' => 'urheberrechtsverletzung',
            'personal_data' => 'persönliche daten',
            'other' => 'etwas anderes',
        ],
    ],

    /*
     * Bewerten.
     *
     * Die Schlüssel heißen wie die Werte in der Datenbank - like und dislike.
     * Sichtbar bleibt Deutsch: A2 legt die Oberflächensprache fest, A13 die
     * Codesprache, und beides gilt gleichzeitig. Wer hier "Like" hinschreibt,
     * ändert eine Produktregel, nicht nur ein Wort.
     */
    /*
     * Die Blätterleiste unter langen Strängen.
     *
     * Gezählt werden Seiten, nicht Antworten: eine Seite ist eine Menge
     * vollständiger Stränge, und wie viele Antworten darin stehen, schwankt.
     * "seite 2 von 3" ist deshalb die ehrliche Angabe.
     */
    'comments' => [
        'pagination' => 'weitere antworten',
        'previous' => '← vorherige seite',
        'next' => 'nächste seite →',
        'page_of' => 'seite :seite von :seiten',
    ],

    'vote' => [
        'like' => 'zustimmung',
        'dislike' => 'widerspruch',

        /*
         * Das Bewertungsfenster.
         *
         * Der Ton nennt einen Zeitpunkt und drängt nicht - so verlangt es
         * E7 in der Fassung vom 8. August 2026. Kein "nur noch", kein
         * "letzte chance", keine Sekunden. "antworten weiterhin möglich"
         * steht bewusst im selben Satz wie der Abschluss: geschlossen wird
         * die Bewertung, nicht die Diskussion, und wer nur das erste Wort
         * liest, soll trotzdem das Richtige verstehen.
         */
        'closed' => 'bewertung abgeschlossen, antworten weiterhin möglich.',
        'final' => 'endstand',
        'remaining' => 'bewertbar noch :dauer',
        'closes_at' => 'bewertbar bis :zeitpunkt',
        'too_late' => 'das bewertungsfenster ist geschlossen.',

        // Textäquivalent der eigenen Stimme nach Abschluss. Vorher sagt
        // aria-pressed dasselbe; danach gibt es nichts mehr zu drücken.
        'own_final' => 'deine stimme',

        /*
         * Die Einheiten der Restzeit. Sie stehen hier und nicht im
         * JavaScript: auch ein Wort, das ein Skript einsetzt, ist ein
         * nutzersichtbarer String (E3). Singular und Plural durch einen
         * senkrechten Strich getrennt - das Modul wählt danach.
         */
        'units' => [
            'day' => 'tag|tage',
            'hour' => 'stunde|stunden',
            'minute' => 'minute|minuten',

            // Seit dem 8. August 2026. E7 hat den Verzicht auf die
            // Sekundenanzeige zwei Tage lang getragen und gibt ihn dort
            // ausdrücklich auf - mitsamt der Feststellung, was das aus der
            // Anzeige macht.
            'second' => 'sekunde|sekunden',
        ],

        // Der ausgeglichene Stand. Wird berechnet, nicht abgegeben - deshalb
        // steht hier kein Knopftext, sondern eine Zustandsbeschreibung.
        'equal' => 'ausgeglichen',

        // Die Zähleinheit unter dem Balken. Als Auswahlform, damit "1
        // bewertung" nicht im Plural steht.
        'ratings' => '{1} :count bewertung|[2,*] :count bewertungen',

        // Steht unter einem Balken ohne Stimmen. Kein "0 % Widerspruch":
        // eine Null zu behaupten, wo keine Meinung vorliegt, wäre eine
        // erfundene Zahl (E7).
        'none_yet' => 'noch keine bewertungen.',

        'withdraw' => 'zurücknehmen',
        'liked' => 'zustimmung vermerkt.',
        'disliked' => 'widerspruch vermerkt.',
        'withdrawn' => 'stimme zurückgenommen.',
        'login_hint' => 'anmelden, um zu bewerten.',
        'verify_hint' => 'adresse bestätigen, um zu bewerten.',
    ],

    /*
     * Sortierung.
     *
     * Die Schlüssel heißen wie die Werte in config/klatxt.php. "umstritten"
     * ist der Ausgangszustand und steht deshalb oben - nicht als eine Option
     * unter mehreren, sondern als das, was die Liste ohne Zutun zeigt.
     */
    'sort' => [
        'label' => 'sortierung',
        'apply' => 'anwenden',
        'umstritten' => 'umstritten',
        'neu' => 'neu',
        'alt' => 'alt',
        'like' => 'zustimmung',
        'dislike' => 'widerspruch',

        // Der zweite Wähler links: nicht Sortierung, sondern Ausschnitt.
        'topic_label' => 'thema',
        'all_topics' => 'alle themen',
    ],

    /*
     * Suche.
     *
     * Personen erscheinen mit Pseudonym und Verlinkung, sonst nichts. Eine
     * Trefferliste mit Beitragszahl daneben wäre eine Bestenliste unter
     * anderem Namen (A3).
     */
    /*
     * Das Archiv.
     *
     * "beiträge, deren stand feststeht" und nicht "alte beiträge": das
     * Archiv ist keine Resterampe, sondern die Sammlung der fertigen
     * Ergebnisse. Genau die sind das, was zitiert wird.
     */
    /*
     * Folgen.
     *
     * Nüchtern und ohne Zahl - und ohne Meldung nach dem Klick: was gilt,
     * steht auf dem Knopf. "folgen" heißt, du folgst nicht; "nicht mehr
     * folgen" heißt, du folgst.
     */
    'follow' => [
        'follow' => 'folgen',
        'unfollow' => 'nicht mehr folgen',
        'following' => 'du folgst diesem konto',
    ],

    'archive' => [
        'title' => 'archiv',
        'lead' => 'beiträge, deren stand feststeht.',
        'empty' => 'noch nichts abgeschlossen.',

        // Steht auf der Startseite, wenn gerade nichts zur Bewertung offen
        // ist. Nennt den Zustand und nicht das Fehlen: die Ergebnisse sind
        // da, sie stehen nur fest.
        'home_fallback' => 'zurzeit steht nichts zur bewertung offen. hier stehen die beiträge, deren stand feststeht.',
    ],

    'search' => [
        'label' => 'suchen',
        'placeholder' => 'suchen',

        // Der Knopf ist nur noch optisch weg, nicht aus dem Markup:
        // abgeschickt wird mit der Eingabetaste, aber Schaltersteuerung und
        // Sprachausgabe brauchen ein Bedienelement, das sie ansteuern können.
        // Deshalb "suche starten" und nicht "los" - allein vorgelesen sagt
        // "los" nicht, wohin.
        'submit' => 'suche starten',
        'title' => 'suche',
        'invite' => 'gib mindestens :min zeichen ein.',
        'too_short' => 'mindestens :min zeichen - kürzere begriffe treffen fast alles.',
        'none' => 'nichts gefunden zu :begriff.',
        'none_hint' => 'ein anderer begriff, oder schau in den themen nach.',
        'results' => '{0} keine treffer|{1} :count treffer|[2,*] :count treffer',
        'group_posts' => 'beiträge',
        'group_comments' => 'antworten',
        'group_topics' => 'themen',
        'group_people' => 'konten',
    ],

    /*
     * Darstellung. Die Beschriftung ändert sich nicht mit dem Zustand - den
     * sagt aria-pressed. Ein Schalter, dessen Aufschrift mitwandert, sagt
     * einer Sprachausgabe zwei Dinge gleichzeitig.
     */
    'theme' => [
        'dark' => 'dunkel',
    ],

    'stance' => [
        'agree' => 'zustimmung',
        'dissent' => 'widerspruch',
        'question' => 'nachfrage',
        'badge' => 'gegenrede',
    ],

    /*
     * Navigation. Die Beschriftungen stehen hier und nicht inline, weil
     * aria-label ebenso ein nutzersichtbarer Text ist wie ein Knopf - nur
     * dass ihn andere Leute lesen.
     */
    'nav' => [
        // Kein "Sie befinden sich hier": A2 kennt nur das Du, und eine
        // Sprachausgabe liest diesen Text genauso vor wie jeden anderen.
        'breadcrumb' => 'navigationspfad',
        'topics' => 'themen',
        'home' => 'klatxt',

        // Der Knopf im Kopf. Das Zeichen davor ist für die Sprachausgabe
        // ausgeblendet - drei Striche sind kein Wort.
        'menu' => 'menü',
        'profile' => 'profil',

        // Der Weg in die eigenen Einstellungen. Steht im Menü und nicht
        // mehr als Reiter über den eigenen Listen - dort war es das
        // einzige, was keine Liste zeigt.
        'account' => 'konto',

        'write' => 'schreiben',
    ],

    /*
     * Fehlermeldungen der API (A9).
     *
     * Diese Texte sind ausdruecklich NICHT der Vertrag - der ist der Code
     * daneben ("email_unverified", "consent_required", ...). Sie duerfen
     * sich jederzeit aendern; ein Client, der auf sie prueft, bricht beim
     * naechsten Wortwechsel.
     *
     * Trotzdem stehen sie hier und nicht als Literal im Controller: sie
     * sind nutzersichtbar, sobald eine App sie anzeigt, und damit gilt A2 -
     * deutsch, klein, sachlich, ohne Ausrufezeichen.
     */
    'api' => [
        'unauthenticated' => 'dafür brauchst du ein gültiges token.',
        'forbidden' => 'das darfst du nicht.',
        'not_found' => 'das gibt es hier nicht.',
        'gone' => 'das gab es, es ist endgültig weg.',
        'validation_failed' => 'die eingaben stimmen so nicht.',
        'too_many_requests' => 'zu viele anfragen. versuch es später noch einmal.',
        'server_error' => 'da ist etwas schiefgegangen. wir haben es protokolliert.',
        'method_not_allowed' => 'diese methode geht auf dieser adresse nicht.',

        'email_unverified' => 'bestätige zuerst deine adresse - dann kannst du schreiben.',
        'consent_required' => 'die rechtstexte haben sich geändert. stimm ihnen im browser erneut zu.',
        'account_suspended' => 'dein konto ist gesperrt. die begründung steht unter /gesperrt.',

        'login_failed' => 'e-mail oder passwort stimmt nicht.',
        'password_wrong' => 'das passwort stimmt nicht.',

        'query_too_short' => 'die suche braucht mindestens :min zeichen.',
        'cannot_follow_self' => 'sich selbst kann man nicht folgen.',

        'vote_not_yours' => 'das ist nicht deine stimme.',
        'not_votable' => 'darüber lässt sich nicht abstimmen.',
        'draft_no_comments' => 'auf einen entwurf wird nicht geantwortet.',
        'post_not_editable' => 'diesen beitrag kannst du nicht bearbeiten.',
    ],

];
