<?php

use App\Http\Middleware\ApiGuards;
use App\Http\Middleware\CanonicalUrl;
use App\Http\Middleware\ContentSecurityPolicy;
use App\Http\Middleware\EnsureCurrentConsent;
use App\Http\Middleware\EnsureNotSuspended;
use App\Http\Middleware\TrackPageView;
use App\Support\ApiExceptionRenderer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        /*
         * Der API-Vertrag (A9). Laravel setzt hier das Praefix /api und
         * haengt die Gruppe "api" davor - also throttle und
         * SubstituteBindings, aber weder Sitzung noch CSRF noch die
         * Web-Middleware darunter.
         *
         * Die Datei wird vor routes/web.php registriert. Damit sieht die
         * Catch-all-Route am Ende von web.php die API-Pfade nie, und
         * /api/v1/... kann nicht als Beitrags-Slug missverstanden werden.
         */
        api: __DIR__.'/../routes/api.php',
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
        //
        // Die Middleware nimmt /api/* selbst aus (siehe dort). Kurz: die
        // Zusammenfuehrung ist eine Massnahme fuer indexierbare Dokumente,
        // und ein 301 mit HTML-Rumpf waere fuer einen App-Client eine
        // Antwort, die das vereinbarte JSON-Fehlerformat verletzt.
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
        $middleware->alias([
            'nicht-gesperrt' => EnsureNotSuspended::class,

            /*
             * Die Schreibvoraussetzungen der API: bestaetigte Adresse und
             * aktuelle Zustimmung. Dieselben Regeln wie im Web, aber als
             * Fehlercode statt als Weiterleitung - eine App kann mit einem
             * 302 auf HTML nichts anfangen (A9).
             */
            'verified.api' => ApiGuards::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        /*
         * Das einheitliche Fehlerformat der API (A9).
         *
         *   { "error": { "code": "...", "message": "...", "fields": {} } }
         *
         * "code" ist maschinenlesbar und stabil - danach verzweigt der
         * Client. "message" ist deutsch und darf sich jederzeit aendern;
         * wer darauf prueft, baut auf Sand. "fields" steht nur bei
         * Validierungsfehlern.
         *
         * Nur fuer API-Pfade. Die Web-Fehlerseiten bleiben unveraendert:
         * ein Mensch im Browser will eine Seite sehen, kein JSON.
         *
         * Die Bedingung fragt den Pfad ab und nicht expectsJson(): ein
         * Browser, der zufaellig "Accept: application/json" schickt, wuerde
         * sonst auf einer Web-Adresse JSON bekommen - und eine
         * fehlkonfigurierte App auf einer API-Adresse eine HTML-Seite.
         * Der Pfad ist die Tatsache, der Header nur eine Bitte.
         */
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiExceptionRenderer::render($e, $request);
        });
    })->create();
