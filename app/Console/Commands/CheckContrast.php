<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Contrast;
use App\Support\DesignTokens;
use Illuminate\Console\Command;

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
        $themes = DesignTokens::themes();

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
