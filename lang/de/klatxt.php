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
    'home' => [
        'subline' => 'wir reden klatxt - deine meinung zählt',
    ],

    /*
     * Reichweitenmessung.
     *
     * Zustimmen und Ablehnen stehen als gleichwertige Sätze nebeneinander -
     * keine Formulierung, die eine der beiden Antworten näherlegt, kein
     * "notwendig" gegen "optional", kein vorausgewähltes Häkchen. Wenn eine
     * Einwilligung freiwillig sein soll, darf der Text sie nicht schon
     * vorwegnehmen.
     *
     * Ändert sich einer dieser Texte inhaltlich, wird die Fassungsnummer in
     * config/analytics.php erhöht - dann wird neu gefragt, statt eine
     * Zustimmung zu einem anderen Text weiterzuverwenden.
     */
    'analytics' => [
        'title' => 'reichweitenmessung',
        'body' => 'wir würden gern zählen, welche seiten aufgerufen werden. '
            .'dafür lädt google analytics und setzt cookies. ohne deine '
            .'zustimmung passiert nichts davon - klatxt funktioniert '
            .'vollständig ohne.',
        'accept' => 'zustimmen',
        'decline' => 'ablehnen',
        'granted_notice' => 'messung eingeschaltet.',
        'denied_notice' => 'messung ausgeschaltet.',

        // Im Fuß und auf der Kontoseite, je nach aktuellem Stand.
        'revoke' => 'messung widerrufen',
        'allow' => 'messung erlauben',
        'state_granted' => 'messung ist eingeschaltet',
        'state_denied' => 'messung ist ausgeschaltet',

        // Verweis auf den Text, in dem die Einzelheiten stehen.
        'details' => 'einzelheiten stehen in der datenschutzerklärung',
    ],

    // Rückfrage vor einer Handlung, die sich nicht rückgängig machen lässt.
    'draft' => [
        'confirm_delete' => 'entwurf löschen? das lässt sich nicht rückgängig machen.',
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
     * Bewerten.
     *
     * Die Schlüssel heißen wie die Werte in der Datenbank - like und dislike.
     * Sichtbar bleibt Deutsch: A2 legt die Oberflächensprache fest, A13 die
     * Codesprache, und beides gilt gleichzeitig. Wer hier "Like" hinschreibt,
     * ändert eine Produktregel, nicht nur ein Wort.
     */
    'vote' => [
        'like' => 'zustimmung',
        'dislike' => 'widerspruch',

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
        'like' => 'zustimmung',
        'dislike' => 'widerspruch',
    ],

    /*
     * Suche.
     *
     * Personen erscheinen mit Pseudonym und Verlinkung, sonst nichts. Eine
     * Trefferliste mit Beitragszahl daneben wäre eine Bestenliste unter
     * anderem Namen (A3).
     */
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
        'write' => 'schreiben',
    ],

];
