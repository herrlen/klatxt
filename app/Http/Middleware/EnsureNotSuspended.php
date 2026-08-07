<?php

declare(strict_types=1);

namespace App\Http\Middleware;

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
            return redirect()->route('suspended');
        }

        return $next($request);
    }
}
