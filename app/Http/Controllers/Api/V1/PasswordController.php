<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Validation\AccountRules;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Passwort vergessen und neu setzen - fuer Apps.
 *
 * Ohne diese beiden Endpunkte ist ein vergessenes Passwort in der App
 * endgueltig: das Web haette einen Weg, die App keinen, und dieselbe
 * Person kaeme im Browser wieder hinein und in der App nicht. Genau die
 * zweite Wahrheit, die A9 ausschliesst.
 */
class PasswordController extends Controller
{
    /**
     * Reset-Link anfordern.
     *
     * Die Antwort ist immer dieselbe, egal ob es die Adresse gibt - sonst
     * wird der Endpunkt zum Verzeichnis registrierter Adressen. Dieselbe
     * Zurueckhaltung wie im Web (PasswordResetController::email).
     */
    public function forgot(Request $request): JsonResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $request->validate(['email' => ['required', 'string', 'email:rfc']]);

        $status = Password::sendResetLink($request->only('email'));

        /*
         * Die Drosselung ist die eine Ausnahme: sie muss durchschlagen,
         * sonst laeuft ein Client in eine Schleife, weil ihm jeder Versuch
         * als Erfolg gemeldet wird.
         */
        if ($status === Password::RESET_THROTTLED) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        return response()->json([
            'data' => [
                'sent' => true,
                'message' => __(Password::RESET_LINK_SENT),
            ],
        ]);
    }

    /**
     * Passwort mit dem Token aus der Mail neu setzen.
     *
     * Der Link in der Mail fuehrt auf die Weboberflaeche. Die App kann den
     * Token entweder per Universal Link abfangen oder ihn eintippen lassen -
     * beides landet hier.
     */
    public function reset(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email:rfc'],
            'password' => AccountRules::password(),
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                /*
                 * Alle Token widerrufen - dasselbe Argument wie beim
                 * remember_token im Web: wer sein Passwort zuruecksetzt,
                 * tut das oft, weil ein fremdes Geraet Zugriff hatte. Ein
                 * Bearer-Token, das den Reset ueberlebt, waere genau der
                 * Zugang, den er schliessen soll.
                 */
                $user->tokens()->delete();

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        return response()->json([
            'data' => [
                'reset' => true,

                /*
                 * Kein neues Token in der Antwort: nach dem Zuruecksetzen
                 * meldet man sich an. Ein Endpunkt, der ohne Anmeldung ein
                 * gueltiges Token ausgibt, waere ein zweiter Login-Weg mit
                 * einem Geheimnis aus einer Mail.
                 */
                'message' => __($status),
            ],
        ]);
    }
}
