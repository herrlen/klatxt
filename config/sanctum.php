<?php

declare(strict_types=1);

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;
use Laravel\Sanctum\Sanctum;

/*
 * Sanctum - die Auth-Grundlage der API (A9).
 *
 * Bordmittel statt Paket: Sanctum liegt seit Beginn in composer.json und
 * war bis hierher ungenutzt. Es kommt kein neues Paket dazu.
 */

return [

    /*
     * Sitzungsgestuetzte Herkuenfte.
     *
     * Bewusst leer. Diese Liste ist fuer eine Single-Page-Anwendung
     * gedacht, die sich mit dem Sitzungscookie an der API anmeldet - und
     * genau die gibt es hier nicht: das Web ist serverseitig gerendertes
     * Blade (Teil B), und die Apps sprechen ueber Bearer-Token.
     *
     * Der Preis einer gefuellten Liste waere echt: fuer "stateful" Domains
     * schaltet Sanctum Cookie-Auth samt CSRF-Pruefung frei. Eine Domain,
     * die hier ohne Grund steht, macht aus jedem API-Aufruf mit
     * mitgeschicktem Cookie eine angemeldete Anfrage.
     */
    'stateful' => explode(',', (string) env('SANCTUM_STATEFUL_DOMAINS', '')),

    /*
     * Welche Guards vor dem Token geprueft werden.
     *
     * Ebenfalls leer, aus demselben Grund: mit "web" in dieser Liste wuerde
     * eine bestehende Browser-Sitzung eine API-Anfrage authentifizieren.
     * Das waere zwei Wege zur selben Tuer, und der zweite haette keinen
     * CSRF-Schutz vor sich.
     *
     * Wer sich an der API anmeldet, schickt ein Token. Ohne Ausnahme.
     */
    'guard' => [],

    /*
     * Gueltigkeitsdauer in Minuten.
     *
     * 60 Tage. Eine App, die den Nutzer alle paar Tage neu anmelden laesst,
     * wird nicht benutzt; ein Token, das nie ablaeuft, ueberlebt jedes
     * verlorene Geraet.
     *
     * Der Wert ist eine Obergrenze, kein Versprechen: jede Kontoloeschung
     * und jedes Abmelden widerruft frueher.
     */
    'expiration' => (int) env('SANCTUM_EXPIRATION', 60 * 24 * 60),

    /*
     * Praefix fuer neue Token.
     *
     * Nicht kosmetisch: GitHub und andere Plattformen erkennen an einem
     * festen Praefix versehentlich veroeffentlichte Token und melden sie.
     * Ohne Praefix sieht ein Token aus wie eine beliebige Zeichenkette und
     * faellt niemandem auf.
     */
    'token_prefix' => (string) env('SANCTUM_TOKEN_PREFIX', 'klatxt_'),

    /*
     * Die mitgelieferte Route /sanctum/csrf-cookie bleibt aus.
     *
     * Sie existiert nur fuer den Cookie-Weg einer Single-Page-Anwendung -
     * den es hier nicht gibt (siehe "stateful" oben). Eine Route, die
     * niemand aufruft, gehoert nicht in die Routenliste: sie ist eine
     * Adresse mehr, die jemand pruefen muss.
     */
    'routes' => false,

    'middleware' => [
        'authenticate_session' => AuthenticateSession::class,
        'encrypt_cookies' => EncryptCookies::class,
        'validate_csrf_token' => ValidateCsrfToken::class,
    ],

];
