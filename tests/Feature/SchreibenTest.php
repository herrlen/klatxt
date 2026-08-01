<?php

declare(strict_types=1);

use App\Models\Comment;
use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use App\Services\CommentService;
use App\Services\PostService;
use Database\Seeders\TopicSeeder;

beforeEach(function (): void {
    $this->seed(TopicSeeder::class);

    $this->user = User::factory()->create(['pseudonym' => 'seitenblick']);
    $this->topic = Topic::firstWhere('name', 'Stadt');
});

/** @return array<string, string> */
function beitragsdaten(array $ueberschreiben = []): array
{
    return array_merge([
        'absicht' => 'veroeffentlichen',
        'title' => 'Anwohnerparken zu subventionieren ist Umverteilung nach oben',
        'body' => str_repeat('Wer zwoelf Quadratmeter oeffentliche Flaeche fuer dreissig Euro im Jahr mietet, zahlt weniger als ein Kellerabteil kostet. ', 3),
        'topic_id' => Topic::firstWhere('name', 'Stadt')->id,
    ], $ueberschreiben);
}

/*
 * Beitrag schreiben
 */

it('veroeffentlicht einen vollstaendigen beitrag', function (): void {
    $this->actingAs($this->user)
        ->post(route('posts.store'), beitragsdaten())
        ->assertRedirect(route('posts.show', Post::first()));

    $post = Post::sole();

    expect($post->user_id)->toBe($this->user->id)
        ->and($post->topic_id)->toBe($this->topic->id)
        ->and($post->isDraft())->toBeFalse()
        ->and($post->last_activity_at)->not->toBeNull();
});

it('speichert einen unfertigen entwurf, ohne die grenzen zu erzwingen', function (): void {
    // Genau das ist der Zweck eines Entwurfs: er darf noch nichts sein.
    $this->actingAs($this->user)
        ->post(route('posts.store'), [
            'absicht' => 'entwurf',
            'title' => 'Kurz',
            'body' => 'Erst der Anfang.',
            'topic_id' => null,
        ])
        ->assertRedirect(route('posts.edit', Post::first()));

    $post = Post::sole();

    expect($post->isDraft())->toBeTrue()
        ->and($post->topic_id)->toBeNull()
        ->and($post->title)->toBe('Kurz');
});

it('verlangt zum veroeffentlichen titel, thema und mindestlaenge', function (array $daten, string $feld): void {
    $this->actingAs($this->user)
        ->post(route('posts.store'), beitragsdaten($daten))
        ->assertSessionHasErrors($feld);

    expect(Post::count())->toBe(0);
})->with([
    'ohne thema' => [['topic_id' => null], 'topic_id'],
    'titel zu kurz' => [['title' => 'Zu kurz'], 'title'],
    'text zu kurz' => [['body' => 'Deutlich unter zweihundert Zeichen.'], 'body'],
]);

it('nimmt kein thema an, das es nicht gibt', function (): void {
    $this->actingAs($this->user)
        ->post(route('posts.store'), beitragsdaten(['topic_id' => 99999]))
        ->assertSessionHasErrors('topic_id');
});

it('macht aus einem entwurf beim veroeffentlichen keinen zweiten beitrag', function (): void {
    $this->actingAs($this->user)->post(route('posts.store'), [
        'absicht' => 'entwurf',
        'title' => 'Anwohnerparken zu subventionieren ist Umverteilung nach oben',
        'body' => 'Noch zu kurz.',
    ]);

    $entwurf = Post::sole();

    $this->actingAs($this->user)
        ->put(route('posts.update', $entwurf), beitragsdaten())
        // fresh(), weil der Slug erst beim Veroeffentlichen entsteht - die
        // Adresse des Beitrags gibt es vor diesem Aufruf noch nicht.
        ->assertRedirect(route('posts.show', $entwurf->fresh()));

    expect(Post::count())->toBe(1)
        ->and($entwurf->fresh()->isDraft())->toBeFalse();
});

it('laesst niemanden einen fremden entwurf bearbeiten oder loeschen', function (): void {
    $fremd = User::factory()->create();
    $entwurf = Post::factory()->draft()->create(['user_id' => $fremd->id]);

    $this->actingAs($this->user)->get(route('posts.edit', $entwurf))->assertForbidden();
    $this->actingAs($this->user)->put(route('posts.update', $entwurf), beitragsdaten())->assertForbidden();
    $this->actingAs($this->user)->delete(route('posts.destroy', $entwurf))->assertForbidden();

    expect(Post::count())->toBe(1);
});

it('laesst einen veroeffentlichten beitrag nicht mehr umschreiben', function (): void {
    // Sonst stuenden fremde Antworten neben einer Behauptung, die es nie gab.
    $post = app(PostService::class)->createPublished(
        $this->user, beitragsdaten()['title'], beitragsdaten()['body'], $this->topic
    );

    $this->actingAs($this->user)->get(route('posts.edit', $post))->assertForbidden();
});

it('laesst ohne bestaetigte adresse nicht schreiben', function (): void {
    $unbestaetigt = User::factory()->unverified()->create();

    $this->actingAs($unbestaetigt)->get(route('posts.create'))
        ->assertRedirect(route('verification.notice'));

    $this->actingAs($unbestaetigt)->post(route('posts.store'), beitragsdaten())
        ->assertRedirect(route('verification.notice'));

    expect(Post::count())->toBe(0);
});

it('begrenzt beitraege auf die tagesmenge aus der config', function (): void {
    config()->set('klatxt.writing.posts_per_day', 2);

    foreach (range(1, 2) as $i) {
        $this->actingAs($this->user)
            ->post(route('posts.store'), beitragsdaten())
            ->assertRedirect();
    }

    $this->actingAs($this->user)
        ->post(route('posts.store'), beitragsdaten())
        ->assertStatus(429);

    expect(Post::count())->toBe(2);
});

/*
 * Antworten
 */

it('legt eine antwort an der vorhergesagten position an', function (): void {
    $post = app(PostService::class)->createPublished(
        $this->user, beitragsdaten()['title'], beitragsdaten()['body'], $this->topic
    );

    // Was das Formular ankuendigt, muss danach auch dastehen.
    $angekuendigt = $this->actingAs($this->user)->get(route('comments.create', $post));
    $angekuendigt->assertOk()->assertSee('1', false);

    $this->actingAs($this->user)
        ->post(route('comments.store', $post), ['body' => 'Sehe ich anders.', 'stance' => 'dissent'])
        ->assertRedirect();

    expect(Comment::sole()->position)->toBe('1');
});

it('haengt eine antwort unter den richtigen elternkommentar', function (): void {
    $post = app(PostService::class)->createPublished(
        $this->user, beitragsdaten()['title'], beitragsdaten()['body'], $this->topic
    );
    $eltern = app(CommentService::class)->create($post, $this->user, 'Erste Ebene.');

    $vorschau = $this->actingAs($this->user)
        ->get(route('comments.create', ['post' => $post, 'parent' => $eltern]));

    $vorschau->assertOk()->assertSee('1.1');

    $this->actingAs($this->user)->post(
        route('comments.store', ['post' => $post, 'parent' => $eltern]),
        ['body' => 'Zweite Ebene.', 'stance' => 'agree']
    );

    expect(Comment::latest('id')->first()->position)->toBe('1.1');
});

it('weist einen elternkommentar aus einem fremden beitrag ab', function (): void {
    $a = app(PostService::class)->createPublished(
        $this->user, beitragsdaten()['title'], beitragsdaten()['body'], $this->topic
    );
    $b = app(PostService::class)->createPublished(
        $this->user, 'Ein anderer Beitrag mit ausreichend langem Titel', beitragsdaten()['body'], $this->topic
    );
    $fremdesEltern = app(CommentService::class)->create($b, $this->user, 'Gehoert zu B.');

    $this->actingAs($this->user)
        ->post(route('comments.store', ['post' => $a, 'parent' => $fremdesEltern]), ['body' => 'Passt nicht.', 'stance' => 'agree'])
        ->assertNotFound();

    expect(Comment::count())->toBe(1);
});

it('nimmt auf einen entwurf keine antworten an', function (): void {
    $entwurf = Post::factory()->draft()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user)
        ->post(route('comments.store', $entwurf), ['body' => 'Geht nicht.', 'stance' => 'agree'])
        ->assertNotFound();
});

it('verlangt eine haltung, bevor geantwortet wird', function (): void {
    $post = app(PostService::class)->createPublished(
        $this->user, beitragsdaten()['title'], beitragsdaten()['body'], $this->topic
    );

    // Ohne Festlegung geht es nicht weiter - das ist der Zweck.
    $this->actingAs($this->user)
        ->post(route('comments.store', $post), ['body' => 'Ohne Haltung.'])
        ->assertSessionHasErrors('stance');

    expect(Comment::count())->toBe(0);

    $this->actingAs($this->user)
        ->post(route('comments.store', $post), ['body' => 'Mit Haltung.', 'stance' => 'dissent'])
        ->assertRedirect();

    expect(Comment::sole()->stance)->toBe('dissent');
});

it('weist eine erfundene haltung ab', function (): void {
    $post = app(PostService::class)->createPublished(
        $this->user, beitragsdaten()['title'], beitragsdaten()['body'], $this->topic
    );

    $this->actingAs($this->user)
        ->post(route('comments.store', $post), ['body' => 'Test.', 'stance' => 'begeisterung'])
        ->assertSessionHasErrors('stance');
});

it('weist die haltung ab, wenn der umschalter aus ist', function (): void {
    // Ein abgeschaltetes Merkmal soll auch ueber ein nachgebautes
    // Formular dicht sein - still verwerfen waere schlechter.
    config()->set('klatxt.features.stance_selector', false);

    $post = app(PostService::class)->createPublished(
        $this->user, beitragsdaten()['title'], beitragsdaten()['body'], $this->topic
    );

    $this->actingAs($this->user)
        ->post(route('comments.store', $post), ['body' => 'Mit Haltung.', 'stance' => 'agree'])
        ->assertSessionHasErrors('stance');
});

it('zeigt den haltungsumschalter, solange er eingeschaltet ist', function (): void {
    $post = app(PostService::class)->createPublished(
        $this->user, beitragsdaten()['title'], beitragsdaten()['body'], $this->topic
    );

    $this->actingAs($this->user)->get(route('comments.create', $post))
        ->assertOk()
        ->assertSee('nachfrage');

    config()->set('klatxt.features.stance_selector', false);

    $this->actingAs($this->user)->get(route('comments.create', $post))
        ->assertOk()
        ->assertDontSee('nachfrage');
});

it('begrenzt kommentare auf die stundenmenge aus der config', function (): void {
    config()->set('klatxt.writing.comments_per_hour', 2);

    $post = app(PostService::class)->createPublished(
        $this->user, beitragsdaten()['title'], beitragsdaten()['body'], $this->topic
    );

    foreach (range(1, 2) as $i) {
        $this->actingAs($this->user)
            ->post(route('comments.store', $post), ['body' => "Antwort {$i}.", 'stance' => 'agree'])
            ->assertRedirect();
    }

    $this->actingAs($this->user)
        ->post(route('comments.store', $post), ['body' => 'Eine zu viel.', 'stance' => 'agree'])
        ->assertStatus(429);

    expect(Comment::count())->toBe(2);
});
