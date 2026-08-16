<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Post;
use GdImage;
use RuntimeException;

/**
 * Die Balkengrafik fuer geteilte Vorschauen.
 *
 * Bei einer Plattform ohne klickbare Links ist die geteilte URL das einzige
 * Verbreitungsmittel, das es gibt - und das Bild darin ist das, was ueber
 * einen Klick entscheidet. Gezeigt wird deshalb genau das, was klatxt von
 * allem anderen unterscheidet: die These und der Widerspruchsbalken.
 *
 * Drei Festlegungen, die zusammengehoeren:
 *
 * 1. Gezeichnet wird mit der Schrift, die ohnehin im Repo liegt. Die
 *    Annahme, GD brauche TTF, stimmt fuer diese Umgebung nicht: FreeType
 *    liest WOFF2 seit 2.10.2, hier nachgeprueft mit echten Glyphen. Eine
 *    zweite Kopie derselben Schrift waere Gewicht ohne Gegenwert und eine
 *    Datei, die beim naechsten Schriftwechsel vergessen wird.
 *
 * 2. Farben kommen aus tokens.css (DesignTokens), nie als Literal. Ein Bild
 *    mit eingebackenem #000000 waere von dem Tag an falsch, an dem jemand
 *    das Papier aendert.
 *
 * 3. **Kein Pseudonym im Bild.** Ein OG-Bild wird von WhatsApp, Slack und
 *    Facebook abgeholt und dort dauerhaft zwischengespeichert - ausserhalb
 *    jeder Loeschfrist, die klatxt zusagen kann. Was einmal darin steht,
 *    laesst sich nicht zurueckholen. These, Balken und Zahlen genuegen;
 *    wer geschrieben hat, steht auf der Seite, nicht in der Kachel.
 */
final class OgImage
{
    /** Das von allen Plattformen erwartete Format. */
    public const WIDTH = 1200;

    public const HEIGHT = 630;

    private const MARGIN = 72;

    /**
     * Grade, in denen der Titel versucht wird - der groesste zuerst.
     *
     * Ein fester Grad geht nicht: die zulaessige Titellaenge (120 Zeichen)
     * passt in vier Zeilen nur, wenn die Woerter guenstig fallen. Statt den
     * Ueberlauf zu werfen und die Bildadresse fuer einen Crawler mit 500
     * antworten zu lassen, wird die Schrift eine Stufe kleiner.
     *
     * @var list<int>
     */
    private const TITLE_SIZES = [46, 42, 38];

    private const TITLE_TOP = 206;

    private const TITLE_MAX_LINES = 4;

    private const BAR_TOP = 430;

    private const BAR_HEIGHT = 56;

    /**
     * Zeichnet das Bild und gibt die PNG-Bytes zurueck.
     */
    public static function render(Post $post): string
    {
        $bild = imagecreatetruecolor(self::WIDTH, self::HEIGHT);

        if ($bild === false) {
            throw new RuntimeException('GD konnte kein Bild anlegen.');
        }

        $paper = self::farbe($bild, 'paper');
        $ink = self::farbe($bild, 'ink');

        imagefilledrectangle($bild, 0, 0, self::WIDTH - 1, self::HEIGHT - 1, $paper);

        self::wortmarke($bild, $ink);
        $nachTitel = self::titel($bild, $ink, $post->title);
        self::balken($bild, $post);
        self::satz($bild, $ink, $post);

        // Verhindert, dass ein sehr langer Titel unbemerkt in den Balken
        // laeuft: dann steht die These halb unter der Grafik, und niemand
        // sieht es, weil das Bild nur ausserhalb der Anwendung erscheint.
        if ($nachTitel > self::BAR_TOP) {
            throw new RuntimeException('Der Titel ueberlaeuft in den Balken - Zeilenzahl oder Groesse pruefen.');
        }

        ob_start();
        imagepng($bild, null, 6);
        $bytes = (string) ob_get_clean();

        imagedestroy($bild);

        return $bytes;
    }

    /**
     * Der Wert, der das Bild eindeutig macht.
     *
     * Aendern sich Titel oder Stimmen, aendert sich der Name der
     * zwischengespeicherten Datei - und die Vorschau zeigt nicht mehr den
     * Stand von vorgestern.
     */
    public static function fingerprint(Post $post): string
    {
        return substr(hash('sha256', implode('|', [
            $post->title,
            $post->agree_count,
            $post->dissent_count,
        ])), 0, 16);
    }

    private static function wortmarke(GdImage $bild, int $ink): void
    {
        imagettftext($bild, 30, 0, self::MARGIN, 110, $ink, self::schrift(600), 'klatxt');

        // Die Linie unter der Wortmarke - dieselbe Geste wie im Kopf der
        // Seite, wo ein Strich die Marke vom Inhalt trennt.
        imagefilledrectangle(
            $bild,
            self::MARGIN,
            140,
            self::WIDTH - self::MARGIN,
            142,
            $ink,
        );
    }

    /**
     * Setzt den Titel und gibt die Unterkante der letzten Zeile zurueck.
     */
    private static function titel(GdImage $bild, int $ink, string $titel): int
    {
        $breite = self::WIDTH - 2 * self::MARGIN;

        // Den groessten Grad nehmen, in dem der Titel noch in vier Zeilen
        // passt. Passt er in keinem, wird im kleinsten gekuerzt - dann ist
        // der Titel laenger, als die Validierung zulaesst.
        $groesse = self::TITLE_SIZES[array_key_last(self::TITLE_SIZES)];
        $zeilen = [];

        foreach (self::TITLE_SIZES as $versuch) {
            $zeilen = self::umbrechen($titel, $versuch, $breite);
            $groesse = $versuch;

            if (count($zeilen) <= self::TITLE_MAX_LINES) {
                break;
            }
        }

        if (count($zeilen) > self::TITLE_MAX_LINES) {
            $zeilen = array_slice($zeilen, 0, self::TITLE_MAX_LINES);
            $zeilen[self::TITLE_MAX_LINES - 1] = rtrim($zeilen[self::TITLE_MAX_LINES - 1]).' …';
        }

        $durchschuss = $groesse + 14;
        $y = self::TITLE_TOP;

        foreach ($zeilen as $zeile) {
            imagettftext($bild, $groesse, 0, self::MARGIN, $y, $ink, self::schrift(600), $zeile);
            $y += $durchschuss;
        }

        // Unterkante der letzten Zeile samt Unterlaengen.
        return $y - $durchschuss + (int) round($groesse * 0.3);
    }

    /**
     * Der Balken. Ohne eine einzige Stimme wird keiner gezeichnet.
     *
     * Ein Balken ohne Stimmen muesste eine Aufteilung zeigen, die es nicht
     * gibt - das waere die erfundene Zahl, die das eine Element entwertet,
     * das klatxt ausmacht.
     */
    private static function balken(GdImage $bild, Post $post): void
    {
        $anteil = Contest::agreeShare($post->agree_count, $post->dissent_count);

        $links = self::MARGIN;
        $rechts = self::WIDTH - self::MARGIN;
        $unten = self::BAR_TOP + self::BAR_HEIGHT;

        if ($anteil === null) {
            // Nur der leere Umriss, wie bar--empty auf der Seite.
            imagefilledrectangle($bild, $links, self::BAR_TOP, $rechts, $unten, self::farbe($bild, 'rule-soft'));

            return;
        }

        $grenze = (int) round($links + ($rechts - $links) * $anteil / 100);

        imagefilledrectangle($bild, $links, self::BAR_TOP, $grenze, $unten, self::farbe($bild, 'agree'));
        imagefilledrectangle($bild, $grenze, self::BAR_TOP, $rechts, $unten, self::farbe($bild, 'dissent'));

        // Der Bezugspunkt bei genau 50 Prozent - dorthin schaut man, und
        // ohne ihn ist 47 zu 53 von 40 zu 60 nicht zu unterscheiden.
        $mitte = (int) round(($links + $rechts) / 2);
        imagefilledrectangle($bild, $mitte - 1, self::BAR_TOP - 10, $mitte + 1, $unten + 10, self::farbe($bild, 'ink'));
    }

    /**
     * Der Satz unter dem Balken - wortgleich mit dem auf der Seite.
     *
     * Contest::statement ist dieselbe Quelle, aus der die Seite ihn nimmt.
     * Zwei Formulierungen desselben Sachverhalts driften auseinander, und
     * dann widerspricht die Kachel der Seite, auf die sie fuehrt.
     */
    private static function satz(GdImage $bild, int $ink, Post $post): void
    {
        $satz = Contest::statement($post->agree_count, $post->dissent_count)
            ?? __('klatxt.vote.none_yet');

        imagettftext($bild, 32, 0, self::MARGIN, 560, $ink, self::schrift(400), (string) $satz);
    }

    /**
     * Bricht auf die verfuegbare Breite um, an Wortgrenzen.
     *
     * @return list<string>
     */
    private static function umbrechen(string $text, int $groesse, int $breite): array
    {
        $woerter = preg_split('/\s+/u', trim($text)) ?: [];
        $zeilen = [];
        $aktuell = '';

        foreach ($woerter as $wort) {
            $versuch = $aktuell === '' ? $wort : $aktuell.' '.$wort;

            if ($aktuell !== '' && self::textbreite($versuch, $groesse) > $breite) {
                $zeilen[] = $aktuell;
                $aktuell = $wort;

                continue;
            }

            $aktuell = $versuch;
        }

        if ($aktuell !== '') {
            $zeilen[] = $aktuell;
        }

        return $zeilen;
    }

    private static function textbreite(string $text, int $groesse): int
    {
        $box = imagettfbbox($groesse, 0, self::schrift(600), $text);

        if ($box === false) {
            throw new RuntimeException('Die Schrift liess sich nicht lesen: '.self::schrift(600));
        }

        return (int) abs($box[2] - $box[0]);
    }

    private static function farbe(GdImage $bild, string $token): int
    {
        [$r, $g, $b] = DesignTokens::rgb($token);

        $farbe = imagecolorallocate($bild, $r, $g, $b);

        if ($farbe === false) {
            throw new RuntimeException("Farbe fuer --{$token} liess sich nicht anlegen.");
        }

        return $farbe;
    }

    /**
     * Der Pfad zur Hausschrift.
     *
     * Dieselbe Datei, die auch der Browser laedt. WOFF2 statt TTF: FreeType
     * liest das Format seit 2.10.2, und eine zweite Kopie derselben Schrift
     * waere eine Datei, die beim naechsten Wechsel vergessen wird.
     */
    public static function schrift(int $schnitt = 400): string
    {
        $pfad = public_path("fonts/ibm-plex-mono-{$schnitt}.woff2");

        if (! is_file($pfad)) {
            throw new RuntimeException("Die Hausschrift fehlt: {$pfad}");
        }

        return $pfad;
    }
}
