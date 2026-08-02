<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

/**
 * Die Einwilligung in die Reichweitenmessung.
 *
 * Sie steht in einem First-Party-Cookie und nicht in der Datenbank: eine
 * Entscheidung, die auch Gaeste treffen koennen muessen, laesst sich nicht
 * an ein Konto haengen - und ein Konto anzulegen, nur um eine Ablehnung zu
 * speichern, waere das Gegenteil von Datensparsamkeit.
 *
 * Gespeichert wird, was Art. 7 Abs. 1 DSGVO nachweisbar verlangt: der
 * Zustand, der Zeitpunkt und die Fassung des Textes, dem zugestimmt wurde.
 * Ein blosses "ja" waere kein Nachweis, sobald der Text sich einmal
 * geaendert hat - deshalb macht ein Fassungswechsel die alte Einwilligung
 * ungueltig, und es wird neu gefragt.
 *
 * Was hier NICHT steht: eine ID, eine IP, ein Zeitstempel in einer
 * serverseitigen Tabelle. Die Ablehnung ist der Normalfall und darf keinen
 * eigenen Datensatz erzeugen.
 */
final class AnalyticsConsent
{
    public const GRANTED = 'granted';

    public const DENIED = 'denied';

    /**
     * Der gespeicherte Zustand - oder null, wenn noch nicht entschieden
     * wurde oder die Entscheidung zu einer aelteren Fassung gehoert.
     */
    public static function state(Request $request): ?string
    {
        $roh = $request->cookie(self::cookieName());

        if (! is_string($roh) || $roh === '') {
            return null;
        }

        $daten = json_decode($roh, true);

        if (! is_array($daten)) {
            return null;
        }

        $zustand = $daten['state'] ?? null;
        $fassung = $daten['version'] ?? null;

        // Eine Einwilligung zu einer aelteren Fassung ist keine Einwilligung
        // zur aktuellen. Sie zaehlt als "noch nicht entschieden", nicht als
        // Ablehnung - sonst verschwaende ein Textwechsel stillschweigend
        // eine erteilte Zustimmung in ein Nein.
        if ($fassung !== self::version()) {
            return null;
        }

        return in_array($zustand, [self::GRANTED, self::DENIED], true) ? $zustand : null;
    }

    /** Ob tatsaechlich gemessen werden darf: Schalter UND Einwilligung. */
    public static function allowsMeasurement(Request $request): bool
    {
        return self::featureEnabled()
            && self::state($request) === self::GRANTED;
    }

    /** Ob ueberhaupt gefragt werden soll. */
    public static function shouldAsk(Request $request): bool
    {
        return self::featureEnabled() && self::state($request) === null;
    }

    /**
     * Der Schalter aus A8. Ohne Mess-ID bleibt die Messung aus, auch wenn
     * der Schalter an ist - ein Skript ohne Ziel laedt sonst umsonst.
     */
    public static function featureEnabled(): bool
    {
        return (bool) config('analytics.enabled')
            && is_string(config('analytics.measurement_id'))
            && config('analytics.measurement_id') !== '';
    }

    /** Setzt den Zustand. Zeitpunkt und Fassung gehen mit. */
    public static function cookieFor(string $zustand, ?string $zeitpunkt = null): SymfonyCookie
    {
        return Cookie::make(
            name: self::cookieName(),
            value: (string) json_encode([
                'state' => $zustand,
                'at' => $zeitpunkt ?? now()->toAtomString(),
                'version' => self::version(),
            ]),
            minutes: (int) config('analytics.consent.lifetime_days') * 24 * 60,
            secure: true,
            httpOnly: false,
            sameSite: 'Lax',
        );
    }

    public static function forget(): SymfonyCookie
    {
        return Cookie::forget(self::cookieName());
    }

    public static function cookieName(): string
    {
        return (string) config('analytics.consent.cookie');
    }

    public static function version(): string
    {
        return (string) config('analytics.consent.version');
    }
}
