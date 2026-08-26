<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ApiProblem;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Haelt gesperrte Konten von den schreibenden Wegen fern.
 *
 * Nur dort und nicht global: eine Sperre nimmt das Schreibrecht, nicht den
 * Zugang. Lesen, melden, Daten exportieren und das Konto loeschen bleiben
 * offen - was davon eingeschraenkt wuerde, waere keine Moderationsmassnahme
 * mehr.
 *
 * Kein stiller Abbruch: statt eines 403 ohne Erklaerung fuehrt der Weg auf
 * eine Seite, die Grund und Dauer nennt.
 */
class EnsureNotSuspended
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isSuspended() === true) {
            /*
             * Dieselbe Sperre, andere Zustellung (A9).
             *
             * Die Weiterleitung auf die Erklaerungsseite ist die richtige
             * Antwort im Browser und die falsche fuer eine App: sie kann
             * aus einem 302 auf HTML nicht ablesen, dass das Konto gesperrt
             * ist. Der Code sagt es ihr, und die Erklaerung selbst steht
             * weiterhin unter /gesperrt.
             */
            if ($request->is('api/*')) {
                throw ApiProblem::forbidden(
                    'account_suspended',
                    __('klatxt.api.account_suspended'),
                );
            }

            return redirect()->route('suspended');
        }

        return $next($request);
    }
}
