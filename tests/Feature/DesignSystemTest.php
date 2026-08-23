<?php

declare(strict_types=1);

use App\Support\DesignTokens;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

/*
 * Waechter ueber das Design-System.
 *
 * Diese Tests pruefen keine Gestaltung - Geschmack laesst sich nicht
 * testen. Sie pruefen die Regeln, die sonst still erodieren: dass Farben
 * ueber Tokens laufen, dass nichts von aussen nachgeladen wird und dass
 * die Marke bleibt, wie sie festgelegt wurde.
 */

/** Alle Dateien unter resources/, ohne die veroeffentlichten Fremdvorlagen. */
function gestaltungsdateien(): array
{
    return collect(File::allFiles(resource_path()))
        ->reject(fn ($datei): bool => str_contains($datei->getPathname(), '/vendor/'))
        ->all();
}

/**
 * Inhalt ohne Kommentare. Ein Kommentar, der einen Token oder eine Farbe
 * nur beschreibt, ist keine Verwendung - sonst waere jede Erklaerung ein
 * Testfehler.
 */
function ohneKommentare(string $inhalt): string
{
    return (string) preg_replace(
        ['#/\*.*?\*/#s', '#\{\{--.*?--\}\}#s'],
        '',
        $inhalt
    );
}

it('haelt farbwerte ausschliesslich in tokens.css', function (): void {
    // tokens.css ist die einzige Datei, in der ein Hexcode stehen darf.
    // Ueberall sonst laeuft Farbe ueber var(--token) - sonst driften die
    // Werte auseinander, und niemand merkt es, bis zwei Blautoene
    // nebeneinanderstehen.
    $treffer = [];

    foreach (gestaltungsdateien() as $datei) {
        if ($datei->getFilename() === 'tokens.css') {
            continue;
        }

        // Hexcodes mit 3, 4, 6 oder 8 Stellen. Die Wortgrenze davor
        // verhindert Treffer auf HTML-Entities wie &#9650;.
        preg_match_all(
            '/(?<![\w&])#(?:[0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{3,4})\b/',
            ohneKommentare($datei->getContents()),
            $funde
        );

        foreach ($funde[0] as $fund) {
            $treffer[] = $datei->getRelativePathname().': '.$fund;
        }
    }

    expect($treffer)->toBe([], "Harte Farbwerte gefunden - gehoeren nach tokens.css:\n".implode("\n", $treffer));
});

it('kennt jeden token, den die oberflaeche verwendet', function (): void {
    // Ein var(--nichtvorhanden) faellt im Browser nicht auf: die Regel
    // wird still verworfen und die Schrift bleibt schwarz auf weiss.
    $tokens = [];
    preg_match_all(
        '/^\s*(--[a-z0-9-]+):/m',
        File::get(resource_path('css/tokens.css')),
        $treffer
    );
    $tokens = $treffer[1];

    $verwendet = [];

    foreach (gestaltungsdateien() as $datei) {
        preg_match_all('/var\((--[a-z0-9-]+)/', ohneKommentare($datei->getContents()), $funde);
        $verwendet = array_merge($verwendet, $funde[1]);
    }

    expect(array_values(array_unique(array_diff($verwendet, $tokens))))->toBe([]);
});

it('laedt nichts von aussen nach', function (): void {
    // Das LG Muenchen I hat am 20.01.2022 (3 O 17493/20) Schadensersatz
    // zugesprochen, weil eine Seite Google Fonts dynamisch nachlud. Alles,
    // was extern nachgeladen wird, ist ein Datenschutzvorgang.
    $verboten = [
        'fonts.googleapis', 'fonts.gstatic', 'googleapis.com',
        'google-analytics', 'googletagmanager',
        'cdn.', 'unpkg.com', 'jsdelivr', 'cdnjs',
        '//use.typekit', 'bootstrapcdn',
    ];

    foreach (gestaltungsdateien() as $datei) {
        $inhalt = $datei->getContents();

        foreach ($verboten as $muster) {
            expect(str_contains($inhalt, $muster))->toBeFalse(
                "Externe Referenz '{$muster}' in {$datei->getRelativePathname()}"
            );
        }
    }
});

it('haelt die hausschrift im projekt', function (): void {
    // Selbst gehostet heisst: die Dateien liegen hier, nicht bei IBM.
    foreach ([400, 500, 600] as $schnitt) {
        expect(File::exists(public_path("fonts/ibm-plex-mono-{$schnitt}.woff2")))->toBeTrue();
    }

    // Die SIL Open Font License verlangt, dass die Lizenz die Schrift
    // begleitet.
    expect(File::exists(public_path('fonts/LICENSE.txt')))->toBeTrue();

    $fonts = File::get(resource_path('css/fonts.css'));

    // Ohne swap steht die Seite bis zum Laden der Schrift leer da.
    expect(substr_count($fonts, 'font-display: swap'))->toBe(3)
        ->and($fonts)->toContain('/fonts/ibm-plex-mono-400.woff2');
});

it('setzt alles in einer einzigen schriftfamilie', function (): void {
    $css = File::get(resource_path('css/app.css'));

    // Es gibt genau einen Stack. Eine zweite font-family-Deklaration mit
    // eigenem Stack waere der Rueckfall in die Zweischriftigkeit.
    preg_match_all('/font-family:\s*([^;]+);/', $css, $treffer);

    foreach ($treffer[1] as $wert) {
        expect(trim($wert))->toBe('var(--mono)');
    }
});

it('haelt die wortmarke zweifarbig und klein', function (): void {
    $wortmarke = File::get(resource_path('views/components/wordmark.blade.php'));

    expect($wortmarke)->toContain('wordmark__dissent');

    $css = File::get(resource_path('css/app.css'));

    expect($css)->toContain('letter-spacing: var(--track-wordmark)')
        ->and($css)->toContain('text-transform: lowercase');
});

it('setzt den fokusring sichtbar und in agree', function (): void {
    // Ein entfernter Fokusring macht die Seite fuer die Tastatur
    // unbenutzbar - das faellt nur niemandem auf, der eine Maus hat.
    $css = File::get(resource_path('css/app.css'));

    expect($css)->toContain(':focus-visible')
        ->and($css)->toContain('outline: 2px solid var(--agree)');

    /*
     * Bis zum 23. August 2026 stand hier ein pauschales Verbot von
     * "outline: none". Das war das richtige Ziel mit dem falschen Mittel:
     * verboten gehoert nicht das Wort, sondern ein Fokus, den niemand
     * sieht. Ein <select> braucht die Ausnahme - dort trifft
     * :focus-visible auch den Mausklick, und ein umlaufender Ring bei
     * jedem Oeffnen sieht aus wie eine Auswahl.
     *
     * Die Regel lautet jetzt: wer den Ring wegnimmt, setzt an derselben
     * Stelle etwas Sichtbares an seinen Platz. Was zaehlt, steht in
     * ERSATZ - eine Aufzaehlung und keine Heuristik, damit "irgendwas mit
     * border" nicht durchrutscht.
     */
    $ersatz = ['text-decoration: underline', 'box-shadow:', 'background:'];

    preg_match_all('/([^{}]*)\{([^}]*outline:\s*(?:none|0)[^}]*)\}/', ohneKommentare($css), $treffer, PREG_SET_ORDER);

    foreach ($treffer as [, $selektor, $block]) {
        $hatErsatz = array_filter($ersatz, fn (string $e): bool => str_contains($block, $e));

        expect($hatErsatz)->not->toBeEmpty(
            'Fokus ohne sichtbaren Ersatz in '.trim($selektor)
        );
    }
});

it('schliesst jeden kommentar im stylesheet', function (): void {
    /*
     * Ein Kommentar, der nicht geschlossen wird, ist im CSS kein
     * Syntaxfehler mit Fehlermeldung, sondern ein stiller Verlust: der
     * Parser ueberspringt bis zum naechsten Block und reisst die
     * darauffolgende Regel mit.
     *
     * Genau das ist am 7. August 2026 passiert. Ein eingefuegter
     * Kommentarblock schloss den vorherigen nicht ab, die Regel
     * ".tally[aria-pressed=true] { color: var(--paper) }" fiel aus dem
     * Build - und die eigene Stimme stand danach in ihrer eigenen Farbe auf
     * ihrer eigenen Farbe. Sichtbar war ein farbiges Kaestchen ohne Zahl.
     *
     * Weder Pint noch Larastan noch Pest haben das gesehen: es ist kein
     * PHP. Vite baut es klaglos mit. Deshalb steht die Pruefung hier.
     */
    foreach (['app.css', 'tokens.css', 'fonts.css'] as $datei) {
        $inhalt = (string) file_get_contents(resource_path('css/'.$datei));

        $auf = substr_count($inhalt, '/*');
        $zu = substr_count($inhalt, '*/');

        expect($zu)->toBe($auf, "{$datei}: {$auf} mal /* und {$zu} mal */");
    }
});

it('haelt die dekorative linie aus der kontrastpflicht heraus, aber in der messung', function (): void {
    /*
     * --rule-soft ist die Umrandung der Karten und liegt hell bei 1,37:1 -
     * weit unter den 3:1, die das Projekt fuer Linien fordert. Das ist
     * Absicht: WCAG 1.4.11 gilt fuer Bedienelemente und Zustaende, nicht
     * fuer eine Rahmenlinie um einen Textblock, und die Karte hebt sich
     * ohnehin ueber --surface ab.
     *
     * Der Test haelt beides fest: die Ausnahme gilt genau fuer diesen einen
     * Token, und sie faellt nicht aus der Messung. Was nicht gemessen wird,
     * driftet.
     */
    Artisan::call('klatxt:contrast', ['--json' => true]);

    /** @var list<array{paar: string, grenze: float|int}> $bericht */
    $bericht = (array) json_decode(Artisan::output(), true);

    $fuer = fn (string $paar): array => array_values(
        array_filter($bericht, fn (array $befund): bool => $befund['paar'] === $paar)
    );

    $dekorativ = $fuer('rule-soft auf paper');

    expect($dekorativ)->not->toBeEmpty();

    foreach ($dekorativ as $befund) {
        expect((float) $befund['grenze'])->toBe(0.0);
    }

    // Und die tragende Linie behaelt ihre Grenze.
    $tragend = $fuer('rule auf paper');

    foreach ($tragend as $befund) {
        expect((float) $befund['grenze'])->toBeGreaterThan(0.0);
    }
});

it('faerbt den endstand ueber einen token, nicht ueber einen hexcode', function (): void {
    $css = (string) file_get_contents(resource_path('css/app.css'));

    expect($css)->toMatch('/\.contest-final\s*\{[^}]*color:\s*var\(--final\)/');
});

it('haelt grund und block in jeder darstellung auseinander', function (): void {
    /*
     * Die eine Zusage, an der die gesamte Blockstruktur haengt: --paper und
     * --surface tragen verschiedene Werte. Waeren sie gleich - wie vom
     * 9. bis zum 23. August 2026 -, saehe man von den Bloecken nichts, und
     * die Seite waere eine Flaeche mit Abstaenden darin. Der Fehler faellt
     * in keinem anderen Test auf: das Markup bliebe richtig, die Kontraste
     * blieben gruen, nur zu sehen waere nichts.
     */
    $themes = DesignTokens::themes();

    expect($themes)->not->toBeEmpty();

    foreach ($themes as $theme => $tokens) {
        expect($tokens['paper'] ?? null)->not->toBeNull("paper fehlt in {$theme}")
            ->and($tokens['surface'] ?? null)->not->toBeNull("surface fehlt in {$theme}")
            ->and($tokens['surface'])->not->toBe($tokens['paper'], "grund und block sind in {$theme} derselbe wert");
    }
});

it('setzt die bloecke auf eine flaeche und nicht auf eine linie', function (): void {
    // Flaeche und Trennlinie nebeneinander waeren zwei Mittel fuer eine
    // Aussage. Die Kachel traegt --surface, und die Trennung entsteht
    // ueber den Abstand zum naechsten Block.
    $css = ohneKommentare((string) file_get_contents(resource_path('css/app.css')));

    preg_match('/\.feed-item,[^{]*\{([^}]*)\}/', $css, $block);

    expect($block[1] ?? '')->not->toBeEmpty()
        ->and($block[1])->toContain('background: var(--surface)')
        ->and($block[1])->not->toContain('border');

    expect($css)->toMatch('/\.feed-item \+ \.feed-item,[^{]*\{[^}]*margin-top:/');
});

it('haelt die sortierleiste im takt der liste', function (): void {
    /*
     * Vier Werte, die beim naechsten Umbau still auseinanderlaufen wuerden.
     * Um die Sortierleiste herum steht seit dem 23. August 2026 ein
     * einziger Abstand: ueber ihr, unter ihr und zwischen ihrer Linie und
     * dem ersten Block derselbe Token. Vorher waren es drei verschiedene,
     * von denen einer sich mit einem negativen Rand wieder heraushob.
     * Faellt einer aus der Reihe, franst die Liste oben aus - sichtbar nur
     * im Screenshot, sonst nirgends.
     */
    $css = ohneKommentare((string) file_get_contents(resource_path('css/app.css')));

    preg_match('/\.sortbar\s*\{([^}]*)\}/', $css, $leiste);

    expect($leiste[1] ?? '')->not->toBeEmpty();

    // Der Zielwert wird abgeleitet, nicht danebengeschrieben: er ist der
    // Abstand, den die Leiste nach unten haelt.
    preg_match('/padding:\s*0\s+0\s+var\((--space-[a-z]+)\)\s*;/', $leiste[1], $takt);

    expect($takt[1] ?? null)->not->toBeNull();

    // Nach unten derselbe Wert noch einmal, als Rand an den ersten Block.
    expect($leiste[1])->toMatch('/margin-bottom:\s*var\('.$takt[1].'\)\s*;/');

    // Und nach oben: der Innenabstand, den eine Listenseite oben traegt.
    expect($css)->toMatch('/\.shell--listing\s*\{[^}]*padding-top:\s*var\('.$takt[1].'\)/');

    // Kein Gegenzug mehr an die Kopflinie. Er rechnete mit einem
    // Innenabstand, den es so nicht mehr gibt, und zoege die Leiste jetzt
    // aus dem Bild.
    expect($css)->not->toContain('.sortbar:first-child');

    // Die Linie haengt an der Leiste - eine leere Liste hat keinen ersten
    // Beitrag, an dem sie sonst haengen koennte.
    expect($leiste[1])->toMatch('/border-bottom:\s*1px solid var\(--rule\)\s*;/');
});

it('nimmt dem auswahlfeld den kasten, nicht den fokus', function (): void {
    /*
     * Bei einem <select> trifft :focus-visible auch den Mausklick. Der
     * umlaufende Ring stand deshalb bei jedem Oeffnen da und ist am
     * 23. August 2026 einer Unterstreichung gewichen.
     *
     * Der Test haelt die Grenze fest: outline: none allein waere ein
     * Verstoss gegen WCAG 2.4.7 und gegen die Regel ueber :focus-visible
     * ("nie entfernen, nur gestalten"). Es muss etwas an seine Stelle
     * treten.
     */
    $css = ohneKommentare((string) file_get_contents(resource_path('css/app.css')));

    preg_match('/\.sortbar__select:focus-visible\s*\{([^}]*)\}/', $css, $fokus);

    expect($fokus[1] ?? '')->not->toBeEmpty()
        ->and($fokus[1])->toContain('outline: none')
        ->and($fokus[1])->toContain('box-shadow: inset');
});
