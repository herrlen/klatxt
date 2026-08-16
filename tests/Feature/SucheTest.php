<?php

declare(strict_types=1);

use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use App\Services\CommentService;
use App\Services\PostService;
use App\Services\SearchService;
use Database\Seeders\TopicSeeder;

/*
 * Die Suche.
 *
 * Diese Tests liefen einmal an der wichtigsten Eigenschaft vorbei: Solange die
 * Suche auf MySQL einen Volltextindex nutzte und auf SQLite - also hier - LIKE,
 * prueften sie einen Weg, den in Produktion niemand nahm. Der Unterschied fiel
 * erst am fertigen System auf. Seitdem gibt es nur noch einen Weg, und der
 * Kompositum-Test unten ist der Waechter darueber.
 */

beforeEach(function (): void {
    $this->seed(TopicSeeder::class);

    $this->autor = User::factory()->create(['pseudonym' => 'hallenbad']);
    $this->thema = Topic::firstWhere('name', 'Politik');

    $this->post = app(PostService::class)->createPublished(
        $this->autor,
        'Anwohnerparken zu subventionieren ist Umverteilung nach oben',
        str_repeat('Wer zwoelf Quadratmeter Strassenraum mietet, zahlt weniger als fuer ein Kellerabteil. ', 3),
        $this->thema,
    );
});

it('findet beitraege, antworten, themen und konten', function (): void {
    app(CommentService::class)->create($this->post, $this->autor, 'Das Kellerabteil ist ein gutes Bild.');

    $treffer = app(SearchService::class)->search('Kellerabteil');

    expect($treffer['posts'])->toHaveCount(1)
        ->and($treffer['comments'])->toHaveCount(1)
        ->and($treffer['total'])->toBe(2);

    expect(app(SearchService::class)->search('Politik')['topics'])->toHaveCount(1);
    expect(app(SearchService::class)->search('hallenbad')['people'])->toHaveCount(1);
});

it('findet auch den teil eines wortes, nicht nur ganze woerter', function (): void {
    // Der Test, der gefehlt hat. Im Deutschen ist das Kompositum der
    // Normalfall: wer "parken" tippt, meint "Anwohnerparken", und wer
    // "verbot" tippt, meint "Verbrennerverbot". Ein Volltextindex trifft nur
    // ganze Woerter und fand deshalb keins von beiden - aufgefallen ist das
    // erst am fertigen System, weil hier immer schon LIKE lief.
    expect(app(SearchService::class)->search('parken')['posts'])->toHaveCount(1);

    app(CommentService::class)->create(
        $this->post,
        $this->autor,
        'Ein Stellplatzschluessel loest das Problem nicht.',
    );

    expect(app(SearchService::class)->search('platz')['comments'])->toHaveCount(1);
});

it('weist zu kurze anfragen ab, statt fast alles zu treffen', function (): void {
    expect(app(SearchService::class)->search('ab')['total'])->toBe(0);

    $this->get(route('search', ['q' => 'ab']))
        ->assertOk()
        ->assertSee('mindestens 3 zeichen', false);
});

it('haelt entwuerfe aus den treffern heraus', function (): void {
    $entwurf = Post::factory()->draft()->create([
        'user_id' => $this->autor->id,
        'title' => 'Ein unveroeffentlichter Gedanke ueber Kellerabteile',
    ]);

    $treffer = app(SearchService::class)->search('unveroeffentlichter');

    expect($treffer['posts']->pluck('id'))->not->toContain($entwurf->id);
});

it('zeigt zu konten nur das pseudonym und den weg zum profil', function (): void {
    // A3 gilt in der Suche wie ueberall: keine Beitragszahl, kein Rang, kein
    // Bild. Eine Trefferliste mit Kennzahlen waere eine Bestenliste unter
    // anderem Namen.
    $html = $this->get(route('search', ['q' => 'hallenbad']))->assertOk()->getContent();

    expect($html)->toContain(route('profiles.show', $this->autor))
        ->and($html)->toContain('hallenbad')
        ->and($html)->not->toContain('beiträge: ')
        ->and($html)->not->toContain('avatar');
});

it('verweist bei einer antwort auf den thread samt fragment', function (): void {
    // Kommentare bekommen kein eigenes Dokument (F1) - der Treffer zeigt auf
    // die Thread-URL mit Anker.
    $comment = app(CommentService::class)
        ->create($this->post, $this->autor, 'Das Kellerabteil ist ein gutes Bild.');

    $this->get(route('search', ['q' => 'Kellerabteil']))
        ->assertOk()
        ->assertSee($this->post->canonicalUrl().'#k'.$comment->id, false);
});

it('bleibt aus dem index und aus der robots-freigabe heraus', function (): void {
    $this->get(route('search', ['q' => 'Kellerabteil']))
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex, follow">', false);

    expect($this->get('/robots.txt')->getContent())->toContain('Disallow: /suche');
});

it('gibt den suchbegriff escaped aus', function (): void {
    // Der Begriff ist Nutzertext wie jeder andere (A12).
    $html = $this->get(route('search', ['q' => '<script>alert(1)</script>']))
        ->assertOk()
        ->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->and($html)->toContain('&lt;script&gt;');
});

it('laesst eine leere trefferliste nicht ohne ausweg stehen', function (): void {
    // Kein leerer Zustand ohne Handlungsoption (E2).
    $this->get(route('search', ['q' => 'quastenflosser']))
        ->assertOk()
        ->assertSee('nichts gefunden')
        ->assertSee(route('topics.index'), false);
});

it('sagt die trefferzahl an, statt sie nur hinzuschreiben', function (): void {
    $this->get(route('search', ['q' => 'Kellerabteil']))
        ->assertOk()
        ->assertSee('aria-live="polite"', false)
        ->assertSee('1 treffer');
});

it('steht als teilbare adresse im netz', function (): void {
    // GET, nicht POST: eine Suche ist ein Zustand, den man weitergeben
    // koennen muss.
    $this->get('/suche?q=Kellerabteil')->assertOk();

    $html = $this->get('/')->getContent();

    expect($html)->toContain('role="search"')
        ->and($html)->toContain('action="'.route('search').'"');
});

it('begrenzt die anzahl der suchen pro minute', function (): void {
    // Ein Volltextlauf ueber alle Beitraege ist die teuerste Anfrage, die
    // diese Seite auf ein GET hin ausfuehrt.
    for ($i = 0; $i < 30; $i++) {
        $this->get(route('search', ['q' => 'Kellerabteil']))->assertOk();
    }

    $this->get(route('search', ['q' => 'Kellerabteil']))->assertStatus(429);
});
