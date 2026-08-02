<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Die Nonce der laufenden Anfrage.
 *
 * Eine Zufallszahl je Anfrage, die im CSP-Header und an jedem
 * Inline-Skript steht. Sie ist der Grund, warum die Richtlinie ohne
 * 'unsafe-inline' auskommt: erlaubt ist nur Inline-Code, der die Nonce
 * dieser einen Anfrage kennt - und die kennt eingeschleuster Code nicht.
 *
 * Bewusst ein einfacher statischer Halter und kein Container-Binding:
 * gebraucht wird sie an genau zwei Stellen, und ein Service, den man erst
 * aufloesen muss, macht aus zwei Zeilen Blade eine Abhaengigkeit.
 */
final class Nonce
{
    private static ?string $wert = null;

    public static function generate(): string
    {
        return self::$wert = Str::random(24);
    }

    /**
     * Die Nonce der laufenden Anfrage. Erzeugt eine, falls die Middleware
     * nicht lief - etwa in einem Test, der eine View direkt rendert. Lieber
     * eine gueltige Nonce ohne passenden Header als ein leeres Attribut,
     * das im Browser jedes Inline-Skript blockiert.
     */
    public static function value(): string
    {
        return self::$wert ??= Str::random(24);
    }

    /** Nur fuer Tests: setzt den Halter zurueck. */
    public static function reset(): void
    {
        self::$wert = null;
    }
}
