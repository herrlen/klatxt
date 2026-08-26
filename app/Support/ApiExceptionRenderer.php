<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\ApiProblem;
use App\Exceptions\VotingClosed;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

/**
 * Uebersetzt jede Ausnahme in das Fehlerformat aus A9.
 *
 * Der Vertrag gilt fuer jede Antwort, auch fuer 404 und 500 - genau die
 * beiden Faelle, die sonst als HTML-Seite oder als Laravel-Standard-JSON
 * herausfallen und einen Client zum Raten zwingen.
 *
 * Die Codes sind stabil. Sie umzubenennen ist ein Breaking Change und
 * gehoert in eine v2, nicht in ein Patch-Release.
 */
final class ApiExceptionRenderer
{
    public static function render(Throwable $e, Request $request): JsonResponse
    {
        /*
         * Die Faelle mit eigenem Code zuerst: ein 403 kann
         * "email_unverified", "consent_required" oder "account_suspended"
         * bedeuten, und der Client muss unterscheiden koennen - dreimal
         * "forbidden" waere fuer ihn dieselbe Sackgasse.
         */
        if ($e instanceof ApiProblem) {
            return self::antwort($e->errorCode(), $e->getMessage(), $e->status(), $e->fields());
        }

        if ($e instanceof VotingClosed) {
            return self::antwort(VotingClosed::CODE, __('klatxt.vote.too_late'), 422);
        }

        if ($e instanceof ValidationException) {
            return self::antwort(
                'validation_failed',
                __('klatxt.api.validation_failed'),
                422,
                /** @var array<string, list<string>> */
                $e->errors(),
            );
        }

        if ($e instanceof AuthenticationException) {
            return self::antwort('unauthenticated', __('klatxt.api.unauthenticated'), 401);
        }

        if ($e instanceof AuthorizationException) {
            return self::antwort('forbidden', __('klatxt.api.forbidden'), 403);
        }

        /*
         * Eine fehlgeschlagene Modellbindung ist fuer den Client dasselbe
         * wie eine unbekannte Adresse: es gibt das Ding nicht. Welches
         * Model gefehlt hat, geht ihn nichts an - der Standardtext von
         * Laravel nennt den Klassennamen und damit eine Interna.
         */
        if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
            return self::antwort('not_found', __('klatxt.api.not_found'), 404);
        }

        if ($e instanceof MethodNotAllowedHttpException) {
            return self::antwort('method_not_allowed', __('klatxt.api.method_not_allowed'), 405);
        }

        if ($e instanceof TooManyRequestsHttpException) {
            $antwort = self::antwort('too_many_requests', __('klatxt.api.too_many_requests'), 429);

            /*
             * Retry-After weitergeben, wenn der Limiter ihn gesetzt hat.
             * A9 verlangt vom Client Backoff statt sofortigem Retry - ohne
             * diese Angabe muesste er die Wartezeit raten.
             */
            foreach ($e->getHeaders() as $name => $wert) {
                // Der Limiter liefert Retry-After als int; die HeaderBag
                // nimmt nur string oder Liste.
                $antwort->headers->set($name, (string) $wert);
            }

            return $antwort;
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();

            return self::antwort(
                match ($status) {
                    410 => 'gone',
                    default => 'http_error_'.$status,
                },
                $status === 410 ? __('klatxt.api.gone') : __('klatxt.api.server_error'),
                $status,
            );
        }

        /*
         * Alles Uebrige ist ein Fehler bei uns.
         *
         * Der Text der Ausnahme geht NICHT hinaus: er enthaelt im Zweifel
         * Dateipfade, Abfragen oder Bruchstuecke von Nutzerdaten (A11).
         * Ausserhalb der Entwicklung steht deshalb nur der neutrale Satz.
         *
         * Kein stiller Abbruch: die Ausnahme selbst laeuft weiter in den
         * Log-Kanal und in den taeglichen Fehlerbericht - hier wird nur
         * entschieden, was der Client sieht.
         */
        return self::antwort(
            'server_error',
            config('app.debug') === true ? $e->getMessage() : __('klatxt.api.server_error'),
            500,
        );
    }

    /**
     * @param  array<string, list<string>>  $fields
     */
    private static function antwort(string $code, string $message, int $status, array $fields = []): JsonResponse
    {
        $fehler = [
            'code' => $code,
            'message' => $message,
        ];

        /*
         * "fields" steht nur da, wo es etwas zu sagen hat. Ein leeres
         * Objekt bei jedem 404 waere ein Feld, das der Client jedes Mal
         * pruefen muss, ohne dass es je gefuellt ist.
         */
        if ($fields !== []) {
            $fehler['fields'] = $fields;
        }

        return response()->json(['error' => $fehler], $status);
    }
}
