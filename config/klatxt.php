<?php

declare(strict_types=1);

/*
 * Die harten Produktregeln von klatxt an einer Stelle.
 *
 * Web-Formulare und die API lesen dieselben Werte, damit die Grenzen nicht
 * auseinanderlaufen koennen.
 */

return [

    /*
     * Textlaengen in Zeichen. Zaehlung erfolgt ueber mb_strlen, nicht in Bytes.
     */
    'lengths' => [
        'title' => ['min' => 15, 'max' => 120],
        'post' => ['min' => 200, 'max' => 5000],
        'comment' => ['min' => 2, 'max' => 2000],
    ],

    /*
     * Sortierungen der Thread-Liste. "Umstritten" ist der Standard - klatxt
     * belohnt Reibung, nicht Zustimmung.
     */
    'sorts' => [
        'default' => 'umstritten',
        'available' => ['umstritten', 'neu', 'aktiv'],
    ],

    /*
     * Ab dieser Tiefe wird nicht weiter eingerueckt, damit auf einem
     * 320px-Viewport Text uebrig bleibt. Die Position (1.1.2.1.3.2) traegt
     * die Verschachtelung dann allein.
     */
    'max_visual_depth' => 5,

    /*
     * Was es in klatxt bewusst nicht gibt. Die Liste ist Dokumentation und
     * Testgrundlage zugleich: ein Test prueft, dass diese Begriffe nirgends
     * in der Oberflaeche auftauchen.
     */
    'absent_by_design' => [
        'folgen',
        'profilbild',
        'avatar',
        'karma',
        'benachrichtigungen',
        'hashtags',
        'klickbare links',
    ],
];
