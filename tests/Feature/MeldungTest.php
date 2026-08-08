<?php

declare(strict_types=1);

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;

/**
 * Das Meldeformular gibt es seit dem 8. August 2026 nicht mehr.
 *
 * Meldungen nach Art. 16 DSA laufen ueber die Kontaktadresse. Die
 * Verordnung schreibt kein Formular vor - sie verlangt einen leicht
 * zugaenglichen elektronischen Weg und Angaben, die eine Pruefung
 * ermoeglichen. Beides muss die Kontaktseite dann auch hergeben, sonst
 * beschreiben die Nutzungsbedingungen ein Verfahren, das es nicht gibt.
 *
 * Diese Tests halten fest, dass der Weg vollstaendig weg ist - ein
 * uebersehener Knopf, der ins Leere fuehrt, waere schlechter als keiner.
 */
it('zeigt an keinem beitrag und an keiner antwort einen meldeweg', function (): void {
    $comment = Comment::factory()->create();

    $html = $this->actingAs(User::factory()->create())
        ->get(route('posts.show', ['post' => $comment->post->slug]))
        ->assertOk()
        ->getContent();

    expect($html)->not->toContain('/melden/')
        ->not->toContain('>melden<');
});

it('kennt keine route mehr, ueber die sich melden liesse', function (): void {
    $post = Post::factory()->create();

    $this->get('/melden/beitrag/'.$post->id)->assertNotFound();
    $this->post('/melden/beitrag/'.$post->id, [])->assertNotFound();

    $namen = array_keys(app('router')->getRoutes()->getRoutesByName());

    expect($namen)->not->toContain('reports.create')
        ->not->toContain('reports.store');
});

it('nennt auf der kontaktseite, was eine meldung enthalten muss', function (): void {
    /*
     * Art. 16 Abs. 2 DSA: eine Meldung muss hinreichend genau und
     * ausreichend begruendet sein. Ohne ein Formular, das danach fragt,
     * muss die Kontaktseite es sagen - sonst kommen Meldungen an, die sich
     * nicht bearbeiten lassen, und die Pflicht laeuft leer.
     */
    $html = $this->get(route('legal.kontakt'))->assertOk()->getContent();

    expect($html)->toContain('art. 16')
        // Die drei Angaben, ohne die eine Meldung nicht pruefbar ist.
        ->toContain('adresse des beitrags')
        ->toContain('begründung');
});

it('beschreibt in den nutzungsbedingungen den weg, den es wirklich gibt', function (): void {
    $html = $this->get(route('legal.terms'))->assertOk()->getContent();

    // Kein Verweis mehr auf einen Knopf unter jedem Beitrag.
    expect($html)->not->toContain('unter jedem beitrag und jeder antwort steht')
        ->toContain('art. 16')
        ->toContain('art. 17');
});
