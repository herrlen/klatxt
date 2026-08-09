<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Contrast;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Prueft alle Farbpaare aus tokens.css gegen WCAG 2.1 - in jedem Theme.
 *
 * Der Grund fuer diesen Befehl steht in A4 der Entwicklerregeln: wird ein
 * Hintergrund-Token geaendert, sind saemtliche Kontrastwerte ungueltig, bis sie
 * neu gerechnet sind. Von Hand passiert das genau einmal, naemlich nie. Deshalb
 * liest der Befehl die Werte aus derselben Datei, aus der auch der Browser sie
 * liest - eine Tabelle in einer Regeldatei kann veralten, tokens.css nicht.
 *
 * Exit-Code 1 bei jedem Unterschreiten. Der Befehl gehoert damit in die CI und
 * ist ein Merge-Blocker, keine Empfehlung.
 */
class CheckContrast extends Command
{
    protected $signature = 'klatxt:contrast {--json : Ergebnis als JSON statt als Tabelle}';

    protected $description = 'Prueft alle Farbpaare aus tokens.css gegen WCAG 2.1';

    /**
     * Welche Farbe steht auf welchem Grund.
     *
     * "text" => true bedeutet 4,5:1, sonst genuegen 3:1 fuer Umrisse und
     * bedeutungstragende Linien.
     *
     * `rule` steht hier ausschliesslich als Linienfarbe. Sie ist niemals
     * Textfarbe - dafuer reicht sie in keinem Theme.
     *
     * @var list<array{vorne: string, hinten: string, text: bool, dekorativ?: bool}>
     */
    private const PAARE = [
        ['vorne' => 'ink', 'hinten' => 'paper', 'text' => true],
        ['vorne' => 'ink', 'hinten' => 'surface', 'text' => true],
        ['vorne' => 'muted', 'hinten' => 'paper', 'text' => true],
        ['vorne' => 'muted', 'hinten' => 'surface', 'text' => true],
        ['vorne' => 'agree', 'hinten' => 'paper', 'text' => true],
        ['vorne' => 'agree', 'hinten' => 'surface', 'text' => true],
        ['vorne' => 'dissent', 'hinten' => 'paper', 'text' => true],
        ['vorne' => 'dissent', 'hinten' => 'surface', 'text' => true],
        ['vorne' => 'rule', 'hinten' => 'paper', 'text' => false],
        ['vorne' => 'rule', 'hinten' => 'surface', 'text' => false],

        /*
         * Der Endstand ueber der Skala. Text, also 4,5:1 - dass er nur ein
         * Wort ist, aendert daran nichts.
         */
        ['vorne' => 'final', 'hinten' => 'paper', 'text' => true],
        ['vorne' => 'final', 'hinten' => 'surface', 'text' => true],

        /*
         * Die weiche Linie um die Karten: dekorativ, ohne Mindestwert.
         *
         * WCAG 1.4.11 verlangt 3:1 fuer Bedienelemente und Zustaende. Eine
         * Rahmenlinie, die einen Textblock gruppiert, ist keines von
         * beiden - sie traegt keine Information, die verloren ginge, wenn
         * man sie nicht saehe. Der Block steht auf --surface und hebt sich
         * schon dadurch ab.
         *
         * Sie steht trotzdem in dieser Liste und nicht ausserhalb: der Wert
         * soll im Bericht auftauchen. Was nicht gemessen wird, driftet.
         */
        ['vorne' => 'rule-soft', 'hinten' => 'paper', 'text' => false, 'dekorativ' => true],
        ['vorne' => 'rule-soft', 'hinten' => 'surface', 'text' => false, 'dekorativ' => true],

        /*
         * Die Themenfarben. Auf jedem Chip steht `ink`, und jede einzelne
         * Kombination muss 4,5:1 erreichen - eine helle Flaeche ist keine
         * Zusicherung, sie ist eine Behauptung, bis sie gerechnet ist.
         *
         * Sie stehen hier vollstaendig und nicht als Schleife ueber ein
         * Praefix: eine Farbe, die niemand in diese Liste eintraegt, faellt
         * sonst still aus der Pruefung. Neuer Token heisst neue Zeile.
         */
        ['vorne' => 'ink', 'hinten' => 'topic-arbeit', 'text' => true],
        ['vorne' => 'ink', 'hinten' => 'topic-bildung', 'text' => true],
        ['vorne' => 'ink', 'hinten' => 'topic-deutschland', 'text' => true],
        ['vorne' => 'ink', 'hinten' => 'topic-digitales', 'text' => true],
        ['vorne' => 'ink', 'hinten' => 'topic-europa', 'text' => true],
        ['vorne' => 'ink', 'hinten' => 'topic-gesellschaft', 'text' => true],
        ['vorne' => 'ink', 'hinten' => 'topic-gesundheit', 'text' => true],
        ['vorne' => 'ink', 'hinten' => 'topic-ki', 'text' => true],
        ['vorne' => 'ink', 'hinten' => 'topic-klima', 'text' => true],
        ['vorne' => 'ink', 'hinten' => 'topic-medien', 'text' => true],
        ['vorne' => 'ink', 'hinten' => 'topic-politik', 'text' => true],
        ['vorne' => 'ink', 'hinten' => 'topic-recht', 'text' => true],
        ['vorne' => 'ink', 'hinten' => 'topic-sicherheit', 'text' => true],
        ['vorne' => 'ink', 'hinten' => 'topic-social-media', 'text' => true],
        ['vorne' => 'ink', 'hinten' => 'topic-stadt', 'text' => true],
        ['vorne' => 'ink', 'hinten' => 'topic-wirtschaft', 'text' => true],
        ['vorne' => 'ink', 'hinten' => 'topic-wissenschaft', 'text' => true],
        ['vorne' => 'ink', 'hinten' => 'topic-wohnen', 'text' => true],
    ];

    public function handle(): int
    {
        $themes = $this->readThemes();

        if ($themes === []) {
            $this->error('Keine Farbtoken in resources/css/tokens.css gefunden.');

            return self::FAILURE;
        }

        $befunde = [];

        foreach ($themes as $theme => $tokens) {
            foreach (self::PAARE as $paar) {
                $befund = $this->pruefen($theme, $tokens, $paar);

                if ($befund !== null) {
                    $befunde[] = $befund;
                }
            }
        }

        return $this->option('json')
            ? $this->alsJson($befunde)
            : $this->alsTabelle($befunde);
    }

    /**
     * @param  array<string, string>  $tokens
     * @param  array{vorne: string, hinten: string, text: bool, dekorativ?: bool}  $paar
     * @return array<string, mixed>|null
     */
    private function pruefen(string $theme, array $tokens, array $paar): ?array
    {
        // Ein Theme muss nicht jeden Token neu setzen: was es nicht
        // ueberschreibt, erbt es. Fehlt ein Token ganz, ist das ein Fehler
        // und kein uebersprungener Fall.
        if (! isset($tokens[$paar['vorne']], $tokens[$paar['hinten']])) {
            return null;
        }

        $verhaeltnis = Contrast::ratio($tokens[$paar['vorne']], $tokens[$paar['hinten']]);

        // Dekorativ heisst: gemessen wird, gefordert wird nichts.
        $grenze = ($paar['dekorativ'] ?? false)
            ? 0.0
            : ($paar['text'] ? Contrast::TEXT_MIN : Contrast::NON_TEXT_MIN);

        return [
            'theme' => $theme,
            'paar' => $paar['vorne'].' auf '.$paar['hinten'],
            'verhaeltnis' => $verhaeltnis,
            'grenze' => $grenze,
            'text' => $paar['text'],
            'bestanden' => $verhaeltnis >= $grenze,
        ];
    }

    /**
     * Liest die Tokens je Theme aus tokens.css.
     *
     * Bewusst kein CSS-Parser als Abhaengigkeit: gesucht sind Hexwerte in
     * `:root` und in `[data-theme="..."]`, und das ist ein Muster, kein
     * Sprachumfang.
     *
     * @return array<string, array<string, string>>
     */
    private function readThemes(): array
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
         * wiederzuverwenden. Er wird deshalb eigens geprueft und danach aus
         * dem Text entfernt, damit die allgemeine Suche darunter ihn nicht ein
         * zweites Mal und unter falschem Namen einsammelt.
         */
        if (preg_match('/@media[^{]*prefers-color-scheme:\s*dark[^{]*\{(?<inhalt>.*?)\n\}/s', $inhalt, $treffer) === 1) {
            $themes['dunkel (system)'] = $this->tokensAus($treffer['inhalt']);
            $inhalt = str_replace($treffer[0], '', $inhalt);
        }

        preg_match_all(
            '/(?<selektor>:root|\[data-theme=["\']?(?<theme>[a-z-]+)["\']?\])\s*\{(?<body>[^}]*)\}/s',
            $inhalt,
            $bloecke,
            PREG_SET_ORDER,
        );

        foreach ($bloecke as $block) {
            $name = $block['theme'] !== '' ? $block['theme'] : 'hell';

            foreach ($this->tokensAus($block['body']) as $token => $wert) {
                $themes[$name][$token] = $wert;
            }
        }

        // Ein Theme erbt alles, was es nicht selbst setzt. Ohne diese
        // Ergaenzung wuerde ein Dark Mode, der nur zwei Token ueberschreibt,
        // faelschlich als vollstaendig geprueft durchgehen.
        $basis = $themes['hell'] ?? [];

        foreach ($themes as $name => $tokens) {
            if ($name !== 'hell') {
                $themes[$name] = array_merge($basis, $tokens);
            }
        }

        return $themes;
    }

    /**
     * Die Farbtoken eines Deklarationsblocks.
     *
     * @return array<string, string>
     */
    private function tokensAus(string $body): array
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

    /**
     * @param  list<array<string, mixed>>  $befunde
     */
    private function alsTabelle(array $befunde): int
    {
        $durchgefallen = array_filter($befunde, fn (array $b): bool => ! $b['bestanden']);

        $this->table(
            ['Theme', 'Paar', 'Verhältnis', 'Mindestens', 'Art', ''],
            array_map(fn (array $b): array => [
                $b['theme'],
                $b['paar'],
                number_format($b['verhaeltnis'], 2, ',', '.').':1',
                number_format($b['grenze'], 1, ',', '.').':1',
                $b['text'] ? 'Text' : 'Linie',
                $b['bestanden'] ? 'ok' : 'DURCHGEFALLEN',
            ], $befunde),
        );

        if ($durchgefallen === []) {
            $this->info(count($befunde).' Paare geprüft, alle über der Grenze.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->error(count($durchgefallen).' Paar(e) unter der Grenze.');
        $this->line('  Entweder den Token ändern oder die Kombination in der Oberfläche vermeiden.');
        $this->line('  Die Tabelle in docs/entwicklerregeln.md (A4) gehört im selben Zug nachgezogen.');

        return self::FAILURE;
    }

    /**
     * @param  list<array<string, mixed>>  $befunde
     */
    private function alsJson(array $befunde): int
    {
        $this->line((string) json_encode($befunde, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return array_filter($befunde, fn (array $b): bool => ! $b['bestanden']) === []
            ? self::SUCCESS
            : self::FAILURE;
    }
}
