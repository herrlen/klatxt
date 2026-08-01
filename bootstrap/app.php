<?php

use App\Http\Middleware\CanonicalUrl;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        /*
         * Eine Adresse je Seite. Fuehrt Gross-/Kleinschreibung, abschliessende
         * Schraegstriche und www per 301 zusammen, statt sie per Canonical zu
         * dulden. Bei Beitraegen direkt hinter der Domain ist das kein
         * Feinschliff, sondern der Unterschied zwischen einer These und
         * mehreren Dokumenten derselben These.
         */
        // Global und nicht in der web-Gruppe: die Gruppe laeuft erst nach dem
        // Routing, eine falsch geschriebene Adresse waere also schon als 404
        // abgewiesen, bevor die Zusammenfuehrung greifen koennte.
        $middleware->prepend(CanonicalUrl::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
