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

    'vote' => [
        'agree' => 'zustimmung',
        'dissent' => 'widerspruch',
        'withdraw' => 'zurücknehmen',
        'agreed' => 'zustimmung vermerkt.',
        'dissented' => 'widerspruch vermerkt.',
        'withdrawn' => 'stimme zurückgenommen.',
        'login_hint' => 'anmelden, um zu bewerten.',
        'verify_hint' => 'adresse bestätigen, um zu bewerten.',
    ],

    'stance' => [
        'agree' => 'zustimmung',
        'dissent' => 'widerspruch',
        'question' => 'nachfrage',
        'badge' => 'gegenrede',
    ],

];
