<?php

declare(strict_types=1);

/*
 * Ueberschreibt die Vorlagen aus laravel-lang.
 *
 * "user" und "sent" sagen bewusst dasselbe: wir bestaetigen den Versand,
 * ohne zu verraten, ob es zu dieser Adresse ein Konto gibt. Sonst waere
 * das Formular zum Zuruecksetzen ein Werkzeug, um Adressen abzufragen.
 */
return [
    'reset' => 'das passwort ist gesetzt.',
    'sent' => 'wenn es zu dieser adresse ein konto gibt, ist die mail unterwegs.',
    'throttled' => 'bitte kurz warten, bevor du es nochmal versuchst.',
    'token' => 'dieser link ist abgelaufen oder wurde schon benutzt.',
    'user' => 'wenn es zu dieser adresse ein konto gibt, ist die mail unterwegs.',
];
