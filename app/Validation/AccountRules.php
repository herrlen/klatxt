<?php

declare(strict_types=1);

namespace App\Validation;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Die Regeln fuer Konten an einer Stelle - Registrierung, Passwort-Reset
 * und die spaetere API lesen dieselben Werte.
 */
final class AccountRules
{
    /**
     * Pseudonyme sind slug-faehig: sie sollen unveraendert in einer
     * Profil-URL stehen koennen. Deshalb nur Kleinbuchstaben, Ziffern,
     * Binde- und Unterstrich, und weder am Anfang noch am Ende ein
     * Trennzeichen.
     *
     * Bewusst kein Punkt und kein Leerzeichen: "max.mustermann" und
     * "Max Mustermann" sehen aus wie Klarnamen, und genau die wollen wir
     * hier nicht einsammeln.
     *
     * @return array<int, mixed>
     */
    public static function pseudonym(?int $ignoreUserId = null): array
    {
        $min = (int) config('klatxt.account.pseudonym.min');
        $max = (int) config('klatxt.account.pseudonym.max');

        return [
            'required',
            'string',
            "min:{$min}",
            "max:{$max}",
            'regex:/^[a-z0-9]([a-z0-9_-]*[a-z0-9])?$/',
            Rule::unique('users', 'pseudonym')->ignore($ignoreUserId),
        ];
    }

    /**
     * @return array<int, mixed>
     */
    public static function email(?int $ignoreUserId = null): array
    {
        return [
            'required',
            'string',
            // "dns" wuerde beim Registrieren einen DNS-Request ausloesen
            // und die Anmeldung an der Erreichbarkeit eines fremden
            // Nameservers aufhaengen. Ob die Adresse existiert, klaert
            // ohnehin erst das Double-Opt-in.
            'email:rfc',
            'max:254',
            Rule::unique('users', 'email')->ignore($ignoreUserId),
        ];
    }

    /**
     * Laenge statt Zeichenklassen: erzwungene Sonderzeichen fuehren zu
     * "Passwort1!" und nicht zu besseren Passwoertern. Die Mindestlaenge
     * steht in AppServiceProvider::registerPasswordRules().
     *
     * @return array<int, mixed>
     */
    public static function password(): array
    {
        return ['required', 'string', 'confirmed', Password::defaults()];
    }
}
