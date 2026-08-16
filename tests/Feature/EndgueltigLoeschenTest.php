<?php

declare(strict_types=1);

use App\Actions\DeletePostPermanently;
use App\Models\Comment;
use App\Models\GoneSlug;
use App\Models\Post;
use App\Models\PostSlug;
use App\Models\User;
use App\Models\Vote;
use App\Services\VoteService;

/*
 * Endgueltig entfernte Beitraege.
 *
 * Bis zum 16. August 2026 blieb ein von der Moderation entfernter Beitrag
 * als Notiz stehen, damit die Antworten darunter nachvollziehbar blieben.
 * Der Preis war, dass ein wegen Rechtswidrigkeit entfernter Text unbefristet
 * in der Datenbank lag. Seitdem geht er ganz - und die Adresse sagt das
 * ehrlich: 410, nicht 404 und nicht 200 mit Hinweis.
 *
 * Fuer das Zurueckziehen durch das schreibende Konto gilt das ausdruecklich
 * NICHT. Die Antworten darunter gehoeren anderen; ein Knopf, der eine
 * strittige Diskussion samt fremder Beitraege loescht, waere das Gegenteil
 * dessen, wofuer klatxt da ist. Der letzte Test in dieser Datei bewacht das.
 */

function loesche(Post $post): void
{
    app(DeletePostPermanently::class)($post);
}

it('nimmt beitrag, antworten und stimmen mit', function (): void {
    $post = Post::factory()->create();
    $comment = Comment::factory()->for($post)->create();
    $antwort = Comment::factory()->for($post)->create(['parent_id' => $comment->id]);

    $stimmen = app(VoteService::class);
    $stimmen->cast(User::factory()->create(), $post, Vote::LIKE);
    $stimmen->cast(User::factory()->create(), $comment, Vote::DISLIKE);

    loesche($post);

    expect(Post::query()->whereKey($post->id)->exists())->toBeFalse()
        ->and(Comment::query()->whereKey([$comment->id, $antwort->id])->exists())->toBeFalse();

    // Stimmen haengen polymorph und damit ohne Fremdschluessel: ohne
    // ausdrueckliches Loeschen blieben sie als Zeilen stehen, die auf nichts
    // mehr zeigen - und zaehlten bei einer neu vergebenen ID wieder mit.
    expect(Vote::query()->where('votable_type', Post::class)->where('votable_id', $post->id)->exists())
        ->toBeFalse()
        ->and(Vote::query()->where('votable_type', Comment::class)->where('votable_id', $comment->id)->exists())
        ->toBeFalse();
});

it('liefert unter der alten adresse 410 statt 404', function (): void {
    $post = Post::factory()->create();
    $slug = $post->slug;

    loesche($post);

    $this->get('/'.$slug)->assertStatus(410);
});

it('liefert 410 auch fuer eine frueher vergebene adresse', function (): void {
    // Die geteilte URL von damals lieferte bis eben 301 auf die aktuelle.
    // Sie darf jetzt nicht in einem 404 landen, sondern muss dieselbe
    // Auskunft geben wie die aktuelle.
    $post = Post::factory()->create();
    PostSlug::create([
        'post_id' => $post->id,
        'slug' => 'die-erste-fassung-der-ueberschrift',
        'created_at' => now(),
    ]);

    loesche($post);

    $this->get('/die-erste-fassung-der-ueberschrift')->assertStatus(410);
    $this->get('/'.$post->slug)->assertStatus(410);
});

it('liefert 410 auch unter der alten adresse mit id', function (): void {
    $post = Post::factory()->create();
    $id = $post->id;

    loesche($post);

    $this->get('/beitrag/'.$id)->assertStatus(410);
});

it('laesst eine adresse, die es nie gab, weiterhin 404 sein', function (): void {
    // 410 heisst "gab es, ist weg". Es auf alles Unbekannte auszudehnen
    // waere eine Behauptung ueber Seiten, die nie existiert haben.
    $this->get('/diese-these-hat-es-nie-gegeben')->assertNotFound();
    $this->get('/beitrag/987654')->assertNotFound();
});

it('merkt sich jede adresse, unter der der beitrag erreichbar war', function (): void {
    $post = Post::factory()->create();
    PostSlug::create([
        'post_id' => $post->id,
        'slug' => 'eine-frueher-vergebene-adresse',
        'created_at' => now(),
    ]);

    loesche($post);

    expect(GoneSlug::query()->pluck('slug')->all())
        ->toContain($post->slug)
        ->toContain('eine-frueher-vergebene-adresse');
});

it('merkt sich nichts von einem entwurf', function (): void {
    // Ein Entwurf hatte nie eine oeffentliche Adresse. Es gibt nichts,
    // worueber Auskunft zu geben waere.
    $post = Post::factory()->draft()->create();

    loesche($post);

    expect(GoneSlug::query()->count())->toBe(0)
        ->and(Post::query()->whereKey($post->id)->exists())->toBeFalse();
});

it('laesst einen lebenden beitrag vor, der die adresse spaeter bekommt', function (): void {
    // Die Modellbindung greift vor der 410-Auskunft. Sonst waere eine
    // wiederverwendete Adresse dauerhaft unerreichbar.
    $alt = Post::factory()->create();
    $adresse = $alt->slug;

    loesche($alt);
    $this->get('/'.$adresse)->assertStatus(410);

    $neu = Post::factory()->create(['slug' => $adresse]);

    $this->get('/'.$adresse)->assertOk()->assertSee($neu->title);
});

it('laesst meldung und protokoll stehen', function (): void {
    // Der Nachweis nach Art. 17 DSA haengt an der Entscheidung, nicht am
    // Inhalt: der Wortlaut ist beim Entscheiden ins Protokoll gewandert.
    $post = Post::factory()->create();
    $report = meldung($post);

    loesche($post);

    expect($report->fresh())->not->toBeNull();
});

it('ruehrt das zurueckziehen durch das eigene konto nicht an', function (): void {
    // Die Grenze der ganzen Aenderung: hier bleibt der Strang stehen, weil
    // die Antworten darunter anderen gehoeren.
    $autor = User::factory()->create();
    $post = Post::factory()->for($autor)->create();
    Comment::factory()->for($post)->create(['body' => 'diese antwort gehoert jemand anderem.']);

    // comment_count ist denormalisiert und wird sonst von CommentService
    // mitgeschrieben. Ohne den Zaehler faende destroy() einen Beitrag ohne
    // Antworten vor und loeschte ihn - der Test pruefte dann das Gegenteil
    // dessen, was er soll.
    $post->forceFill(['comment_count' => 1])->save();

    $this->actingAs($autor)
        ->delete(route('posts.destroy', $post))
        ->assertRedirect(route('posts.show', $post));

    $this->get(route('posts.show', ['post' => $post->slug]))
        ->assertOk()
        ->assertSee('diese antwort gehoert jemand anderem.');

    expect(Post::query()->whereKey($post->id)->exists())->toBeTrue()
        ->and(GoneSlug::query()->count())->toBe(0);
});
