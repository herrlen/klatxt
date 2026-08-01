<?php

declare(strict_types=1);

use App\Models\Comment;
use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use App\Models\Vote;
use App\Services\CommentService;
use App\Services\PostService;
use Database\Seeders\TopicSeeder;

beforeEach(function (): void {
    $this->seed(TopicSeeder::class);

    $this->user = User::factory()->create(['pseudonym' => 'seitenblick']);
    $this->autor = User::factory()->create(['pseudonym' => 'hallenbad']);

    $this->post = app(PostService::class)->createPublished(
        $this->autor,
        'Anwohnerparken zu subventionieren ist Umverteilung nach oben',
        str_repeat('Wer zwoelf Quadratmeter oeffentliche Flaeche mietet, zahlt weniger als ein Kellerabteil. ', 3),
        Topic::firstWhere('name', 'Stadt'),
    );
});

it('bewertet einen beitrag mit einem klick, ohne zu antworten', function (): void {
    // Der Kern der Sache: widersprechen, ohne erst etwas schreiben zu muessen.
    $this->actingAs($this->user)
        ->post(route('votes.post', $this->post), ['richtung' => Vote::DISSENT])
        ->assertRedirect(route('posts.show', $this->post));

    expect(Vote::count())->toBe(1)
        ->and(Comment::count())->toBe(0)
        ->and($this->post->fresh()->dissent_count)->toBe(1)
        ->and($this->post->fresh()->agree_count)->toBe(0);
});

it('zaehlt hoechstens eine stimme pro person und beitrag', function (): void {
    foreach (range(1, 5) as $i) {
        $this->actingAs($this->user)
            ->post(route('votes.post', $this->post), ['richtung' => Vote::AGREE]);
    }

    // Fuenf Klicks auf dieselbe Richtung sind kein fuenffacher Zuspruch -
    // sie sind ein Umschalten. Der Unique-Index laesst nichts anderes zu.
    expect(Vote::where('user_id', $this->user->id)->count())->toBeLessThanOrEqual(1);
});

it('wechselt die richtung und nimmt die stimme zurueck', function (): void {
    $this->actingAs($this->user)->post(route('votes.post', $this->post), ['richtung' => Vote::AGREE]);
    expect($this->post->fresh()->agree_count)->toBe(1);

    // Gegenrichtung wechselt.
    $this->actingAs($this->user)->post(route('votes.post', $this->post), ['richtung' => Vote::DISSENT]);
    expect($this->post->fresh()->agree_count)->toBe(0)
        ->and($this->post->fresh()->dissent_count)->toBe(1);

    // Dieselbe Richtung erneut nimmt zurueck.
    $this->actingAs($this->user)->post(route('votes.post', $this->post), ['richtung' => Vote::DISSENT]);
    expect($this->post->fresh()->dissent_count)->toBe(0)
        ->and(Vote::count())->toBe(0);
});

it('bewertet auch einen kommentar', function (): void {
    $comment = app(CommentService::class)->create($this->post, $this->autor, 'Sehe ich anders.');

    $this->actingAs($this->user)
        ->post(route('votes.comment', $comment), ['richtung' => Vote::AGREE])
        ->assertRedirect(route('posts.show', $this->post).'#k'.$comment->id);

    expect($comment->fresh()->agree_count)->toBe(1);
});

it('laesst gaeste nicht bewerten', function (): void {
    $this->post(route('votes.post', $this->post), ['richtung' => Vote::AGREE])
        ->assertRedirect(route('login'));

    expect(Vote::count())->toBe(0);
});

it('laesst ohne bestaetigte adresse nicht bewerten', function (): void {
    $unbestaetigt = User::factory()->unverified()->create();

    $this->actingAs($unbestaetigt)
        ->post(route('votes.post', $this->post), ['richtung' => Vote::AGREE])
        ->assertRedirect(route('verification.notice'));

    expect(Vote::count())->toBe(0);
});

it('nimmt keine erfundene richtung an', function (): void {
    $this->actingAs($this->user)
        ->post(route('votes.post', $this->post), ['richtung' => 'begeisterung'])
        ->assertSessionHasErrors('richtung');

    expect(Vote::count())->toBe(0);
});

it('bewertet keinen entwurf', function (): void {
    $entwurf = Post::factory()->draft()->create(['user_id' => $this->autor->id]);

    $this->actingAs($this->user)
        ->post(route('votes.post', $entwurf), ['richtung' => Vote::AGREE])
        ->assertNotFound();
});

it('zeigt die pfeile am beitrag und an jedem kommentar', function (): void {
    app(CommentService::class)->create($this->post, $this->autor, 'Sehe ich anders.');

    $html = $this->actingAs($this->user)
        ->get(route('posts.show', $this->post))
        ->assertOk()
        ->getContent();

    expect($html)->toContain(route('votes.post', $this->post))
        ->and($html)->toContain('▲')
        ->and($html)->toContain('▼');
});

it('markiert die eigene stimme, nicht nur ueber die farbe', function (): void {
    $this->actingAs($this->user)->post(route('votes.post', $this->post), ['richtung' => Vote::AGREE]);

    $html = $this->actingAs($this->user)->get(route('posts.show', $this->post))->getContent();

    // aria-pressed sagt der Sprachausgabe, was die Farbe dem Auge sagt.
    expect($html)->toContain('aria-pressed="true"');
});

it('zeigt gaesten einen hinweis statt eines knopfes', function (): void {
    $html = $this->get(route('posts.show', $this->post))->getContent();

    expect($html)->toContain('anmelden, um zu bewerten.')
        ->and($html)->not->toContain(route('votes.post', $this->post));
});

it('begrenzt das bewerten pro stunde', function (): void {
    // 120 Klicks reichen fuer jedes echte Lesepensum und stoppen ein Skript.
    $posts = Post::factory()->count(3)->for($this->autor)->create();

    foreach (range(1, 121) as $i) {
        $antwort = $this->actingAs($this->user)
            ->post(route('votes.post', $posts->first()), ['richtung' => Vote::AGREE]);

        if ($antwort->status() === 429) {
            expect($i)->toBeGreaterThan(120);

            return;
        }
    }

    $this->fail('Das Limit hat nicht gegriffen.');
});
