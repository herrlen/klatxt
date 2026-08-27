<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\RecordConsent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\Consent;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Anmeldung fuer Apps (A9).
 *
 * Ein Konto, zwei Wege hinein: Cookie-Sitzung im Browser, Bearer-Token in
 * der App. Die Regeln dahinter sind dieselben - wer sie hier lockerer
 * fasst, hat nicht die API erweitert, sondern das Web umgangen.
 */
class AuthController extends Controller
{
    /**
     * Registrierung.
     *
     * Konto und Einwilligungsnachweis in einer Transaktion, genau wie im
     * Web (RegisterController): ein Konto ohne Nachweis waere eine
     * Verarbeitung ohne belegbare Rechtsgrundlage.
     */
    public function register(RegisterRequest $request, RecordConsent $recordConsent): JsonResponse
    {
        $user = DB::transaction(function () use ($request, $recordConsent): User {
            $user = User::create($request->safe()->only(['pseudonym', 'email', 'password']));

            $recordConsent($user, [
                Consent::TYPE_TERMS,
                Consent::TYPE_PRIVACY,
                Consent::TYPE_AGE,
            ], $request->ip());

            return $user;
        });

        // Loest den Versand der Bestaetigungsmail aus (Double-Opt-in).
        event(new Registered($user));

        /*
         * Das Token kommt sofort, obwohl die Adresse noch unbestaetigt ist.
         *
         * Das ist die Web-Regel, nicht ihre Lockerung: dort ist man nach
         * dem Registrieren angemeldet und darf lesen, bewerten und sein
         * Konto verwalten - nur nicht schreiben. Das Schreibrecht haengt an
         * "verified.api", nicht am Token.
         *
         * Ein Token zurueckzuhalten, waere die zweite Wahrheit: dieselbe
         * Person duerfte im Browser mehr als in der App.
         */
        return $this->tokenResponse($user, $request->deviceName(), 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->string('email')->value())->first();

        /*
         * Ein Fehler fuer beide Faelle, und Hash::check laeuft auch dann,
         * wenn es das Konto nicht gibt - sonst antwortet die API auf eine
         * unbekannte Adresse messbar schneller als auf ein falsches
         * Passwort und wird damit zum Verzeichnis registrierter Adressen.
         */
        if ($user === null || ! Hash::check($request->string('password')->value(), $user->password)) {
            throw ValidationException::withMessages([
                'email' => __('klatxt.api.login_failed'),
            ]);
        }

        return $this->tokenResponse($user, $request->deviceName(), 200);
    }

    /**
     * Abmelden - genau dieses eine Token.
     *
     * Nicht alle: wer sich auf dem Telefon abmeldet, will nicht auf dem
     * Tablet mit abgemeldet werden. Alle Token widerruft nur die
     * Kontoloeschung.
     */
    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(['data' => ['revoked' => true]]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'data' => (new UserResource($request->user()))->resolve($request),
        ]);
    }

    /**
     * Die Bestaetigungsmail noch einmal schicken.
     *
     * Ohne diesen Weg ist "email_unverified" eine Sackgasse: die App
     * erfaehrt, dass die Adresse unbestaetigt ist, kann die Mail aber nicht
     * anfordern - und wer sie geloescht hat, kaeme nie zum Schreibrecht.
     *
     * Dieselbe Drosselung wie im Web (throttle:mail): der Versand an eine
     * fremde Adresse ist ein Weg, sie zuzumuellen.
     */
    public function resendVerification(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            // Kein Fehler: der Client hat vielleicht nur den Zustand nicht
            // mitbekommen. Die Antwort sagt, woran er ist.
            return response()->json(['data' => ['sent' => false, 'email_verified' => true]]);
        }

        $user->sendEmailVerificationNotification();

        return response()->json(['data' => ['sent' => true, 'email_verified' => false]]);
    }

    /**
     * Token anlegen und ausliefern.
     *
     * Der Klartext ist genau hier einmal zu sehen; gespeichert wird nur
     * sein Hash. Wer ihn verliert, meldet sich neu an - eine Funktion
     * "Token noch einmal anzeigen" kann es nicht geben.
     */
    private function tokenResponse(User $user, string $deviceName, int $status): JsonResponse
    {
        /*
         * Der Ablauf wird ausdruecklich mitgegeben und nicht der
         * Guard-Pruefung ueberlassen.
         *
         * config('sanctum.expiration') allein wuerde ein Token zwar
         * ablehnen, sobald es zu alt ist - in der Tabelle stuende aber
         * expires_at NULL, und die Antwort koennte dem Client kein Datum
         * nennen. Ein Client, der den Ablauf nicht kennt, merkt ihn am
         * ersten fehlgeschlagenen Aufruf.
         */
        $minuten = (int) config('sanctum.expiration');

        $token = $user->createToken(
            $deviceName,
            ['*'],
            $minuten > 0 ? now()->addMinutes($minuten) : null,
        );

        return response()->json([
            'data' => [
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',

                /*
                 * Der Ablaufzeitpunkt gehoert in die Antwort und wird nicht
                 * vom Client gerechnet (A9, dieselbe Ueberlegung wie beim
                 * Bewertungsfenster): ein Client, der die 60 Tage aus
                 * config/sanctum.php kennt, rechnet beim naechsten Wert
                 * falsch.
                 */
                'expires_at' => $token->accessToken->expires_at?->toAtomString(),

                'user' => (new UserResource($user))->resolve(request()),
            ],
        ], $status);
    }
}
