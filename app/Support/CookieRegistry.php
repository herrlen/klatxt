<?php

declare(strict_types=1);

namespace App\Support;

use App\Http\Controllers\ThemeController;

/**
 * Jedes Cookie, das klatxt setzt - an einer Stelle.
 *
 * Grundlage fuer den Nachweis nach § 25 Abs. 2 TDDDG: ohne Einwilligung
 * duerfen nur Speicherungen gesetzt werden, die unbedingt erforderlich
 * sind, damit der ausdruecklich gewuenschte Dienst funktioniert. Der
 * Nachweis ist die Liste, nicht die Behauptung.
 *
 * Die Werte werden aus der Konfiguration gelesen und nicht abgeschrieben:
 * eine Lebensdauer, die im Nachweis anders steht als im Cookie, ist
 * schlimmer als kein Nachweis.
 *
 * Wer ein Cookie ergaenzt, ergaenzt es hier - sonst faellt es im Audit
 * durch, und der Test in RechtstexteTest schlaegt an.
 */
final class CookieRegistry
{
    /**
     * @return list<array{name: string, zweck: string, lebensdauer: string, notwendig: bool, grund: string}>
     */
    public static function all(): array
    {
        $sitzungMinuten = (int) config('session.lifetime');

        return [
            [
                'name' => (string) config('session.cookie'),
                'zweck' => 'Haelt die Sitzung. Ohne sie gibt es keine Anmeldung.',
                'lebensdauer' => $sitzungMinuten.' Minuten',
                'notwendig' => true,
                'grund' => '§ 25 Abs. 2 Nr. 2 TDDDG: ohne Sitzung kein angemeldeter Dienst.',
            ],
            [
                'name' => 'XSRF-TOKEN',
                'zweck' => 'CSRF-Schutz fuer jedes Formular.',
                'lebensdauer' => $sitzungMinuten.' Minuten',
                'notwendig' => true,
                'grund' => '§ 25 Abs. 2 Nr. 2 TDDDG: Schutz des Dienstes vor fremden Formularabsendungen.',
            ],
            [
                'name' => ThemeController::COOKIE,
                'zweck' => 'Die gewaehlte helle oder dunkle Darstellung.',
                'lebensdauer' => '365 Tage',
                'notwendig' => true,
                'grund' => '§ 25 Abs. 2 Nr. 2 TDDDG: speichert ausschliesslich eine ausdrueckliche Wahl der '
                    .'nutzenden Person und wird ohne diese Wahl nicht gesetzt.',
            ],
            [
                'name' => AnalyticsOptOut::cookieName(),
                'zweck' => 'Widerspruch gegen die Reichweitenmessung.',
                'lebensdauer' => (int) config('analytics.opt_out.lifetime_days').' Tage',
                'notwendig' => true,
                'grund' => '§ 25 Abs. 2 Nr. 2 TDDDG: setzt einen Widerspruch um und wird nur gesetzt, wenn '
                    .'jemand widerspricht. Ein Cookie, das eine Ablehnung speichert, kann nicht selbst '
                    .'einwilligungspflichtig sein.',
            ],
        ];
    }

    /**
     * Ob die Seite ohne Einwilligungsbanner auskommt.
     *
     * Nicht hartkodiert: sobald jemand ein Cookie eintraegt, das nicht
     * technisch notwendig ist, kippt die Antwort - und der Test merkt es
     * vor dem Merge, nicht die Aufsichtsbehoerde nach dem Launch.
     */
    public static function bannerFree(): bool
    {
        return collect(self::all())->every(fn (array $cookie): bool => $cookie['notwendig']);
    }
}
