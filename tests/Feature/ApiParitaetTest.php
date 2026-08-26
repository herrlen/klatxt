<?php

declare(strict_types=1);

use App\Actions\BlockUser;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Report;
use App\Models\Topic;
use App\Models\User;
use App\Models\Vote;
use App\Services\CommentService;
use App\Services\PostService;
use App\Services\VoteService;
use Database\Seeders\TopicSeeder;

/**
 * Web und App koennen dasselbe.
 *
 * Der Grundsatz aus A9: eine Funktion, die es nur auf einer Seite gibt,
 * ist eine zweite Wahrheit. Wer im Browser mehr darf als in der App - oder
 * umgekehrt -, hat keine API, sondern einen Auszug.
 *
 * Diese Datei prueft die Endpunkte, die dafuer dazugekommen sind. Der
 * Waechter, der das Auseinanderlaufen kuenftig bemerkt, steht unten.
 */
beforeEach(function (): void {
    $this->seed(TopicSeeder::class);

    $this->autor = User::factory()->create(['pseudonym' => 'hallenbad']);
    $this->leser = User::factory()->create(['pseudonym' => 'seitenblick']);

    $this->post = app(PostService::class)->createPublished(
        $this->autor,
        'Anwohnerparken zu subventionieren ist Umverteilung nach oben',
        str_repeat('Wer zwoelf Quadratmeter oeffentliche Flaeche mietet, zahlt weniger als ein Kellerabteil. ', 3),
        Topic::firstWhere('name', 'Politik'),
    );
});

function apiToken(User $user, string $geraet = 'app'): string
{
    return test()->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => $geraet,
    ])->json('data.token');
}

it('loescht einen beitrag ohne antworten ganz', function (): void {
    $id = $this->post->id;

    $this->withToken(apiToken($this->autor))
        ->deleteJson('/api/v1/posts/'.$this->post->slug)
        ->assertOk()
        ->assertJsonPath('data.deleted', true)
        ->assertJsonPath('data.withdrawn', false);

    expect(Post::find($id))->toBeNull();
});

it('zieht einen beitrag mit antworten zurueck, statt den strang zu zerlegen', function (): void {
    app(CommentService::class)->create(
        $this->post,
        $this->leser,
        'Die Flaeche ist knapp, der Preis dafuer ist es nicht.',
        null,
        Comment::STANCE_DISSENT,
    );

    $this->withToken(apiToken($this->autor))
        ->deleteJson('/api/v1/posts/'.$this->post->slug)
        ->assertOk()
        ->assertJsonPath('data.deleted', false)
        ->assertJsonPath('data.withdrawn', true);

    // Der Beitrag bleibt stehen, damit die Antworten anderer Leute nicht
    // sinnlos werden - nur der eigene Text ist weg.
    expect(Post::find($this->post->id))->not->toBeNull()
        ->and(Post::find($this->post->id)->isWithdrawn())->toBeTrue();
});

it('laesst keinen fremden beitrag loeschen', function (): void {
    $this->withToken(apiToken($this->leser))
        ->deleteJson('/api/v1/posts/'.$this->post->slug)
        ->assertStatus(403);

    expect(Post::find($this->post->id))->not->toBeNull();
});

it('bearbeitet einen entwurf ueber seine id und veroeffentlicht ihn', function (): void {
    $entwurf = app(PostService::class)->saveDraft(
        $this->autor,
        'Noch unfertig',
        'Kurz.',
    );

    $token = apiToken($this->autor);

    // Ein Entwurf darf unvollstaendig bleiben.
    $this->withToken($token)
        ->patchJson('/api/v1/drafts/'.$entwurf->id, [
            'status' => 'draft',
            'title' => 'Immer noch unfertig',
            'body' => 'Auch kurz.',
        ])
        ->assertOk();

    expect($entwurf->refresh()->title)->toBe('Immer noch unfertig')
        ->and($entwurf->slug)->toBeNull();

    // Beim Veroeffentlichen greifen die vollen Grenzen.
    $this->withToken($token)
        ->patchJson('/api/v1/drafts/'.$entwurf->id, [
            'status' => 'published',
            'title' => 'Ein Titel, der lang genug ist',
            'body' => str_repeat('Ein Text mit genuegend Zeichen fuer die Untergrenze. ', 6),
            'topic' => 'politik',
        ])
        ->assertOk();

    expect($entwurf->refresh()->slug)->not->toBeNull()
        ->and($entwurf->isDraft())->toBeFalse();
});

it('zeigt die eigenen entwuerfe, die sonst nirgends stehen', function (): void {
    app(PostService::class)->saveDraft($this->autor, 'Ein Entwurf', 'Text.');

    $daten = $this->withToken(apiToken($this->autor))
        ->getJson('/api/v1/account?list=drafts')
        ->assertOk()
        ->json();

    expect($daten['data'])->toHaveCount(1)
        ->and($daten['data'][0]['title'])->toBe('Ein Entwurf')
        ->and($daten['meta']['list'])->toBe('drafts');
});

it('haelt fremde entwuerfe aus den eigenen listen heraus', function (): void {
    app(PostService::class)->saveDraft($this->autor, 'Fremder Entwurf', 'Text.');

    $daten = $this->withToken(apiToken($this->leser))
        ->getJson('/api/v1/account?list=drafts')
        ->assertOk()
        ->json('data');

    expect($daten)->toBe([]);
});

it('sucht ueber beitraege, antworten, themen und konten', function (): void {
    $daten = $this->getJson('/api/v1/search?q=anwohnerparken')
        ->assertOk()
        ->json();

    expect(array_column($daten['data']['posts'], 'slug'))->toContain($this->post->slug)
        ->and($daten['meta']['query'])->toBe('anwohnerparken');
});

it('weist eine zu kurze suche ab, statt fast alles zu treffen', function (): void {
    $this->getJson('/api/v1/search?q=ab')
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'query_too_short');
});

it('nennt zu konten in der suche nur das pseudonym', function (): void {
    $treffer = $this->getJson('/api/v1/search?q=hallenbad')
        ->assertOk()
        ->json('data.people');

    expect($treffer)->not->toBeEmpty()
        ->and(array_keys($treffer[0]))->toBe(['pseudonym']);
});

it('zeigt im archiv die beitraege mit feststehendem stand', function (): void {
    $this->post->forceFill(['votes_close_at' => now()->subMinute()])->save();

    $slugs = array_column(
        $this->getJson('/api/v1/archive')->assertOk()->json('data'),
        'slug',
    );

    expect($slugs)->toContain($this->post->slug);
});

it('folgt und entfolgt, ohne eine zahl auszugeben', function (): void {
    $token = apiToken($this->leser);

    $this->withToken($token)
        ->postJson('/api/v1/profiles/hallenbad/follow')
        ->assertOk()
        ->assertJsonPath('data.following', true);

    // A3: keine Followerzahl, nirgends - auch nicht im Profil.
    $profil = $this->getJson('/api/v1/profiles/hallenbad')->assertOk()->json('data');

    expect($profil)->not->toHaveKeys(['followers', 'following', 'follower_count'])
        ->and($profil['stats'])->not->toHaveKeys(['followers', 'following']);

    $this->withToken($token)
        ->deleteJson('/api/v1/profiles/hallenbad/follow')
        ->assertOk()
        ->assertJsonPath('data.following', false);
});

it('laesst niemanden sich selbst folgen', function (): void {
    $this->withToken(apiToken($this->leser))
        ->postJson('/api/v1/profiles/seitenblick/follow')
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'cannot_follow_self');
});

it('setzt die themen-abos ueber slugs und beendet sie mit einer leeren liste', function (): void {
    $token = apiToken($this->leser);

    $this->withToken($token)
        ->putJson('/api/v1/account/topics', ['topics' => ['politik', 'klima']])
        ->assertOk();

    expect($this->withToken($token)->getJson('/api/v1/account/topics')->json('data.topics'))
        ->toEqualCanonicalizing(['politik', 'klima']);

    // Eine leere Liste beendet alle Abos - der Aufruf beschreibt den
    // Zustand vollstaendig, nicht eine Ergaenzung.
    $this->withToken($token)
        ->putJson('/api/v1/account/topics', ['topics' => []])
        ->assertOk();

    expect($this->withToken($token)->getJson('/api/v1/account/topics')->json('data.topics'))
        ->toBe([]);
});

it('nennt die pflichtangaben nach paragraf 5 ddg und die adressen der rechtstexte', function (): void {
    $daten = $this->getJson('/api/v1/legal')->assertOk()->json('data');

    expect($daten['operator'])->toHaveKeys(['name', 'address', 'email', 'register', 'vat_id'])
        ->and($daten['versions'])->toHaveKeys(['terms', 'privacy'])
        ->and($daten['documents'])->toHaveKeys(['imprint', 'privacy', 'terms', 'guidelines', 'contact']);

    // Ohne Token erreichbar: die Bedingungen muss lesen koennen, wer noch
    // kein Konto hat - er soll ihnen ja zustimmen.
    expect($daten['documents']['terms'])->toContain('/nutzungsbedingungen');
});

it('meldet einen beitrag ueber die api und ueber das web in dasselbe verfahren', function (): void {
    $meldung = [
        'category' => 'harassment',
        'reason' => 'in diesem beitrag steht eine konkrete drohung gegen eine namentlich genannte person.',
    ];

    // Ueber die API ...
    $this->postJson('/api/v1/reports', $meldung + [
        'reportable_type' => 'post',
        'reportable_id' => $this->post->id,
    ])->assertStatus(201);

    // ... und ueber das Web.
    $this->post(route('reports.store', ['art' => 'beitrag', 'id' => $this->post->id]), $meldung)
        ->assertRedirect();

    // Zwei Wege, ein Verfahren: beide landen in derselben Tabelle mit
    // demselben Status.
    expect(Report::count())->toBe(2)
        ->and(Report::pluck('status')->unique()->all())
        ->toBe([Report::STATUS_OPEN]);
});

/**
 * Der Waechter.
 *
 * Die Liste unten ist eine Zuordnung: zu jeder Web-Handlung gehoert ein
 * API-Endpunkt, der dasselbe kann. Wer eine Web-Route ergaenzt, ohne die
 * API mitzuziehen, laesst diesen Test fallen - und das ist sein Zweck.
 *
 * Ausgenommen ist, was in einer App keine Entsprechung hat: Formularseiten
 * (die API hat keine Formulare), reine Darstellung, Auffindbarkeits-
 * Infrastruktur und die Moderationsoberflaeche. Jede Ausnahme steht unten
 * mit ihrem Grund - eine Ausnahme ohne Begruendung ist eine Luecke, die
 * sich als Regel verkleidet.
 */
it('haelt zu jeder web-handlung einen api-endpunkt bereit', function (): void {
    $routen = collect(app('router')->getRoutes()->getRoutes());

    $api = $routen
        ->filter(fn ($route): bool => str_starts_with($route->uri(), 'api/'))
        ->map(fn ($route): string => $route->uri())
        ->values();

    /*
     * Was kein API-Gegenstueck braucht, mit Grund.
     */
    $ohneEntsprechung = [
        // Formularseiten. Die API nimmt die Daten entgegen, die das
        // Formular sammelt - eine Seite, die Felder zeigt, hat dort keine
        // Entsprechung.
        'anmelden', 'registrieren', 'schreiben',
        'passwort-neu/{token}', 'melden/{art}/{id}', 'bearbeiten/{post}',
        'beitrag/{post}/antwort/{parent?}', 'konto/loeschen', 'zustimmung',
        'einstellungen', 'adresse-bestaetigen',

        // Darstellung im Browser. Eine App bringt ihr eigenes Aussehen mit.
        'darstellung',

        // Auffindbarkeit (Teil F). Suchmaschinen lesen das Web, nicht die
        // API - die steht sogar in der robots-Sperrliste.
        'robots.txt', 'sitemap.xml', 'sitemap-{teil}.xml', '{post}/og.png',
        '{schluessel}.txt', 'up',

        // Moderation. Eine Oberflaeche fuer sehr wenige Konten, am Rechner
        // benutzt. Ihr Fehlen in der App ist eine Entscheidung, keine
        // Luecke - sie steht in docs/api-v1.md.
        'moderation', 'moderation/{report}', 'moderation/{report}/notiz',
        'moderation/{report}/sperren',

        // Rechtstexte als Seite. Die App bekommt ihre Adressen und die
        // Pflichtangaben ueber /api/v1/legal und zeigt die Texte selbst.
        'impressum', 'datenschutz', 'nutzungsbedingungen', 'richtlinien',
        'kontakt', 'gesperrt',

        // Wege, die aus einer Mail kommen und dort auch hingehoeren.
        'adresse-bestaetigen/{id}/{hash}', 'abo-beenden/{user}',
        'einladung/{code}',

        // Altlast mit dauerhafter Weiterleitung.
        'beitrag/{post}',

        // Livewire und Storage - Infrastruktur des Frameworks.
        'livewire/livewire.js', 'livewire/livewire.min.js.map',
        'livewire/preview-file/{filename}', 'livewire/update',
        'livewire/upload-file', 'storage/{path}',
    ];

    /*
     * Zu jeder verbliebenen Web-Handlung der Endpunkt, der dasselbe kann.
     */
    $zuordnung = [
        '/' => 'api/v1/posts',
        '{post}' => 'api/v1/posts/{post}',
        '{post}/seite/{seite}' => 'api/v1/posts/{post}/comments',
        'themen' => 'api/v1/topics',
        'thema/{topic}' => 'api/v1/topics/{topic}/posts',
        'archiv' => 'api/v1/archive',
        'suche' => 'api/v1/search',
        'profil/{user}' => 'api/v1/profiles/{user}',
        'profil/{user}/folgen' => 'api/v1/profiles/{user}/follow',
        'profil/{user}/blockieren' => 'api/v1/profiles/{user}/block',
        'konto' => 'api/v1/account',
        'konto/datenexport' => 'api/v1/account/export',
        'einstellungen/themen' => 'api/v1/account/topics',
        'abmelden' => 'api/v1/auth/logout',
        'passwort-vergessen' => 'api/v1/auth/password/forgot',
        'passwort-neu' => 'api/v1/auth/password/reset',
        'beitrag/{post}/stimme' => 'api/v1/votes',
        'kommentar/{comment}/stimme' => 'api/v1/votes',
    ];

    $fehlend = [];

    foreach ($routen as $route) {
        $uri = $route->uri();

        if (str_starts_with($uri, 'api/') || in_array($uri, $ohneEntsprechung, true)) {
            continue;
        }

        $erwartet = $zuordnung[$uri] ?? null;

        if ($erwartet === null) {
            $fehlend[] = $uri.' — nicht zugeordnet: entweder einen API-Endpunkt bauen '
                .'oder die Ausnahme mit Grund eintragen';

            continue;
        }

        if (! $api->contains($erwartet)) {
            $fehlend[] = $uri.' — erwartet '.$erwartet;
        }
    }

    expect($fehlend)->toBe([]);
});

it('blockiert und hebt die blockade ueber die api auf', function (): void {
    $token = apiToken($this->leser);

    $this->withToken($token)
        ->postJson('/api/v1/profiles/hallenbad/block')
        ->assertOk()
        ->assertJsonPath('data.blocked', true);

    // A3: keine Zahl, keine Liste - auch nicht im Profil.
    $profil = $this->getJson('/api/v1/profiles/hallenbad')->assertOk()->json('data');

    expect($profil)->not->toHaveKeys(['blocked_by', 'blocks', 'block_count'])
        ->and($profil['stats'])->not->toHaveKeys(['blocks', 'blocked_by']);

    $this->withToken($token)
        ->deleteJson('/api/v1/profiles/hallenbad/block')
        ->assertOk()
        ->assertJsonPath('data.blocked', false);
});

it('nimmt dem blockierten konto das antworten ueber die api', function (): void {
    app(BlockUser::class)->block($this->autor, $this->leser);

    $this->withToken(apiToken($this->leser))
        ->postJson('/api/v1/posts/'.$this->post->slug.'/comments', [
            'body' => 'Ich antworte trotzdem.',
            'stance' => Comment::STANCE_DISSENT,
        ])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'blocked_by_author');
});

it('blendet blockierte antworten im api-thread aus, ohne den baum zu zerreissen', function (): void {
    $wurzel = app(CommentService::class)->create(
        $this->post,
        $this->leser,
        'Eine Antwort, die stehen bleibt.',
        null,
        Comment::STANCE_DISSENT,
    );

    app(CommentService::class)->create(
        $this->post,
        $this->autor,
        'Eine Antwort, die ausgeblendet wird.',
        $wurzel,
        Comment::STANCE_AGREE,
    );

    $token = apiToken($this->leser);

    $this->withToken($token)->postJson('/api/v1/profiles/hallenbad/block')->assertOk();

    $daten = $this->withToken($token)
        ->getJson('/api/v1/posts/'.$this->post->slug.'/comments')
        ->assertOk()
        ->json('data');

    // Die Kette bleibt vollstaendig - nur der Text fehlt.
    expect($daten)->toHaveCount(1)
        ->and($daten[0]['blocked'])->toBeFalse()
        ->and($daten[0]['body'])->toBe('Eine Antwort, die stehen bleibt.')
        ->and($daten[0]['replies'])->toHaveCount(1)
        ->and($daten[0]['replies'][0]['blocked'])->toBeTrue()
        ->and($daten[0]['replies'][0]['body'])->toBeNull()
        // Die Zahlen bleiben: blockieren aendert die Anzeige, nie den Stand.
        ->and($daten[0]['replies'][0])->toHaveKeys(['agree_count', 'dissent_count', 'controversy']);
});

it('meldet ueber die api nichts, was niemand mehr lesen kann', function (): void {
    // Dieselbe Grenze wie im Web (MeldungTest): entfernte, zurueckgezogene
    // und Entwurfsinhalte sind nicht meldbar - sonst waere die Meldung ein
    // Weg, ihren Wortlaut oder ihre Existenz zu erfahren.
    $meldung = [
        'category' => 'harassment',
        'reason' => 'in diesem beitrag steht eine konkrete drohung gegen eine namentlich genannte person.',
    ];

    $this->post->forceFill(['removed_at' => now()])->save();

    $this->postJson('/api/v1/reports', $meldung + [
        'reportable_type' => 'post',
        'reportable_id' => $this->post->id,
    ])
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');

    expect(Report::count())->toBe(0);
});

it('gibt den wortlaut eines entfernten kommentars auch ueber die api nicht heraus', function (): void {
    /*
     * Die Entfernung nach Art. 16 DSA gilt fuer jeden Kanal. Der Datensatz
     * bleibt absichtlich stehen, damit die Antworten darunter
     * nachvollziehbar bleiben - der Text liegt also da und wird
     * ausgeliefert, wenn ihn niemand zurueckhaelt.
     *
     * Das Web ersetzt ihn durch eine Notiz (ModerationTest: "ersetzt eine
     * entfernte antwort durch eine notiz"). Die API hatte diese Schicht
     * nicht: die Schutzmassnahme lag in der View, und die API hat keine.
     * Eine Entfernung, die sich ueber einen zweiten Kanal rueckgaengig
     * machen laesst, ist keine.
     */
    $antwort = app(CommentService::class)->create(
        $this->post,
        $this->autor,
        'Der Wortlaut, den die Moderation genommen hat.',
        null,
        Comment::STANCE_DISSENT,
    );

    $antwort->forceFill(['removed_at' => now()])->save();

    $daten = $this->getJson('/api/v1/posts/'.$this->post->slug.'/comments')
        ->assertOk()
        ->json('data');

    expect($daten[0]['removed'])->toBeTrue()
        ->and($daten[0]['body'])->toBeNull()
        ->and($daten[0]['stance'])->toBeNull()
        // Die Zahlen fallen mit: ein Stand ohne den Text, auf den er sich
        // bezieht, ist kein Ergebnis, sondern ein Rest.
        ->and($daten[0]['agree_count'])->toBeNull()
        ->and($daten[0]['dissent_count'])->toBeNull();

    // Und der Wortlaut steht nirgends in der Antwort.
    $roh = $this->getJson('/api/v1/posts/'.$this->post->slug.'/comments')->getContent();

    expect($roh)->not->toContain('Der Wortlaut, den die Moderation genommen hat.');
});

it('liefert die bewertungsliste aus, statt an der union-abfrage zu zerbrechen', function (): void {
    /*
     * ProfileService::rated() vereinigt Beitraege und Antworten in einer
     * Abfrage und liefert rohe Zeilen, keine Models. Sie in eine
     * Model-Resource zu geben endete in einem 500er.
     */
    app(VoteService::class)->cast($this->leser, $this->post, Vote::LIKE);

    $daten = $this->withToken(apiToken($this->autor))
        ->getJson('/api/v1/account?list=ratings')
        ->assertOk()
        ->json('data');

    expect($daten)->toHaveCount(1)
        ->and($daten[0]['type'])->toBe('post')
        ->and($daten[0]['slug'])->toBe($this->post->slug)
        ->and($daten[0]['agree_count'])->toBe(1);
});
