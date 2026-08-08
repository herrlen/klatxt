<?php

declare(strict_types=1);

use App\Models\Post;

/*
 * Produktregeln rund um das Bewertungsfenster.
 *
 * Eigene Datei und nicht ans Ende von ProduktregelnTest.php gehaengt: das
 * ist eine PHPUnit-Klasse, und Pest uebernimmt eine Datei, sobald darin
 * ein it() steht - die elf Klassenmethoden liefen danach nicht mehr, ohne
 * dass irgendetwas rot wurde. Der Test ganz unten haelt das fest.
 */

it('laesst abgeschlossene beitraege in der liste, hinter den offenen', function (): void {
    $offen = Post::factory()->create([
        'title' => 'Hier laeuft die Bewertung noch',
        'controversy' => 1.0,
    ]);

    $zu = Post::factory()->create([
        'title' => 'Hier steht der Stand bereits fest',
        // Deutlich strittiger - und trotzdem hinten, weil abgeschlossen.
        'controversy' => 99.0,
    ]);
    $zu->forceFill(['votes_close_at' => now()->subDay()])->save();

    $html = test()->get('/?sort=umstritten')->assertOk()->getContent();

    // Bis zum 8. August 2026 verschwand der abgeschlossene Beitrag aus der
    // Liste. Er bleibt jetzt stehen.
    expect($html)->toContain($offen->title)->toContain($zu->title);

    expect(Post::query()->published()->sorted('umstritten')->pluck('id')->all())
        ->toBe([$offen->id, $zu->id]);
});

it('sortiert nach datum, ohne den bewertungsstand vorzuziehen', function (): void {
    $alt = Post::factory()->create(['published_at' => now()->subYear()]);
    $alt->forceFill(['votes_close_at' => now()->subDay()])->save();

    $neu = Post::factory()->create(['published_at' => now()]);

    // Bei "neu" gilt das Datum und sonst nichts - eine Vorsortierung nach
    // dem Fenster waere ein Bruch der Chronologie.
    expect(Post::query()->published()->sorted('neu')->pluck('id')->all())
        ->toBe([$neu->id, $alt->id]);
});

it('liefert unter archiv ausschliesslich abgeschlossene beitraege', function (): void {
    $offen = Post::factory()->create(['title' => 'Hier laeuft die Bewertung noch']);

    $zu = Post::factory()->create(['title' => 'Hier steht der Stand bereits fest']);
    $zu->forceFill(['votes_close_at' => now()->subDay()])->save();

    test()->get(route('archive'))
        ->assertOk()
        ->assertSee($zu->title)
        ->assertDontSee($offen->title);
});

it('haelt einen beitragstitel vom archiv fern', function (): void {
    expect(config('seo.slug.reserved'))->toContain('archiv');
});

it('mischt in keiner datei phpunit-klasse und pest', function (): void {
    /*
     * Am 7. August 2026 sind auf diese Weise elf Tests verschwunden -
     * lautlos. Pest laedt die Datei, uebernimmt sie wegen der it()-Aufrufe
     * und fuehrt die Klassenmethoden nicht mehr aus. Die Suite blieb gruen,
     * die Zahl der Tests aenderte sich unauffaellig, und die Regeln aus A1
     * waren zwei Tage lang ungeprueft.
     */
    $gemischt = [];

    foreach (glob(base_path('tests/*/*.php')) as $datei) {
        $inhalt = (string) file_get_contents($datei);

        $klasse = preg_match('/^class \w+ extends /m', $inhalt) === 1;
        $pest = preg_match('/^(it|test)\(/m', $inhalt) === 1;

        if ($klasse && $pest) {
            $gemischt[] = basename($datei);
        }
    }

    expect($gemischt)->toBe([]);
});

it('zeigt die restzeit sekundengenau und fett', function (): void {
    /*
     * Ersetzt den Test "zeigt die restzeit ohne sekunden an" vom
     * 7. August 2026. E7 hat den Verzicht auf die Sekundenanzeige zwei Tage
     * getragen und gibt ihn am 8. August ausdruecklich auf.
     *
     * Was der Test weiterhin festhaelt: ohne JavaScript steht eine
     * vollstaendige Angabe da. Der Server nennt einen Zeitpunkt, keine
     * Restdauer - eine Restdauer im HTML waere schon nach einer Sekunde
     * falsch.
     */
    $post = Post::factory()->create();

    $html = test()->get(route('posts.show', ['post' => $post->slug]))
        ->assertOk()->getContent();

    expect($html)->toContain('data-votes-close')
        ->toContain('bewertbar bis')
        ->toContain('data-unit-second');

    // Die Einheiten kommen aus lang/de, nicht aus dem Skript (E3).
    expect(array_keys((array) __('klatxt.vote.units')))
        ->toBe(['day', 'hour', 'minute', 'second']);

    // Fett ja, Farbe und Bewegung nein - so steht es in E7.
    $css = (string) file_get_contents(resource_path('css/app.css'));

    expect($css)->toContain('.voting-window {')
        ->toContain('font-weight: var(--weight-strong);');

    expect($css)->not->toMatch('/\.voting-window[^{]*\{[^}]*animation/');
    expect($css)->not->toMatch('/\.voting-window[^{]*\{[^}]*transition/');
});
