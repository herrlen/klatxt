<?php

use App\Http\Middleware\CanonicalUrl;
use App\Http\Middleware\ContentSecurityPolicy;
use App\Http\Middleware\EnsureCurrentConsent;
use App\Http\Middleware\EnsureNotSuspended;
use App\Http\Middleware\TrackPageView;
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

        /*
         * Content-Security-Policy und die kleinen Schutz-Header.
         *
         * In der web-Gruppe und nicht global: die Nonce muss stehen, bevor
         * eine View gerendert wird, und gerendert wird nur hier. Auf
         * sitemap.xml und robots.txt haette der Header nichts zu tun - der
         * Middleware faellt das an der Content-Type-Kopfzeile auf.
         */
        $middleware->web(append: [ContentSecurityPolicy::class]);

        /*
         * Reichweitenmessung. Terminierbar: sie laeuft, nachdem die Antwort
         * das Haus verlassen hat, und reiht dort nur einen Queue-Job ein.
         * Selbst das soll die Auslieferung nicht anfassen.
         */
        $middleware->web(append: [TrackPageView::class]);

        /*
         * Re-Consent nach einer Aenderung der Rechtstexte.
         *
         * In der web-Gruppe und damit bei jeder Anfrage, nicht nur beim
         * Anmelden: wer dauerhaft angemeldet bleibt, meldet sich nach einer
         * Textaenderung nie wieder an - die Zusicherung in den
         * Nutzungsbedingungen ginge fuer genau diese Konten ins Leere.
         */
        $middleware->web(append: [EnsureCurrentConsent::class]);

        /*
         * Die Sperre haengt an einzelnen Routen und nicht an der Gruppe:
         * sie nimmt das Schreibrecht, nicht den Zugang. Lesen, melden und
         * die eigenen Daten bleiben erreichbar.
         */
        $middleware->alias(['nicht-gesperrt' => EnsureNotSuspended::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
