<?php

declare(strict_types=1);

use App\Actions\FollowUser;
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

    $this->user = User::factory()->create(['pseudonym' => 'hallenbad']);

    $this->post = app(PostService::class)->createPublished(
        $this->user,
        'Anwohnerparken zu subventionieren ist Umverteilung nach oben',
        str_repeat('Wer zwoelf Quadratmeter oeffentliche Flaeche mietet, zahlt weniger als ein Kellerabteil kostet. ', 3),
        Topic::firstWhere('name', 'Politik'),
    );
});

it('zeigt ein fremdes profil mit mengen statt kennzahlen', function (): void {
    $besucher = User::factory()->create();

    $antwort = $this->actingAs($besucher)->get(route('profiles.show', $this->user));

    $antwort->assertOk()
        ->assertSee('hallenbad')
        ->assertSee('beitraege')
        ->assertSee('Politik');

    // Was klatxt bewusst nicht kennt, darf auch nicht durchrutschen.
    //
    // "folgen" stand bis zum 8. August 2026 in dieser Liste. A3 laesst es
    // seitdem zu - aber nur die Handlung, nicht ihre Zahl. Deshalb ruecken
    // an seine Stelle die Woerter, an denen ein Punktestand zu erkennen
    // waere.
    foreach (['karma', 'punkte', 'rangliste', 'follower', 'abonnent'] as $verboten) {
        $antwort->assertDontSee($verboten, false);
    }

    // Der Knopf ist da, eine Zahl daneben nicht.
    $antwort->assertSee(__('klatxt.follow.follow'));

    expect($antwort->getContent())->not->toMatch('/folgen[^<]*\d/iu');
});

it('zeigt keine folgezahl, auch nicht bei vielen folgenden', function (): void {
    /*
     * Der Kern der Grenze aus A3: eine sichtbare Followerzahl ist ein
     * Punktestand, und Punktestaende stellen Reichweite ueber
     * Strittigkeit. Der Test steht hier, weil genau diese Zahl die
     * naheliegendste Ergaenzung ist, die jemand spaeter einbaut.
     */
    $folgende = User::factory()->count(3)->create();

    foreach ($folgende as $person) {
        app(FollowUser::class)->follow($person, $this->user);
    }

    $html = $this->actingAs($folgende->first())
        ->get(route('profiles.show', $this->user))
        ->assertOk()
        ->getContent();

    expect($html)->not->toContain('3 folgen')
        ->not->toContain('follower');

    /*
     * Und die Zahl laesst sich gar nicht erst abfragen: FollowUser kann
     * folgen, entfolgen und die eigene Beziehung nennen - zaehlen kann es
     * nicht. Was es nicht gibt, kann auch niemand versehentlich anzeigen.
     */
    $methoden = get_class_methods(FollowUser::class);
    sort($methoden);

    expect($methoden)->toBe(['follow', 'follows', 'unfollow']);
});

it('fuehrt profile ueber das pseudonym, nicht ueber die id', function (): void {
    expect(route('profiles.show', $this->user))->toContain('/profil/hallenbad')
        ->and(route('profiles.show', $this->user))->not->toContain('/profil/'.$this->user->id);
});

it('zeigt auf einem fremden profil keine entwuerfe', function (): void {
    Post::factory()->draft()->create([
        'user_id' => $this->user->id,
        'title' => 'Ein unfertiger Gedanke ueber Bauleitplanung',
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('profiles.show', $this->user))
        ->assertOk()
        ->assertDontSee('unfertiger Gedanke')
        ->assertDontSee('entwuerfe');
});

it('schickt vom eigenen profil auf die kontoansicht', function (): void {
    $this->actingAs($this->user)
        ->get(route('profiles.show', $this->user))
        ->assertRedirect(route('account.show'));
});

it('zeigt die kommentare eines kontos mit ihrer position', function (): void {
    app(CommentService::class)->create($this->post, $this->user, 'Sehe ich anders.');

    $this->get(route('profiles.show', ['user' => $this->user, 'reiter' => 'kommentare']))
        ->assertOk()
        ->assertSee('Sehe ich anders.')
        ->assertSee('1');
});

it('gibt jeder zahl im kopf einen reiter mit ihrer liste', function (): void {
    // Eine Kennzahl ohne die Liste dahinter ist eine Behauptung. Die Zahl
    // selbst ist der Weg dorthin - und "antwort" statt "antworten
    // erhalten", weil die Zeile auf einem schmalen Geraet sonst umbricht.
    $html = $this->get(route('profiles.show', $this->user))->getContent();

    expect($html)->toContain('bewertungen')
        ->and($html)->toContain('antworten')
        ->and($html)->not->toContain('antworten erhalten');

    foreach (['beitraege', 'kommentare', 'antworten', 'bewertungen'] as $reiter) {
        expect($html)->toContain('reiter='.$reiter);
    }

    // Und zwar genau einmal. Bis zum 5. August 2026 stand unter den Zahlen
    // eine zweite Zeile mit denselben Woertern - zwei Navigationen, die
    // dasselbe tun, und nur eine davon sah man an, dass sie anfassbar ist.
    expect(substr_count($html, 'aria-label="Ansicht"'))->toBe(1);
});

it('zeigt unter antworten, was auf den eigenen thesen gelandet ist', function (): void {
    $fremd = User::factory()->create(['pseudonym' => 'gegenrede']);
    app(CommentService::class)->create($this->post, $fremd, 'Das halte ich fuer falsch.');

    $this->get(route('profiles.show', ['user' => $this->user, 'reiter' => 'antworten']))
        ->assertOk()
        ->assertSee('Das halte ich fuer falsch.')
        // Die Antwort gehoert der Person, die sie geschrieben hat.
        ->assertSee('gegenrede')
        ->assertSee('Anwohnerparken', false);
});

it('zeigt unter bewertungen beitraege und kommentare, das strittigste zuerst', function (): void {
    $a = User::factory()->create();
    $b = User::factory()->create();

    $kommentar = app(CommentService::class)->create($this->post, $this->user, 'Meine eigene Ergaenzung.');

    app(VoteService::class)->cast($a, $this->post, Vote::LIKE);
    app(VoteService::class)->cast($b, $this->post, Vote::DISLIKE);
    app(VoteService::class)->cast($a, $kommentar, Vote::LIKE);

    $html = $this->get(route('profiles.show', ['user' => $this->user, 'reiter' => 'bewertungen']))
        ->assertOk()
        ->getContent();

    // Beides steht in einer Liste, weil die Zahl darueber auch beides zaehlt.
    expect($html)->toContain('Anwohnerparken')
        ->and($html)->toContain('Meine eigene Ergaenzung.')

        // Sortiert nach Umstrittenheit, nicht nach der Menge der Stimmen:
        // eine Liste nach Stimmenzahl waere eine persoenliche Bestenliste.
        ->and(strpos($html, 'Anwohnerparken'))->toBeLessThan(strpos($html, 'Meine eigene Ergaenzung.'));
});

it('laesst unbewertetes aus dem bewertungsreiter heraus', function (): void {
    // Ein Beitrag ohne eine einzige Stimme gehoert nicht in eine Liste, die
    // "bewertungen" heisst - eine gezaehlte Null ist keine Bewertung.
    $html = $this->get(route('profiles.show', ['user' => $this->user, 'reiter' => 'bewertungen']))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('noch nichts bewertet.')
        ->and($html)->not->toContain('Anwohnerparken zu subventionieren');
});

it('haelt den widerspruchsschnitt hinter seinem schalter', function (): void {
    $andere = User::factory()->create();
    app(VoteService::class)->cast($andere, $this->post, Vote::LIKE);

    $this->get(route('profiles.show', $this->user))
        ->assertOk()
        ->assertDontSee('widerspruchsschnitt');

    // Eingeschaltet ist es eine Kennzahl an einer Person - deshalb steht
    // die Entscheidung darueber aus und der Schalter auf aus.
    config()->set('klatxt.features.profile_dissent_average', true);

    $this->get(route('profiles.show', $this->user))
        ->assertOk()
        ->assertSee('widerspruchsschnitt');
});

/*
 * Eigenes Konto
 */

it('zeigt im eigenen konto beitraege, entwuerfe und einstellungen', function (): void {
    Post::factory()->draft()->create([
        'user_id' => $this->user->id,
        'title' => 'Ein unfertiger Gedanke ueber Bauleitplanung',
        'body' => str_repeat('a', 88),
    ]);

    $this->actingAs($this->user)->get(route('account.show'))
        ->assertOk()
        ->assertSee('Anwohnerparken');

    $entwuerfe = $this->actingAs($this->user)
        ->get(route('account.show', ['reiter' => 'entwuerfe']));

    $entwuerfe->assertOk()
        ->assertSee('unfertiger Gedanke')
        // Ein Entwurf sagt, was ihm noch fehlt.
        ->assertSee('88 von mindestens 200 zeichen');

    $this->actingAs($this->user)->get(route('account.show', ['reiter' => 'konto']))
        ->assertOk()
        ->assertSee('alle daten exportieren')
        ->assertSee('konto löschen');
});

it('zeigt im eigenen konto dieselben reiter wie auf einem fremden profil', function (): void {
    // Weniger zu sehen als jeder Fremde waere die falsche Sparsamkeit.
    $fremd = User::factory()->create(['pseudonym' => 'gegenrede']);
    $eigener = app(CommentService::class)->create($this->post, $this->user, 'Meine eigene Ergaenzung.');
    app(CommentService::class)->create($this->post, $fremd, 'Das halte ich fuer falsch.');
    app(VoteService::class)->cast($fremd, $eigener, Vote::LIKE);

    $kopf = $this->actingAs($this->user)->get(route('account.show'))->getContent();

    foreach (['beitraege', 'kommentare', 'antworten', 'bewertungen', 'entwuerfe'] as $reiter) {
        expect($kopf)->toContain('reiter='.$reiter);
    }

    // "konto" ist keiner davon mehr: es zeigt keine Liste, sondern
    // Einstellungen. Erreichbar bleibt es trotzdem - im Menue, neben
    // "profil" und unter denselben Bedingungen.
    expect($kopf)->toContain('reiter=konto');

    $this->actingAs($this->user)->get(route('account.show', ['reiter' => 'kommentare']))
        ->assertOk()
        ->assertSee('Meine eigene Ergaenzung.');

    $this->actingAs($this->user)->get(route('account.show', ['reiter' => 'antworten']))
        ->assertOk()
        ->assertSee('Das halte ich fuer falsch.')
        ->assertSee('gegenrede');

    $this->actingAs($this->user)->get(route('account.show', ['reiter' => 'bewertungen']))
        ->assertOk()
        ->assertSee('Meine eigene Ergaenzung.');
});

it('hebt den weg zum thread unter einer antwort hervor', function (): void {
    // In einer Zeile aus lauter Metadaten ist er das einzige, was man
    // anfassen kann.
    app(CommentService::class)->create($this->post, $this->user, 'Sehe ich anders.');

    $html = $this->get(route('profiles.show', ['user' => $this->user, 'reiter' => 'kommentare']))
        ->getContent();

    expect($html)->toContain('class="plain item__ref"')
        ->and(file_get_contents(resource_path('css/app.css')))
        ->toContain(".item__ref {\n    font-weight: var(--weight-strong);\n}");
});

it('nennt bei einem entwurf, ob nur noch das thema fehlt', function (): void {
    Post::factory()->draft()->create([
        'user_id' => $this->user->id,
        'title' => 'Lang genug fuer die Veroeffentlichung',
        'body' => str_repeat('a', 250),
    ]);

    $this->actingAs($this->user)
        ->get(route('account.show', ['reiter' => 'entwuerfe']))
        ->assertOk()
        ->assertSee('es fehlt noch das thema.');
});

it('laesst gaeste nicht in fremde konten', function (): void {
    $this->get(route('account.show'))->assertRedirect(route('login'));
});
