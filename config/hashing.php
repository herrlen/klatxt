<?php

declare(strict_types=1);

return [

    /*
     * Argon2id statt bcrypt. bcrypt schneidet Passwoerter nach 72 Bytes ab
     * und laesst sich auf GPUs deutlich guenstiger angreifen. Argon2id ist
     * zusaetzlich speicherhart - genau das, was Grafikkarten teuer macht.
     *
     * Voraussetzung: PHP mit libargon2 (ab PHP 7.3 im Standard, bei
     * Mittwald vorhanden). Faellt die Unterstuetzung weg, wirft Laravel
     * beim Hashen - stiller Rueckfall auf bcrypt waere schlimmer.
     */
    'driver' => 'argon2id',

    'bcrypt' => [
        'rounds' => env('BCRYPT_ROUNDS', 12),
        'verify' => true,
        'limit' => null,
    ],

    /*
     * OWASP empfiehlt fuer Argon2id mindestens 19 MiB Speicher, 2
     * Durchgaenge und Parallelitaet 1. Wir liegen mit 64 MiB darueber,
     * weil ein Login selten genug vorkommt, dass ~50 ms vertretbar sind.
     *
     * Werte ueber .env, damit ein schwaecherer Server nachjustieren kann,
     * ohne dass bestehende Hashes ungueltig werden: die Parameter stehen
     * im Hash selbst, alte Hashes bleiben pruefbar.
     */
    'argon' => [
        'memory' => env('ARGON_MEMORY', 65536),
        'threads' => env('ARGON_THREADS', 1),
        'time' => env('ARGON_TIME', 4),
        'verify' => true,
    ],

    'rehash_on_login' => true,

];
