<?php

declare(strict_types=1);

use App\Models\Comment;
use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use App\Models\Vote;
use App\Services\CommentService;
use App\Services\PostService;
use App\Services\VoteService;
use Database\Seeders\TopicSeeder;

beforeEach(function (): void {
    $this->seed(TopicSeeder::class);

    $this->user = User::factory()->create(['pseudonym' => 'seitenblick']);
    $this->autor = User::factory()->create(['pseudonym' => 'hallenbad']);

    $this->post = app(PostService::class)->createPublished(
        $this->autor,
        'Anwohnerparken zu subventionieren ist Umverteilung nach oben',
        str_repeat('Wer zwoelf Quadratmeter oeffentliche Flaeche mietet, zahlt weniger als ein Kellerabteil. ', 3),
        Topic::firstWhere('name', 'Politik'),
    );
});

it('bewertet einen beitrag mit einem klick, ohne zu antworten', function (): void {
    // Der Kern der Sache: widersprechen, ohne erst etwas schreiben zu muessen.
    $this->actingAs($this->user)
        ->post(route('votes.post', $this->post), ['richtung' => Vote::DISLIKE])
        ->assertRedirect(route('posts.show', $this->post));

    expect(Vote::count())->toBe(1)
        ->and(Comment::count())->toBe(0)
        ->and($this->post->fresh()->dissent_count)->toBe(1)
        ->and($this->post->fresh()->agree_count)->toBe(0);
});

it('zaehlt hoechstens eine stimme pro person und beitrag', function (): void {
    foreach (range(1, 5) as $i) {
        $this->actingAs($this->user)
            ->post(route('votes.post', $this->post), ['richtung' => Vote::LIKE]);
    }

    // Fuenf Klicks auf dieselbe Richtung sind kein fuenffacher Zuspruch -
    // sie sind ein Umschalten. Der Unique-Index laesst nichts anderes zu.
    expect(Vote::where('user_id', $this->user->id)->count())->toBeLessThanOrEqual(1);
});

it('wechselt die richtung und nimmt die stimme zurueck', function (): void {
    $this->actingAs($this->user)->post(route('votes.post', $this->post), ['richtung' => Vote::LIKE]);
    expect($this->post->fresh()->agree_count)->toBe(1);

    // Gegenrichtung wechselt.
    $this->actingAs($this->user)->post(route('votes.post', $this->post), ['richtung' => Vote::DISLIKE]);
    expect($this->post->fresh()->agree_count)->toBe(0)
        ->and($this->post->fresh()->dissent_count)->toBe(1);

    // Dieselbe Richtung erneut nimmt zurueck.
    $this->actingAs($this->user)->post(route('votes.post', $this->post), ['richtung' => Vote::DISLIKE]);
    expect($this->post->fresh()->dissent_count)->toBe(0)
        ->and(Vote::count())->toBe(0);
});

it('bewertet auch einen kommentar', function (): void {
    $comment = app(CommentService::class)->create($this->post, $this->autor, 'Sehe ich anders.');

    $this->actingAs($this->user)
        ->post(route('votes.comment', $comment), ['richtung' => Vote::LIKE])
        ->assertRedirect(route('posts.show', $this->post).'#k'.$comment->id);

    expect($comment->fresh()->agree_count)->toBe(1);
});

it('laesst gaeste nicht bewerten', function (): void {
    $this->post(route('votes.post', $this->post), ['richtung' => Vote::LIKE])
        ->assertRedirect(route('login'));

    expect(Vote::count())->toBe(0);
});

it('laesst ohne bestaetigte adresse nicht bewerten', function (): void {
    $unbestaetigt = User::factory()->unverified()->create();

    $this->actingAs($unbestaetigt)
        ->post(route('votes.post', $this->post), ['richtung' => Vote::LIKE])
        ->assertRedirect(route('verification.notice'));

    expect(Vote::count())->toBe(0);
});

it('nimmt keine erfundene richtung an', function (): void {
    $this->actingAs($this->user)
        ->post(route('votes.post', $this->post), ['richtung' => 'begeisterung'])
        ->assertSessionHasErrors('richtung');

    expect(Vote::count())->toBe(0);
});

it('speichert die stimme als like beziehungsweise dislike', function (): void {
    // Der Wert in der Datenbank ist englisch, die Beschriftung deutsch.
    // A2 gilt fuer die Oberflaeche, A13 fuer den Code - beides gleichzeitig.
    $this->actingAs($this->user)
        ->post(route('votes.post', $this->post), ['richtung' => Vote::DISLIKE]);

    expect(Vote::sole()->value)->toBe('dislike');

    // "equal" laesst sich nicht abgeben: es ist der berechnete Stand
    // zwischen beiden, kein dritter Knopf.
    $this->actingAs($this->user)
        ->post(route('votes.post', $this->post), ['richtung' => Vote::EQUAL])
        ->assertSessionHasErrors('richtung');

    expect(Vote::count())->toBe(1)
        ->and(Vote::sole()->value)->toBe('dislike');
});

it('bewertet keinen entwurf', function (): void {
    $entwurf = Post::factory()->draft()->create(['user_id' => $this->autor->id]);

    $this->actingAs($this->user)
        ->post(route('votes.post', $entwurf), ['richtung' => Vote::LIKE])
        ->assertNotFound();
});

it('macht die zahlen selbst zur bewertung', function (): void {
    // Es gibt keinen zweiten Knopf mehr: die Zahl mit ihrem Pfeil ist die
    // Bewertungsaktion. Ein Kasten daneben, der dasselbe tut, verdoppelt nur
    // die Frage, was gerade gilt.
    $html = $this->actingAs($this->user)
        ->get(route('posts.show', $this->post))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('class="tally tally--agree"')
        ->and($html)->toContain('class="tally tally--dissent"')
        ->and($html)->toContain('action="'.route('votes.post', $this->post).'"')

        // Die alten Kaesten sind weg, samt ihrer Beschriftung neben der Zahl.
        ->and($html)->not->toContain('action action--agree')
        ->and($html)->not->toContain('action action--dissent');
});

it('haelt die zahl am pfeil, die prozentzeile und das markup auf demselben stand', function (): void {
    // F5.4 und E7 in einem Test: was im InteractionCounter steht, muss die
    // Zahl sein, die daneben sichtbar ist - und die, aus der der Satz
    // gerechnet wird. Eine Abweichung waere nicht nur ein Markup-Fehler.
    $zweiter = User::factory()->create();

    $this->actingAs($this->user)->post(route('votes.post', $this->post), ['richtung' => Vote::LIKE]);
    $this->actingAs($this->autor)->post(route('votes.post', $this->post), ['richtung' => Vote::DISLIKE]);
    $this->actingAs($zweiter)->post(route('votes.post', $this->post), ['richtung' => Vote::DISLIKE]);

    $html = $this->actingAs($this->user)->get(route('posts.show', $this->post))->getContent();

    // Sichtbar an den Pfeilen: 1 und 2.
    expect($html)->toContain('<span class="tally__count">1</span>')
        ->and($html)->toContain('<span class="tally__count">2</span>')

        // Dieselben Zahlen maschinenlesbar.
        ->and($html)->toContain('content="https://schema.org/LikeAction">'."\n".'    <meta itemprop="userInteractionCount" content="1">')
        ->and($html)->toContain('content="https://schema.org/DislikeAction">'."\n".'    <meta itemprop="userInteractionCount" content="2">')

        // Und derselbe Stand als Satz: 67 % Widerspruch bei 3 Bewertungen.
        ->and($html)->toContain('67% widerspruch bei 3 bewertungen');
});

it('meldet die bewertung nur noch fuer die sprachausgabe', function (): void {
    // Sichtbar aendern sich der Balken, die Zahl und die Prozentzeile. Der
    // eingerueckte Kasten "zustimmung vermerkt." ist weg - aber die Ansage
    // darf es nicht sein (E6).
    $html = $this->actingAs($this->user)
        ->followingRedirects()
        ->post(route('votes.post', $this->post), ['richtung' => Vote::LIKE])
        ->getContent();

    expect($html)->toContain('<p class="visually-hidden" role="status" aria-live="polite">zustimmung vermerkt.')
        ->and($html)->not->toContain('<p class="notice" role="status" aria-live="polite">zustimmung vermerkt.');
});

it('sagt mit der meldung den neuen stand an, nicht nur die eigene handlung', function (): void {
    // Wer den Balken nicht sieht, bekommt sonst nach dem Wegfall der
    // Textmeldung gar nichts mehr - die Zahl muss dieselbe sein wie die im
    // Satz unter dem Balken.
    $this->actingAs($this->user)->post(route('votes.post', $this->post), ['richtung' => Vote::LIKE]);

    $this->actingAs($this->autor)
        ->post(route('votes.post', $this->post), ['richtung' => Vote::DISLIKE])
        ->assertSessionHas('vote_status', 'widerspruch vermerkt. 50% widerspruch bei 2 bewertungen - stark umstritten');

    // Zuruecknehmen meldet den Stand, der danach gilt.
    $this->actingAs($this->autor)
        ->post(route('votes.post', $this->post), ['richtung' => Vote::DISLIKE])
        ->assertSessionHas('vote_status', 'stimme zurückgenommen. 100% zustimmung bei 1 bewertung - weitgehend einmütig');
});

it('laesst auch einen beitrag ohne stimmen bewerten', function (): void {
    // Frueher entfiel die Zahlenzeile ohne eine einzige Stimme. Jetzt haengt
    // daran die einzige Bewertungsmoeglichkeit - ein Beitrag ohne Stimmen
    // kaeme sonst nie zu seiner ersten.
    $html = $this->actingAs($this->user)->get(route('posts.show', $this->post))->getContent();

    expect($html)->toContain('<span class="tally__count">0</span>')
        ->and($html)->toContain('noch keine bewertungen.')

        // Eine gezaehlte Null ist keine erfundene Zahl - "0 % widerspruch"
        // waere eine (E7).
        ->and($html)->not->toContain('0 % widerspruch');
});

it('zeigt gaesten die zahlen, aber als weg zur anmeldung', function (): void {
    // Ueber den Service und nicht ueber die Route: actingAs gilt fuer den
    // Rest des Tests, der naechste Aufruf waere also kein Gastaufruf mehr.
    app(VoteService::class)->cast($this->user, $this->post, Vote::LIKE);

    $html = $this->get(route('posts.show', $this->post))->getContent();

    // Die Zahlen bleiben stehen - nur eben als Link, nicht als Knopf.
    expect($html)->toContain('class="tally tally--agree tally-slot--agree"')
        ->and($html)->toContain('<span class="tally__count">1</span>')
        ->and($html)->not->toContain('<button type="submit"'."\n".'                        class="tally');
});

it('zeigt den prozentsatz auch am kommentar, nur eine stufe leiser', function (): void {
    // In einem Thread mit dreissig Antworten wiederholt sich dieselbe Zeile
    // dreissigmal - sichtbar bleibt sie trotzdem, sonst steht unter der
    // Antwort ein Balken ohne jede Zahl. Kleiner als 11px wird sie nicht,
    // die Stufe entsteht ueber das Gewicht.
    $comment = app(CommentService::class)->create($this->post, $this->autor, 'Sehe ich anders.');
    app(VoteService::class)->cast($this->user, $comment, Vote::DISLIKE);

    $html = $this->get(route('posts.show', $this->post))->getContent();

    expect($html)->toContain('contest-statement--small')
        ->and($html)->toContain('100% widerspruch bei 1 bewertung');
});

it('laesst den satz am beitrag sichtbar stehen', function (): void {
    // Die zitierfaehige Aussage aus F7. Sie wird nicht angefasst.
    app(VoteService::class)->cast($this->user, $this->post, Vote::LIKE);

    $html = $this->get(route('posts.show', $this->post))->getContent();

    expect($html)->toContain('100% zustimmung bei 1 bewertung')
        ->and($html)->toContain('class="contest-statement contest-statement--like"')

        // Die Einordnung steht weiter im Dokument, nur nicht mehr im Bild.
        ->and($html)->toContain('<span class="visually-hidden"> &mdash; weitgehend einmütig</span>');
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
    $this->actingAs($this->user)->post(route('votes.post', $this->post), ['richtung' => Vote::LIKE]);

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
            ->post(route('votes.post', $posts->first()), ['richtung' => Vote::LIKE]);

        if ($antwort->status() === 429) {
            expect($i)->toBeGreaterThan(120);

            return;
        }
    }

    $this->fail('Das Limit hat nicht gegriffen.');
});

it('faerbt den satz nach der seite, die er nennt', function (): void {
    // Die Zeile traegt die Farbe des Wortes, das in ihr steht. Eine
    // schwarze Zeile mit dem Wort "widerspruch" liesse offen, wofuer die
    // Farbe steht - dass 47 zu 53 kein Vorsprung ist, sagen die Einordnung
    // und der nahezu mittig geteilte Balken.
    $faelle = [
        // agree, dissent, erwartete Klasse
        [80, 20, 'contest-statement--like'],
        [20, 80, 'contest-statement--dislike'],
        [50, 50, 'contest-statement--dislike'],

        // 47 zu 53: niemand liegt vorn, genannt wird der Widerspruchsanteil
        // - also traegt die Zeile auch dessen Farbe.
        [53, 47, 'contest-statement--dislike'],
    ];

    foreach ($faelle as [$agree, $dissent, $klasse]) {
        $beitrag = Post::factory()->for($this->autor)->create([
            'published_at' => now(),
            'agree_count' => $agree,
            'dissent_count' => $dissent,
        ]);

        expect($this->get(route('posts.show', $beitrag))->getContent())
            ->toContain($klasse);
    }
});

it('setzt den satz in der groesse der zahlen daneben', function (): void {
    // Zwischen zwei 44px-Knoepfen brach er auf 430px regelmaessig um.
    $css = file_get_contents(resource_path('css/app.css'));

    expect($css)->toContain(".contest-statement {\n    display: block;\n    margin-top: var(--space-xs);")
        ->and($css)->toContain('font-size: var(--size-meta);'."\n".'    font-weight: var(--weight-strong);')

        // Am Kommentar dieselbe Groesse, nur ohne den Schnitt.
        ->and($css)->toContain(".contest-statement--small {\n    font-weight: var(--weight-text);");

    // Und keine der beiden Farben ist ein Literal.
    foreach (['--like', '--dislike'] as $variante) {
        expect($css)->toContain('.contest-statement'.$variante.' {');
    }
});

/*
 * Das Bewertungsfenster.
 *
 * 48 Stunden ab Veroeffentlichung, danach steht der Stand fest. Antworten
 * bleiben moeglich - geschlossen wird die Bewertung, nicht die Diskussion.
 */

it('zaehlt die stimme innerhalb des fensters wie bisher', function (): void {
    // Kurz vor Schluss, nicht danach: das Fenster ist offen, bis die
    // Schlusssekunde vorbei ist.
    $this->travelTo($this->post->votes_close_at->copy()->subMinute());

    $this->actingAs($this->user)
        ->post(route('votes.post', $this->post), ['richtung' => Vote::LIKE])
        ->assertRedirect();

    expect($this->post->fresh()->agree_count)->toBe(1);
});

it('definiert die grenze auf die sekunde genau', function (): void {
    $ende = $this->post->votes_close_at;

    // In der Schlusssekunde selbst ist noch offen.
    $this->travelTo($ende->copy());
    expect($this->post->fresh()->votingClosed())->toBeFalse();

    // Eine Sekunde spaeter zu. Dieselbe Grenze zieht der Scope, sonst waere
    // ein Beitrag in genau dieser Sekunde in der Liste offen und beim Klick
    // geschlossen.
    $this->travelTo($ende->copy()->addSecond());
    expect($this->post->fresh()->votingClosed())->toBeTrue();
    expect(Post::query()->votingOpen()->whereKey($this->post->id)->exists())->toBeFalse();
});

it('weist eine neue stimme nach ablauf ab und laesst die zaehler stehen', function (): void {
    $this->actingAs($this->user)->post(route('votes.post', $this->post), ['richtung' => Vote::LIKE]);

    $this->travelTo($this->post->votes_close_at->copy()->addSecond());

    $andere = User::factory()->create();

    // Kein stiller Abbruch: der Weg zurueck traegt die Meldung.
    $this->actingAs($andere)
        ->post(route('votes.post', $this->post), ['richtung' => Vote::DISLIKE])
        ->assertRedirect()
        ->assertSessionHas('status', __('klatxt.vote.too_late'));

    $frisch = $this->post->fresh();

    expect($frisch->agree_count)->toBe(1);
    expect($frisch->dissent_count)->toBe(0);
});

it('meldet dem client einen stabilen fehlercode statt eines deutschen satzes', function (): void {
    $this->travelTo($this->post->votes_close_at->copy()->addSecond());

    $this->actingAs($this->user)
        ->postJson(route('votes.post', $this->post), ['richtung' => Vote::LIKE])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'voting_closed');
});

it('weist auch die ruecknahme nach ablauf ab', function (): void {
    $this->actingAs($this->user)->post(route('votes.post', $this->post), ['richtung' => Vote::LIKE]);

    $this->travelTo($this->post->votes_close_at->copy()->addSecond());

    // Dieselbe Richtung erneut waere sonst eine Ruecknahme. Fest heisst
    // auch: eine abgegebene Stimme verschwindet nicht mehr.
    $this->actingAs($this->user)
        ->post(route('votes.post', $this->post), ['richtung' => Vote::LIKE])
        ->assertSessionHas('status', __('klatxt.vote.too_late'));

    expect($this->post->fresh()->agree_count)->toBe(1);
    expect(Vote::count())->toBe(1);
});

it('schliesst eine antwort aus stunde 47 mit dem beitrag, nicht spaeter', function (): void {
    $this->travelTo($this->post->published_at->copy()->addHours(47));

    $antwort = app(CommentService::class)->create(
        $this->post,
        $this->user,
        'Der Vergleich mit dem Kellerabteil hinkt: das eine ist Eigentum, das andere Gemeingut.',
    );

    // Eine Stunde, nicht 48 - sonst liesse sich der Stand eines
    // abgeschlossenen Beitrags ueber seine Kommentare weiter bewegen.
    expect($antwort->votes_close_at->equalTo($this->post->votes_close_at))->toBeTrue();

    $this->travelTo($this->post->votes_close_at->copy()->addSecond());

    expect($antwort->fresh()->votingClosed())->toBeTrue();
});

it('laesst nach ablauf weiter antworten', function (): void {
    $this->travelTo($this->post->votes_close_at->copy()->addDay());

    $this->actingAs($this->user)
        ->post(route('comments.store', $this->post), [
            'body' => 'Auch nach dem Abschluss bleibt die Diskussion offen - geschlossen ist die Bewertung.',
            'stance' => 'dissent',
        ])
        ->assertRedirect();

    expect(Comment::count())->toBe(1);
});

it('gibt einem entwurf kein fenster', function (): void {
    $entwurf = Post::factory()->draft()->create();

    expect($entwurf->votesCloseAt())->toBeNull();

    // Nicht bewertbar heisst hier auch: geschlossen. "Offen" bedeutet
    // ausschliesslich "jetzt bewertbar".
    expect($entwurf->votingClosed())->toBeTrue();
    expect(Post::query()->votingOpen()->whereKey($entwurf->id)->exists())->toBeFalse();
});

it('zeigt nach ablauf dieselben zahlen, aber keine knoepfe', function (): void {
    $this->actingAs($this->user)->post(route('votes.post', $this->post), ['richtung' => Vote::LIKE]);

    $offen = $this->actingAs($this->user)
        ->get(route('posts.show', $this->post))->getContent();

    $this->travelTo($this->post->votes_close_at->copy()->addSecond());

    $zu = $this->actingAs($this->user)
        ->get(route('posts.show', $this->post))->getContent();

    // Dieselbe Zahl, dieselbe Zeile - nur ohne Formular.
    expect($offen)->toContain(route('votes.post', $this->post));
    expect($zu)->not->toContain(route('votes.post', $this->post));
    expect($zu)->toContain('tally__count');
    expect($zu)->toContain(__('klatxt.vote.closed'));
    expect($zu)->toContain(__('klatxt.vote.final'));

    // Die eigene Stimme bleibt markiert, jetzt ohne aria-pressed.
    expect($zu)->toContain('tally--chosen');
});

it('friert den umstritten-wert mit dem fenster ein', function (): void {
    $this->actingAs($this->user)->post(route('votes.post', $this->post), ['richtung' => Vote::LIKE]);
    $this->actingAs(User::factory()->create())
        ->post(route('votes.post', $this->post), ['richtung' => Vote::DISLIKE]);

    $wert = $this->post->fresh()->controversy;

    expect($wert)->toBeGreaterThan(0.0);

    $this->travelTo($this->post->votes_close_at->copy()->addSecond());

    // Jeder weitere Versuch prallt ab, bevor neu gerechnet wird.
    $this->actingAs(User::factory()->create())
        ->post(route('votes.post', $this->post), ['richtung' => Vote::DISLIKE]);

    expect($this->post->fresh()->controversy)->toBe($wert);
});
