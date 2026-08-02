<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

/**
 * Der Widerspruch gegen die Reichweitenmessung.
 *
 * Kein Einwilligungsbanner, sondern ein Widerspruch: gemessen wird
 * cookiefrei und serverseitig, und wer das nicht will, schaltet es unter
 * /einstellungen ab. Ob dieser Weg § 25 Abs. 1 TDDDG vollstaendig entgeht,
 * ist eine Rechtsfrage und keine technische - sie steht als
 * TODO(entscheidung) in docs/matomo-betrieb.md und wird hier nicht
 * beantwortet.
 *
 * Ein First-Party-Cookie, weil auch Gaeste widersprechen koennen muessen.
 * Es traegt nur einen Wert und keinen Zeitstempel: anders als bei einer
 * Einwilligung gibt es hier nichts nachzuweisen - der Widerspruch wirkt
 * oder er wirkt nicht, und das sieht man daran, ob getrackt wird.
 */
final class AnalyticsOptOut
{
    private const AKTIV = 'aus';

    /** Ob diese Person der Messung widersprochen hat. */
    public static function active(Request $request): bool
    {
        return $request->cookie(self::cookieName()) === self::AKTIV;
    }

    /**
     * Ob ueberhaupt gemessen werden kann: Schalter, Adresse und Site-ID.
     *
     * Ohne eines davon entsteht kein Job. Ein Tracking-Aufruf ins Leere
     * kostet eine Queue-Verarbeitung und liefert nichts.
     */
    public static function measurementConfigured(): bool
    {
        return (bool) config('analytics.enabled')
            && is_string(config('analytics.matomo.url'))
            && config('analytics.matomo.url') !== ''
            && config('analytics.matomo.site_id') !== null;
    }

    public static function cookieFor(bool $widerspruch): SymfonyCookie
    {
        if (! $widerspruch) {
            return Cookie::forget(self::cookieName());
        }

        return Cookie::make(
            name: self::cookieName(),
            value: self::AKTIV,
            minutes: (int) config('analytics.opt_out.lifetime_days') * 24 * 60,
            secure: true,
            httpOnly: false,
            sameSite: 'Lax',
        );
    }

    public static function cookieName(): string
    {
        return (string) config('analytics.opt_out.cookie');
    }
}
