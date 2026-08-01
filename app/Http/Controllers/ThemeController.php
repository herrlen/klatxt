<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;

/**
 * Helle oder dunkle Darstellung.
 *
 * Bewusst serverseitig und ueber ein Formular, nicht ueber localStorage und
 * ein Skript im Kopf der Seite. Drei Gruende:
 *
 * 1. Kein Aufblitzen der falschen Darstellung. Der Server kennt die Wahl,
 *    bevor die erste Zeile HTML das Haus verlaesst, und schreibt sie ins
 *    html-Element. Es gibt keinen Moment, in dem etwas Falsches zu sehen
 *    waere - und keinen Bedarf fuer ein Inline-Skript, fuer das die CSP
 *    eine Nonce ausstellen muesste.
 *
 * 2. Der Schalter funktioniert ohne JavaScript. Ein Formular, das abgeschickt
 *    wird, ist kein Fortschritt gegenueber einem Klick - aber es ist einer
 *    gegenueber einem Schalter, der ohne Skript gar nichts tut.
 *
 * 3. Ohne getroffene Wahl bleibt das Attribut leer, und die
 *    Systemeinstellung entscheidet ueber prefers-color-scheme.
 *
 * Das Cookie ist technisch notwendig im Sinne von § 25 Abs. 2 TDDDG: es
 * speichert ausschliesslich eine vom Nutzer selbst getroffene
 * Darstellungswahl und braucht keine Einwilligung. Es gehoert in den
 * Cookie-Nachweis aus Sprint 5.
 */
class ThemeController extends Controller
{
    public const COOKIE = 'klatxt_darstellung';

    public const HELL = 'light';

    public const DUNKEL = 'dark';

    public function __invoke(Request $request): RedirectResponse
    {
        $daten = $request->validate([
            'darstellung' => ['required', Rule::in([self::HELL, self::DUNKEL, 'system'])],
        ]);

        // "system" loescht die Wahl, statt eine dritte zu speichern: danach
        // entscheidet wieder prefers-color-scheme.
        if ($daten['darstellung'] === 'system') {
            return back()->withCookie(Cookie::forget(self::COOKIE));
        }

        // Ein Jahr. Kein httpOnly noetig - hier steht nichts, was ein Skript
        // nicht ohnehin sehen duerfte -, aber sameSite lax, damit die Wahl
        // nicht von fremden Seiten aus umgeschrieben wird.
        return back()->withCookie(cookie(
            name: self::COOKIE,
            value: $daten['darstellung'],
            minutes: 60 * 24 * 365,
            secure: $request->isSecure(),
            httpOnly: false,
            sameSite: 'lax',
        ));
    }

    /**
     * Die gewaehlte Darstellung, oder null fuer "richtet sich nach dem
     * System".
     */
    public static function current(Request $request): ?string
    {
        $wahl = $request->cookie(self::COOKIE);

        return in_array($wahl, [self::HELL, self::DUNKEL], true) ? $wahl : null;
    }
}
