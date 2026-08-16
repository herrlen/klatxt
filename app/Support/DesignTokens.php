<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\File;

/**
 * Liest die Farbtoken aus tokens.css.
 *
 * Bis zum 16. August 2026 stand dieses Lesen im Kontrastbefehl und wurde nur
 * dort gebraucht. Seit es OG-Bilder gibt, braucht es eine zweite Stelle: ein
 * serverseitig gezeichnetes PNG kann keine CSS-Variable aufloesen, und ein
 * Hexwert im PHP-Code waere genau das Farbliteral, das A4 verbietet. Beide
 * lesen jetzt dieselbe Datei - dann kann das Bild nicht anders aussehen als
 * die Seite.
 */
final class DesignTokens
{
    public const HELL = 'hell';

    /**
     * Alle Themes mit ihren Farbtoken.
     *
     * @return array<string, array<string, string>>
     */
    public static function themes(): array
    {
        $pfad = resource_path('css/tokens.css');

        if (! File::exists($pfad)) {
            return [];
        }

        $inhalt = File::get($pfad);
        $themes = [];

        /*
         * Zuerst der Systemfallback. Er steht in einem Media-Block und traegt
         * denselben Wertesatz wie das gesetzte dunkle Theme - CSS kennt keinen
         * Weg, einen Deklarationsblock unter zwei Bedingungen
         * wiederzuverwenden. Er wird deshalb eigens gelesen und danach aus
         * dem Text entfernt, damit die allgemeine Suche darunter ihn nicht ein
         * zweites Mal und unter falschem Namen einsammelt.
         */
        if (preg_match('/@media[^{]*prefers-color-scheme:\s*dark[^{]*\{(?<inhalt>.*?)\n\}/s', $inhalt, $treffer) === 1) {
            $themes['dunkel (system)'] = self::tokensAus($treffer['inhalt']);
            $inhalt = str_replace($treffer[0], '', $inhalt);
        }

        preg_match_all(
            '/(?<selektor>:root|\[data-theme=["\']?(?<theme>[a-z-]+)["\']?\])\s*\{(?<body>[^}]*)\}/s',
            $inhalt,
            $bloecke,
            PREG_SET_ORDER,
        );

        foreach ($bloecke as $block) {
            $name = $block['theme'] !== '' ? $block['theme'] : self::HELL;

            foreach (self::tokensAus($block['body']) as $token => $wert) {
                $themes[$name][$token] = $wert;
            }
        }

        // Ein Theme erbt alles, was es nicht selbst setzt. Ohne diese
        // Ergaenzung wuerde ein Dark Mode, der nur zwei Token ueberschreibt,
        // faelschlich als vollstaendig geprueft durchgehen.
        $basis = $themes[self::HELL] ?? [];

        foreach ($themes as $name => $tokens) {
            if ($name !== self::HELL) {
                $themes[$name] = array_merge($basis, $tokens);
            }
        }

        return $themes;
    }

    /**
     * Ein einzelnes Token aus einem Theme, als [r, g, b].
     *
     * Wirft, statt auf Schwarz auszuweichen: ein fehlendes Token heisst,
     * dass jemand tokens.css umbenannt hat, und ein Bild, das dann still in
     * einer anderen Farbe erscheint, faellt erst auf, wenn es geteilt wurde.
     *
     * @return array{int, int, int}
     */
    public static function rgb(string $token, string $theme = self::HELL): array
    {
        $themes = self::themes();
        $wert = $themes[$theme][$token] ?? null;

        if ($wert === null) {
            throw new \RuntimeException("Farbtoken --{$token} fehlt im Theme '{$theme}' von tokens.css.");
        }

        $hex = ltrim($wert, '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function tokensAus(string $body): array
    {
        preg_match_all(
            '/--(?<token>[a-z-]+)\s*:\s*(?<wert>#[0-9a-fA-F]{3,8})\s*;/',
            $body,
            $werte,
            PREG_SET_ORDER,
        );

        $tokens = [];

        foreach ($werte as $wert) {
            $tokens[$wert['token']] = $wert['wert'];
        }

        return $tokens;
    }
}
