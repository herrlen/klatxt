<?php

declare(strict_types=1);

/*
 * Eigene Texte von klatxt. Bewusst eine eigene Datei und nicht de.json:
 * de.json kommt aus laravel-lang und wird von "php artisan lang:update"
 * ueberschrieben.
 *
 * Alles klein - das ist Teil der Marke, kein Versehen.
 */
return [

    // Steht da, wo ein Pseudonym stuende, wenn das Konto noch existierte.
    'deleted_author' => '[geloescht]',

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

];
