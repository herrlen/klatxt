<?php

declare(strict_types=1);

/*
 * Reichweitenmessung.
 *
 * Zwei Schalter, die unabhaengig voneinander greifen muessen:
 *
 * 1. `enabled` ist der serverseitige Feature-Schalter nach A8. Steht er auf
 *    false, entsteht kein Skript und kein Einwilligungsbanner - unabhaengig
 *    davon, was in irgendeinem Cookie steht. Damit laesst sich die Messung
 *    ohne Deployment abschalten, und zwar fuer alle gleichzeitig.
 *
 * 2. Die Einwilligung der einzelnen Person. Ohne sie wird nichts geladen,
 *    auch wenn der Schalter oben an ist (§ 25 Abs. 1 TDDDG).
 *
 * Beide muessen zutreffen. Es gibt keinen Weg, bei dem eines von beiden
 * genuegt.
 */

return [

    /*
     * Aus, solange nichts anderes in der .env steht. A8 verlangt fuer
     * offene Entscheidungen den Standardwert "aus" - und eine
     * Reichweitenmessung, die sich versehentlich einschaltet, ist genau der
     * Fall, fuer den diese Regel existiert.
     */
    'enabled' => (bool) env('KLATXT_ANALYTICS_ENABLED', false),

    /*
     * Die Mess-ID. Steht in der .env und nicht im Blade.
     *
     * Im Google-Konto existiert daneben eine GT-ID (Tag Manager). Sie wird
     * bewusst nicht verwendet: ein Tag Manager ist ein Nachladeweg fuer
     * beliebige weitere Skripte, und was er laedt, steht nicht im Repo.
     * Genau eine Konfigurationsinstanz je Seite, und die ist diese hier.
     */
    'measurement_id' => env('GA4_MEASUREMENT_ID'),

    'consent' => [
        /*
         * Fassung des Einwilligungstextes.
         *
         * Aendert sich der Text, aendert sich diese Nummer - und jede
         * Einwilligung nach der alten Fassung gilt nicht mehr. Ohne das
         * waere eine einmal erteilte Zustimmung eine Blankovollmacht fuer
         * jeden spaeteren Text.
         */
        'version' => '1.0',

        // First-Party, kein Fremdcookie.
        'cookie' => 'klatxt_messung',

        // Ein halbes Jahr. Danach wird neu gefragt, statt eine Zustimmung
        // aus dem Vorjahr weiterzuverwenden.
        'lifetime_days' => 182,
    ],

];
