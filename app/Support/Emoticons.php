<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Wandelt getippte Tastenkürzel in Emojis um: aus :) wird 🙂.
 *
 * Das ist die einzige Stelle, an der klatxt eingegebenen Text verändert.
 * Sonst gilt „roher Text" ausnahmslos - URLs bleiben Zeichen, Markdown
 * bleibt Markdown, Hashtags bleiben Hashtags. Deshalb ist die Umwandlung
 * eng gefasst:
 *
 *   - Sie greift nur beim Anzeigen, nie beim Speichern. Was jemand
 *     geschrieben hat, steht unverändert in der Datenbank und im
 *     Datenexport nach Art. 20 DSGVO.
 *   - Sie verlangt eine Wortgrenze davor und danach. ":)" in einem
 *     Smiley wird ersetzt, "http://x/:)" oder "1:)" nicht.
 *   - Sie kennt eine feste, kurze Liste. Keine Bibliothek, keine
 *     Heuristik, kein Nachladen.
 *
 * Emojis über die Emoji-Tastatur funktionieren unabhängig davon und
 * zählen als ein Zeichen - die Längenprüfung läuft über mb_strlen.
 */
final class Emoticons
{
    /**
     * Reihenfolge zählt: die längeren Kürzel stehen zuerst, sonst würde
     * ":-)" schon von ":-" oder ":" getroffen.
     *
     * @var array<string, string>
     */
    private const MAP = [
        ':-)' => '🙂',
        ':-(' => '🙁',
        ':-D' => '😀',
        ':-P' => '😛',
        ':-p' => '😛',
        ':-o' => '😮',
        ':-O' => '😮',
        ':-/' => '😕',
        ':-|' => '😐',
        ';-)' => '😉',
        '<3' => '❤️',
        '</3' => '💔',
        ':)' => '🙂',
        ':(' => '🙁',
        ':D' => '😀',
        ':P' => '😛',
        ':p' => '😛',
        ':o' => '😮',
        ':O' => '😮',
        ':/' => '😕',
        ':|' => '😐',
        ';)' => '😉',
        ':,(' => '😢',
        ":'(" => '😢',
        '^^' => '😊',
        'xD' => '😆',
        'XD' => '😆',
    ];

    public static function render(string $text): string
    {
        foreach (self::MAP as $kuerzel => $emoji) {
            // Davor: Zeilenanfang oder Leerraum. Danach: Zeilenende,
            // Leerraum oder ein Satzzeichen. Damit bleibt ":/" in einer
            // Adresse unangetastet und ":)" am Satzende wird trotzdem
            // erkannt.
            $muster = '/(^|\s)'.preg_quote($kuerzel, '/').'(?=$|\s|[.,!?;])/u';

            $text = (string) preg_replace($muster, '$1'.$emoji, $text);
        }

        return $text;
    }

    /**
     * Die Kürzel für den Hinweis unter dem Schreibfeld. Nur eine Auswahl -
     * die vollständige Liste vorzuführen macht aus einem Nebeneffekt ein
     * Feature.
     *
     * @return array<string, string>
     */
    public static function examples(): array
    {
        return [
            ':)' => '🙂',
            ':(' => '🙁',
            ';)' => '😉',
            ':D' => '😀',
            '<3' => '❤️',
        ];
    }
}
