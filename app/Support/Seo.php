<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Die kleinen Rechnungen hinter den Metadaten.
 *
 * Bewusst eine eigene Klasse und kein @php-Block im Blade: was im Template
 * steht, laesst sich nicht testen und driftet beim naechsten Umbau still mit.
 */
final class Seo
{
    /**
     * Der Seitentitel.
     *
     * Ziel sind hoechstens 60 Zeichen - laenger schneidet die Ergebnisseite
     * ohnehin ab. Ist der Titel selbst schon lang, entfaellt das Marken-Suffix:
     * ein abgeschnittener Beitragstitel kostet mehr als eine fehlende Marke,
     * die zwei Zeilen tiefer in der URL ohnehin steht.
     */
    public static function title(?string $subject): string
    {
        if ($subject === null || trim($subject) === '') {
            return 'klatxt';
        }

        return mb_strlen($subject) > 55 ? $subject : $subject.' — klatxt';
    }

    /**
     * Die Meta-Description aus den ersten Saetzen eines Textes.
     *
     * Gekuerzt wird an der Wortgrenze, ohne Auslassungszeichen mitten im Wort.
     * Kein Textbaustein, keine Vorlage: zwei Seiten mit derselben Beschreibung
     * sind fuer eine Suchmaschine zwei Seiten ohne Beschreibung.
     */
    public static function description(string $text, ?int $max = null): string
    {
        $max ??= (int) config('seo.description.max', 160);

        // Zeilenumbrueche und Mehrfachleerzeichen zu einem Leerzeichen: eine
        // Description ist eine Zeile, kein Absatz.
        $normalised = trim((string) preg_replace('/\s+/u', ' ', $text));

        if (mb_strlen($normalised) <= $max) {
            return $normalised;
        }

        $cut = mb_substr($normalised, 0, $max);
        $lastSpace = mb_strrpos($cut, ' ');

        if ($lastSpace !== false && $lastSpace > 0) {
            $cut = mb_substr($cut, 0, $lastSpace);
        }

        return rtrim($cut, " \t\n\r\0\x0B,;:-").'…';
    }

    /**
     * Der Wert fuer das robots-Meta.
     *
     * "noindex, follow" statt "noindex, nofollow": eine duenne Seite soll nicht
     * in den Index, aber die Links von ihr weg sollen weiter zaehlen. Ohne
     * "follow" waere jede noindex-Seite eine Sackgasse - und bei einer
     * Plattform, deren interne Struktur ohnehin nur aus Plattformlinks besteht,
     * ist das teuer.
     *
     * Ausdruecklich kein "nosnippet" und kein enges "max-snippet": eine Seite
     * muss indexiert UND snippet-faehig sein, um in generativen Suchfunktionen
     * ueberhaupt auftauchen zu koennen.
     */
    public static function robots(bool $indexable): string
    {
        return $indexable ? 'index, follow' : 'noindex, follow';
    }

    /**
     * Absolute Adresse ohne Query-Parameter.
     *
     * Sortierung und Cursor erzeugen keine eigene Seite, sondern dieselbe Liste
     * in anderer Reihenfolge. Ihr Canonical zeigt deshalb auf die parameterlose
     * Form.
     */
    public static function canonical(?string $path = null): string
    {
        return url($path ?? request()->getPathInfo());
    }

    /**
     * Kurzer Auszug fuer Listen und Vorschauen.
     */
    public static function excerpt(string $text, int $length = 140): string
    {
        return Str::limit(trim((string) preg_replace('/\s+/u', ' ', $text)), $length);
    }
}
