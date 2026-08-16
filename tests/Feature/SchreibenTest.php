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
    $this->topic = Topic::firstWhere('name', 'Politik');
});

/** @return array<string, string> */
function beitragsdaten(array $ueberschreiben = []): array
{
    return array_merge([
        'absicht' => 'veroeffentlichen',
        'title' => 'Anwohnerparken zu subventionieren ist Umverteilung nach oben',
        'body' => str_repeat('Wer zwoelf Quadratmeter oeffentliche Flaeche fuer dreissig Euro im Jahr mietet, zahlt weniger als ein Kellerabteil kostet. ', 3),
        'topic_id' => Topic::firstWhere('name', 'Politik')->id,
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

it('laesst den eigenen veroeffentlichten beitrag korrigieren', function (): void {
    $post = app(PostService::class)->createPublished(
        $this->user, beitragsdaten()['title'], beitragsdaten()['body'], $this->topic
    );
    $vorher = $post->published_at;

    $this->actingAs($this->user)->get(route('posts.edit', $post))->assertOk();

    $this->actingAs($this->user)
        ->put(route('posts.update', $post), beitragsdaten([
            'title' => 'Anwohnerparken zu subventionieren ist Umverteilung von unten nach oben',
        ]))
        ->assertRedirect(route('posts.show', $post));

    $post->refresh();

    expect($post->title)->toBe('Anwohnerparken zu subventionieren ist Umverteilung von unten nach oben')

        // Die Spur der Bearbeitung. Sie ist der Grund, warum die Sperre
        // fallen konnte.
        ->and($post->edited_at)->not->toBeNull()

        // Und was unangetastet bleibt: der Beitrag ist von damals, nicht von
        // jetzt, und die Adresse ueberlebt jede Titelkorrektur (F3).
        ->and($post->published_at->timestamp)->toBe($vorher->timestamp)
        ->and($post->slug)->toBe('anwohnerparken-zu-subventionieren-ist-umverteilung-nach-oben')
        ->and($post->isDraft())->toBeFalse();
});

it('vermerkt keine bearbeitung, wenn sich nichts geaendert hat', function (): void {
    // Ein unveraendert abgeschicktes Formular ist keine Bearbeitung - und
    // ein "bearbeitet" ohne Bearbeitung waere eine falsche Angabe (E7).
    // trim(), weil die Middleware den abgeschickten Text trimmt: der Beitrag
    // muss so im Bestand liegen, wie er aus dem Formular zurueckkommt, sonst
    // waere der Vergleich schon durch ein Leerzeichen entschieden.
    $post = app(PostService::class)->createPublished(
        $this->user, beitragsdaten()['title'], trim(beitragsdaten()['body']), $this->topic
    );

    $this->actingAs($this->user)->put(route('posts.update', $post), beitragsdaten());

    expect($post->refresh()->edited_at)->toBeNull();
});

it('laesst einen veroeffentlichten beitrag nicht auf entwurfsniveau zurueckfallen', function (): void {
    // Ueber ein nachgebautes Formular liesse sich der Beitrag sonst auf zwei
    // Zeichen kuerzen und ohne Thema zuruecklassen: fuer einen Entwurf gelten
    // die vollen Regeln nicht.
    $post = app(PostService::class)->createPublished(
        $this->user, beitragsdaten()['title'], beitragsdaten()['body'], $this->topic
    );

    $this->actingAs($this->user)
        ->put(route('posts.update', $post), [
            'absicht' => 'entwurf',
            'title' => 'Kurz',
            'body' => 'Zu kurz.',
            'topic_id' => null,
        ])
        ->assertSessionHasErrors(['title', 'body', 'topic_id']);

    expect($post->refresh()->title)->toBe(beitragsdaten()['title'])
        ->and($post->isDraft())->toBeFalse();
});

it('zeigt die bearbeitung am beitrag und im markup', function (): void {
    // Die Spur ist der Grund, warum die Sperre fallen konnte: wer eine
    // Antwort liest, die neben einem geaenderten Satz steht, soll das
    // erkennen koennen - und ein Crawler soll dateModified sehen.
    $post = app(PostService::class)->createPublished(
        $this->user, beitragsdaten()['title'], beitragsdaten()['body'], $this->topic
    );

    // Vorher gibt es nichts zu vermerken.
    expect($this->get($post->canonicalUrl())->getContent())
        ->not->toContain('itemprop="dateModified"');

    $this->actingAs($this->user)->put(route('posts.update', $post), beitragsdaten([
        'body' => str_repeat('Ein neuer, ausreichend langer Text zur selben These. ', 5),
    ]));

    $html = $this->get($post->canonicalUrl())->getContent();

    expect($html)->toContain('itemprop="dateModified"')
        ->and($html)->toContain('bearbeitet');

    // Den Weg dorthin sieht nur das eigene Konto.
    expect($this->actingAs($this->user)->get($post->canonicalUrl())->getContent())
        ->toContain(route('posts.edit', $post));

    $fremd = User::factory()->create();

    expect($this->actingAs($fremd)->get($post->canonicalUrl())->getContent())
        ->not->toContain(route('posts.edit', $post));
});

it('laesst einen fremden veroeffentlichten beitrag weder bearbeiten noch loeschen', function (): void {
    $fremd = User::factory()->create();
    $post = app(PostService::class)->createPublished(
        $fremd, beitragsdaten()['title'], beitragsdaten()['body'], $this->topic
    );

    $this->actingAs($this->user)->get(route('posts.edit', $post))->assertForbidden();
    $this->actingAs($this->user)->put(route('posts.update', $post), beitragsdaten())->assertForbidden();

    // Fremd bleibt fremd. Seit dem 9. August 2026 darf das schreibende
    // Konto seinen Beitrag loeschen - jedes andere weiterhin nicht.
    $this->actingAs($this->user)->delete(route('posts.destroy', $post))->assertForbidden();

    expect($post->refresh()->title)->toBe(beitragsdaten()['title']);
});

it('loescht den eigenen beitrag ganz, solange keine antwort daran haengt', function (): void {
    $post = app(PostService::class)->createPublished(
        $this->user, beitragsdaten()['title'], beitragsdaten()['body'], $this->topic
    );

    $this->actingAs($this->user)
        ->delete(route('posts.destroy', $post))
        ->assertRedirect(route('account.show', ['reiter' => 'beitraege']));

    // Nichts haengt daran, also verschwindet die Zeile.
    expect(Post::find($post->id))->toBeNull();
});

it('nimmt beim eigenen beitrag mit antworten nur den eigenen text', function (): void {
    $post = app(PostService::class)->createPublished(
        $this->user, beitragsdaten()['title'], beitragsdaten()['body'], $this->topic
    );

    $andere = User::factory()->create();
    app(CommentService::class)->create($post, $andere, 'Diese antwort gehoert jemand anderem und bleibt stehen.');

    $this->actingAs($this->user)
        ->delete(route('posts.destroy', $post->fresh()))
        ->assertRedirect(route('posts.show', $post));

    $post->refresh();

    // Der Strang bleibt: die Antworten darunter gehoeren anderen.
    expect($post)->not->toBeNull();
    expect($post->isWithdrawn())->toBeTrue();
    expect(Comment::where('post_id', $post->id)->count())->toBe(1);

    $html = $this->get(route('posts.show', ['post' => $post->slug]))->assertOk()->getContent();

    expect($html)->toContain(__('klatxt.post.withdrawn_note'))
        ->toContain('Diese antwort gehoert jemand anderem und bleibt stehen.')
        ->not->toContain(beitragsdaten()['body']);
});

it('nimmt einen zurueckgezogenen beitrag aus liste, suche und sitemap', function (): void {
    $post = app(PostService::class)->createPublished(
        $this->user, beitragsdaten()['title'], beitragsdaten()['body'], $this->topic
    );

    app(CommentService::class)->create($post, User::factory()->create(), 'Eine antwort, damit der strang stehen bleibt.');

    $this->actingAs($this->user)->delete(route('posts.destroy', $post->fresh()));

    $this->get('/')->assertDontSee(beitragsdaten()['title']);

    $this->get(route('posts.show', ['post' => $post->slug]))
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex, follow', false);
});

it('loescht keinen beitrag zweimal', function (): void {
    $post = app(PostService::class)->createPublished(
        $this->user, beitragsdaten()['title'], beitragsdaten()['body'], $this->topic
    );

    app(CommentService::class)->create($post, User::factory()->create(), 'Eine antwort, damit der strang stehen bleibt.');

    $this->actingAs($this->user)->delete(route('posts.destroy', $post->fresh()));

    // Da ist nichts mehr, was verschwinden koennte.
    $this->actingAs($this->user)
        ->delete(route('posts.destroy', $post->fresh()))
        ->assertForbidden();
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
