<?php

declare(strict_types=1);

/*
 * Ueberschreibt die Vorlagen aus laravel-lang: klatxt duzt und schreibt
 * klein - auch in Fehlermeldungen.
 *
 * "failed" nennt bewusst nicht, welcher Teil falsch war. Eine Meldung wie
 * "dieses konto gibt es nicht" waere eine Auskunft darueber, welche
 * Adressen bei uns registriert sind - genau das, was man ausprobieren
 * wuerde, bevor man ein Passwort raet.
 */
return [
    'failed' => 'adresse oder passwort stimmen nicht.',
    'password' => 'das passwort stimmt nicht.',
    'throttle' => 'zu viele versuche. bitte in :seconds sekunden nochmal.',
];
