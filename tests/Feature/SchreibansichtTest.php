<?php

declare(strict_types=1);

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
