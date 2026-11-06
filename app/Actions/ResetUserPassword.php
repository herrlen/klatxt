<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Setzt ein neues Passwort und schliesst jeden bestehenden Zugang.
 *
 * Wer sein Passwort zuruecksetzt, tut das oft, weil ein fremdes Geraet
 * Zugriff hatte. Deshalb fallen hier alle drei Wege weg, ueber die ein
 * solches Geraet angemeldet bleiben koennte:
 *
 *   remember_token  - "angemeldet bleiben" im Browser
 *   sessions        - laufende Web-Sitzungen
 *   Zugriffstoken   - die App (Sanctum)
 *
 * Bis zum 6. November 2026 stand das in beiden Controllern einzeln, und
 * jeder raeumte nur seinen Teil: ein Reset ueber die Website liess die
 * App-Token stehen, einer ueber die App die Web-Sitzungen. Dieselbe
 * Handlung hatte damit zwei Ergebnisse, je nachdem, welchen Knopf jemand
 * gedrueckt hat. Sie steht jetzt an der einen Stelle, die beide Wege
 * gemeinsam haben - so wie die Kontoloeschung in DeleteUserAccount.
 */
class ResetUserPassword
{
    public function __invoke(User $user, string $password): void
    {
        DB::transaction(function () use ($user, $password): void {
            $user->forceFill([
                'password' => $password,
                'remember_token' => Str::random(60),
            ])->save();

            $user->tokens()->delete();

            // Nur die Datenbank-Sitzungen kennen ihr Konto. Laeuft die
            // Sitzung ueber einen anderen Treiber, bleibt es beim neuen
            // remember_token - eine Redis-Sitzung laesst sich nicht nach
            // Konto finden.
            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))
                    ->table((string) config('session.table', 'sessions'))
                    ->where('user_id', $user->id)
                    ->delete();
            }
        });

        event(new PasswordReset($user));
    }
}
