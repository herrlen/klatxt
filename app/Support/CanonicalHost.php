<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Der eine Host, unter dem klatxt gelesen wird.
 *
 * Abgeleitet aus APP_URL und nicht als zweiter Wert gepflegt: aus APP_URL
 * entstehen ohnehin Canonical-Pruefungen, die Sonde und die Adresse im
 * OG-Bild. Ein zweiter Eintrag fuer denselben Sachverhalt waere eine zweite
 * Wahrheit, die irgendwann von der ersten abweicht.
 *
 * Die App ist bei mittwald unter mehr als einem Namen erreichbar - mindestens
 * unter dem Standard-Host p-dlpp78.project.space, den jedes Projekt bekommt.
 * Im Oktober 2026 kam ein grosser Teil der gezaehlten Aufrufe ueber genau
 * diesen Namen (docs/matomo-betrieb.md, "Bot-Filter und Host").
 */
final class CanonicalHost
{
    /** Der kanonische Host, kleingeschrieben, ohne Port. */
    public static function host(): string
    {
        return self::normalisieren((string) parse_url((string) config('app.url'), PHP_URL_HOST));
    }

    /** Schema und Host, ohne abschliessenden Schraegstrich. */
    public static function root(): string
    {
        $schema = (string) (parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https');

        return $schema.'://'.self::host();
    }

    /** Kam die Anfrage ueber den kanonischen Host? */
    public static function matches(Request $request): bool
    {
        $host = self::host();

        return $host !== '' && self::normalisieren($request->getHost()) === $host;
    }

    /**
     * Sollen fremde Hosts auf den kanonischen umgeleitet werden?
     *
     * Ohne ermittelbaren Host nie - eine Weiterleitung auf "https://" waere
     * eine kaputte Seite statt einer doppelten.
     */
    public static function enforced(): bool
    {
        return (bool) config('seo.canonical_host.redirect') && self::host() !== '';
    }

    private static function normalisieren(string $host): string
    {
        return rtrim(mb_strtolower($host), '.');
    }
}
