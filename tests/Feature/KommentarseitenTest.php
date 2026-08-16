<?php

declare(strict_types=1);

use App\Actions\DeletePostPermanently;
use App\Models\Comment;
use App\Models\Post;
use App\Services\CommentService;

/*
 * Echte Kommentar-Paginierung, /{slug}/seite/2.
 *
 * Der Punkt ist nicht das Blättern, sondern was daran hängt: Antworten auf
 * Seite 2 müssen zitierfähig bleiben. Ein Canonical auf Seite 1 nähme ihnen
 * jede Chance, je in einer Antwortmaschine aufzutauchen - und genau die
 * Antworten sind bei klatxt der Inhalt.
 */

function strangMit(int $wurzeln, int $proSeite = 3): Post
{
    config(['klatxt.comments_per_page' => $proSeite]);

    $post = Post::factory()->create();

    for ($i = 0; $i < $wurzeln; $i++) {
        Comment::factory()->for($post)->create([
            'body' => "wurzel nummer {$i}.",
            'path' => str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
            'parent_id' => null,
        ]);
    }

    $post->forceFill(['comment_count' => $wurzeln])->save();

    return $post->refresh();
}

it('bleibt ohne zweite seite genau eine seite', function (): void {
    $post = strangMit(2);

    expect(app(CommentService::class)->pages($post))->toBe(1);

    $this->get($post->canonicalUrl())
        ->assertOk()
        ->assertDontSee('seite 1 von', false);
});

it('zerschneidet einen strang nicht zwischen zwei seiten', function (): void {
    // Eine Seite ist eine Menge vollstaendiger Straenge. Eine Antwort ohne
    // die Frage zu zeigen, auf die sie antwortet, waere im Foren-Markup die
    // Behauptung einer Verschachtelung, deren obere Haelfte woanders steht.
    $post = strangMit(1, proSeite: 1);

    $wurzel = Comment::query()->where('post_id', $post->id)->first();
    Comment::factory()->for($post)->create([
        'body' => 'die antwort auf die wurzel.',
        'path' => $wurzel->path.'.0001',
        'parent_id' => $wurzel->id,
    ]);

    $this->get($post->canonicalUrl())
        ->assertOk()
        ->assertSee('wurzel nummer 0.')
        ->assertSee('die antwort auf die wurzel.');
});

it('verteilt die wurzeln auf seiten', function (): void {
    $post = strangMit(7, proSeite: 3);

    expect(app(CommentService::class)->pages($post))->toBe(3);

    $this->get($post->canonicalUrl())
        ->assertOk()
        ->assertSee('wurzel nummer 0.')
        ->assertSee('wurzel nummer 2.')
        ->assertDontSee('wurzel nummer 3.');

    $this->get($post->pageUrl(2))
        ->assertOk()
        ->assertSee('wurzel nummer 3.')
        ->assertDontSee('wurzel nummer 0.');
});

it('zeigt auf sich selbst, nicht auf seite eins', function (): void {
    $post = strangMit(7, proSeite: 3);

    $this->get($post->pageUrl(2))
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.$post->pageUrl(2).'"', false)
        ->assertDontSee('<link rel="canonical" href="'.$post->canonicalUrl().'"', false);
});

it('traegt ab seite zwei einen eigenen titel', function (): void {
    // Zwei Seiten mit demselben Titel sind fuer eine Trefferliste dieselbe.
    $post = strangMit(7, proSeite: 3);

    $this->get($post->pageUrl(2))->assertOk()->assertSee('seite 2', false);
});

it('fuehrt seite eins dauerhaft auf die adresse ohne zusatz', function (): void {
    $post = strangMit(7, proSeite: 3);

    $this->get($post->canonicalUrl().'/seite/1')
        ->assertStatus(301)
        ->assertRedirect($post->canonicalUrl());
});

it('kennt keine seite hinter der letzten', function (): void {
    // Sonst entstehen beliebig viele Adressen mit demselben Inhalt.
    $post = strangMit(7, proSeite: 3);

    $this->get($post->pageUrl(4))->assertNotFound();
    $this->get($post->pageUrl(99))->assertNotFound();
});

it('blaettert mit echten links im ersten html', function (): void {
    // Kein Nachladen: was nicht im ersten HTML steht, existiert fuer eine
    // Antwortmaschine nicht.
    $post = strangMit(7, proSeite: 3);

    $this->get($post->pageUrl(2))
        ->assertOk()
        ->assertSee('rel="prev"', false)
        ->assertSee('rel="next"', false)
        ->assertSee($post->pageUrl(3), false)
        ->assertSee('seite 2 von 3');

    // Auf der letzten Seite gibt es kein Weiter.
    $this->get($post->pageUrl(3))
        ->assertOk()
        ->assertSee('rel="prev"', false)
        ->assertDontSee('rel="next"', false);
});

it('liefert die seite eines verschwundenen beitrags als 410', function (): void {
    $post = strangMit(2);
    $adresse = $post->pageUrl(2);

    app(DeletePostPermanently::class)($post);

    $this->get($adresse)->assertStatus(410);
});
