<?php

declare(strict_types=1);

use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use Database\Seeders\TopicSeeder;
use Illuminate\Support\Facades\File;

/*
 * Die Schreibansicht.
 *
 * Geprueft wird, was an ihr messbar ist: dass jedes Thema eine eigene, in
 * Tokens hinterlegte Flaeche traegt, dass die Auswahl nicht allein an der
 * Farbe haengt, und dass ein fokussiertes Feld nicht hinter der
 * Bildschirmtastatur landet.
 */

beforeEach(function (): void {
    $this->seed(TopicSeeder::class);
    $this->nutzer = User::factory()->create();
});

it('gibt jedem thema eine eigene flaeche aus den tokens', function (): void {
    $html = $this->actingAs($this->nutzer)->get(route('posts.create'))->assertOk()->getContent();

    $css = File::get(resource_path('css/app.css'));
    $tokens = File::get(resource_path('css/tokens.css'));

    foreach (Topic::orderBy('name')->get() as $thema) {
        // Die Klasse haengt am Slug, nicht an der Reihenfolge.
        expect($html)->toContain('topic__label topic__label--'.$thema->slug);

        // Und dahinter steht ein Token, kein Farbwert im Stylesheet.
        expect($css)->toContain('.topic__label--'.$thema->slug.' { background: var(--topic-'.$thema->slug.'); }')
            ->and($tokens)->toContain('--topic-'.$thema->slug.':');
    }
});

it('prueft jede themenfarbe im kontrastbefehl', function (): void {
    // Eine Farbe, die niemand in PAARE eintraegt, faellt still aus der
    // Pruefung - und A4 waere ein Merge-Blocker ohne Blockade.
    $befehl = File::get(app_path('Console/Commands/CheckContrast.php'));

    foreach (Topic::orderBy('name')->get() as $thema) {
        expect($befehl)->toContain("'hinten' => 'topic-".$thema->slug."'");
    }

    $this->artisan('klatxt:contrast')->assertSuccessful();
});

it('stellt das textfeld vor die themenwahl', function (): void {
    // Die Themenwahl stand zwischen Titel und Textfeld und schob das
    // eigentliche Schreibfeld unter die Falz: wer den Titel getippt hatte,
    // sah als Naechstes zehn Kacheln statt der Zeile, in die er schreiben
    // will.
    $html = $this->actingAs($this->nutzer)->get(route('posts.create'))->assertOk()->getContent();

    $titel = strpos($html, 'data-write-title');
    $text = strpos($html, 'data-write-body');
    $themen = strpos($html, 'class="topics"');

    expect($titel)->toBeLessThan($text)
        ->and($text)->toBeLessThan($themen);

    // Und das Feld heisst nach dem, was hineingehoert.
    expect($html)->toContain('Text')
        ->and($html)->not->toContain('>Position<');
});

it('zeigt die gewaehlte auswahl nicht allein ueber die farbe', function (): void {
    $css = File::get(resource_path('css/app.css'));

    // Die Flaeche gehoert dem Thema, der Rahmen der Wahl (E6).
    expect($css)->toContain('.topic__input:checked + .topic__label {')
        ->and($css)->toContain('border: 2px solid var(--ink);');
});

it('holt jedes schreibfeld in den sichtbaren bereich', function (): void {
    $beitrag = $this->actingAs($this->nutzer)->get(route('posts.create'))->getContent();

    // Titel und Position in der Schreibansicht.
    expect(substr_count($beitrag, 'data-autoscroll'))->toBe(2);

    // Und dieselbe Kennzeichnung am Kommentarfeld - ein Verhalten fuer alle
    // Felder (E5).
    $kommentar = File::get(resource_path('views/comments/form.blade.php'));
    expect($kommentar)->toContain('data-autoscroll');

    // Die Tastatur soll den Viewport verkleinern statt ihn zu ueberlagern.
    expect($beitrag)->toContain('interactive-widget=resizes-content');

    $js = File::get(resource_path('js/app.js'));
    expect($js)->toContain("block: 'center'")
        ->and(File::get(resource_path('css/app.css')))->toContain('scroll-margin-top:');
});

it('nimmt dem eingabefeld das blau, ohne den fokusring zu nehmen', function (): void {
    // Das Blau war nie der Browser-Standard, sondern --agree aus dem
    // eigenen System. Entfernt wird die Farbe, nicht die Anzeige.
    $css = File::get(resource_path('css/app.css'));

    expect($css)->toContain('.write__title:focus-visible,')
        ->and($css)->toContain('outline-color: var(--ink);')
        ->and($css)->toContain('border-bottom: 2px solid var(--ink);')

        // Der Ring bleibt global bestehen.
        ->and($css)->toContain('outline: 2px solid var(--agree)');
});

it('setzt die antwortansicht in ink und nur das pseudonym in muted', function (): void {
    // Ueberall sonst traegt --muted alles Sekundaere. Auf dieser Seite ist
    // nichts sekundaer - sie tut genau eine Sache. Umgekehrt ist das
    // Pseudonym im Zitat der einzige Teil, der wirklich Beiwerk ist:
    // geantwortet wird auf das Argument, nicht auf die Person.
    $beitrag = Post::factory()->for($this->nutzer)->create(['published_at' => now()]);

    $html = $this->actingAs($this->nutzer)
        ->get(route('comments.create', $beitrag))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('<div class="reply">');

    $css = File::get(resource_path('css/app.css'));

    expect($css)->toContain('.reply .pseudonym {')
        ->and($css)->toContain('.reply .write__label,')
        ->and($css)->toContain('.reply .stance__label,');
});

it('faerbt die geteilten bausteine nur auf der antwortansicht um', function (): void {
    // .meta, .write__label und .empty-note stehen auf jeder Ansicht. Sie
    // global umzufaerben waere keine Aenderung an der Antwortansicht.
    $css = File::get(resource_path('css/app.css'));

    // Die Grundregel bleibt, wie sie war.
    expect($css)->toContain(".meta,\n.position,\n.counter,\n.mono {");

    // Und jede Umfaerbung haengt am Praefix.
    preg_match('/\.reply [^{]*\{[^}]*\}/s', $css, $treffer);
    expect($treffer[0] ?? '')->toContain('color: var(--ink)');
});
