<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\RecordConsent;
use App\Exceptions\ApiProblem;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Schreibvoraussetzungen, uebersetzt fuer die API.
 *
 * Im Web sind das zwei Middlewares mit je einem Redirect: "verified" fuehrt
 * auf den Hinweis zur Adressbestaetigung, EnsureCurrentConsent auf die
 * erneute Zustimmung. Eine Weiterleitung ins HTML ist fuer eine App aber
 * keine Antwort - sie kann daraus weder erkennen, was fehlt, noch dem
 * Nutzer sagen, was zu tun ist.
 *
 * Deshalb dieselbe Regel, andere Zustellung: ein Fehlercode, den der Client
 * auswerten kann. Die Regel selbst wird hier nicht neu formuliert, sondern
 * an denselben Stellen abgefragt wie im Web (hasVerifiedEmail,
 * RecordConsent::outstanding).
 */
class ApiGuards
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        /*
         * Double-Opt-in. Dieselbe Grenze wie im Web: ohne bestaetigte
         * Adresse kein Schreibrecht - Lesen, Bewerten und die eigenen Daten
         * bleiben offen. Die Middleware haengt deshalb nur an der
         * Schreib-Gruppe, nicht an der ganzen API.
         */
        if (! $user->hasVerifiedEmail()) {
            throw ApiProblem::forbidden(
                'email_unverified',
                __('klatxt.api.email_unverified'),
            );
        }

        /*
         * Erneute Zustimmung nach einer Aenderung der Rechtstexte.
         *
         * Im Web blockiert das jede Seite; hier nur das Schreiben. Der
         * Grund ist derselbe wie bei der Ausnahmeliste im Web: Auskunft,
         * Export und Kontoloeschung duerfen daran nie scheitern - sie
         * liegen ohnehin ausserhalb dieser Gruppe.
         */
        if (RecordConsent::outstanding($user) !== []) {
            throw ApiProblem::forbidden(
                'consent_required',
                __('klatxt.api.consent_required'),
            );
        }

        return $next($request);
    }
}
