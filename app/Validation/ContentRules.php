<?php

declare(strict_types=1);

namespace App\Validation;

/**
 * Die Textlaengen als Validierungsregeln.
 *
 * Web-Formulare und API-Endpunkte holen ihre Regeln hier ab, damit ein
 * Beitrag ueber die API nicht anders begrenzt ist als ueber das Formular.
 *
 * Laravels min/max zaehlen Zeichen ueber mb_strlen, nicht Bytes - Umlaute
 * und Emoji zaehlen also einfach.
 */
final class ContentRules
{
    /** @return array<int, string> */
    public static function title(): array
    {
        return self::stringBetween('title');
    }

    /** @return array<int, string> */
    public static function post(): array
    {
        return self::stringBetween('post');
    }

    /** @return array<int, string> */
    public static function comment(): array
    {
        return self::stringBetween('comment');
    }

    /**
     * Ein Entwurf darf unfertig sein: kein Titel, kein Thema, unterhalb
     * der Mindestlaenge. Nur die Obergrenzen gelten schon hier - sie
     * schuetzen die Spaltenbreite, nicht die Textqualitaet.
     *
     * @return array<int, string>
     */
    public static function draftTitle(): array
    {
        return ['nullable', 'string', 'max:'.self::bounds('title')['max']];
    }

    /** @return array<int, string> */
    public static function draftPost(): array
    {
        return ['nullable', 'string', 'max:'.self::bounds('post')['max']];
    }

    /** @return array<int, string> */
    private static function stringBetween(string $key): array
    {
        $min = (int) config("klatxt.lengths.{$key}.min");
        $max = (int) config("klatxt.lengths.{$key}.max");

        return ['required', 'string', "min:{$min}", "max:{$max}"];
    }

    /**
     * Grenzwerte fuer die Anzeige, etwa im Zeichenzaehler unter dem Feld.
     *
     * @return array{min: int, max: int}
     */
    public static function bounds(string $key): array
    {
        return [
            'min' => (int) config("klatxt.lengths.{$key}.min"),
            'max' => (int) config("klatxt.lengths.{$key}.max"),
        ];
    }
}
