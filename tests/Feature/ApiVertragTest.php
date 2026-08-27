<?php

declare(strict_types=1);

use App\Models\Comment;
use App\Models\Topic;
use App\Models\User;
use App\Models\Vote;
use App\Notifications\VerifyEmail;
use App\Services\CommentService;
use App\Services\PostService;
use Database\Seeders\TopicSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Der API-Vertrag aus A9.
 *
 * Diese Datei prueft den Vertrag selbst - Auth, Sichtbarkeit, Fehlerformat,
 * Datensparsamkeit. Was die Fachlogik dahinter angeht (Bewertungsfenster,
 * Thread-Positionen, Umstrittenheit), liegt bereits in den bestehenden
 * Tests und wird hier nicht ein zweites Mal behauptet: gleiche Regel,
 * gleiche Quelle.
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

/** Meldet ein Konto an und gibt das Token zurueck. */
function token(User $user, string $geraet = 'app'): string
{
    return test()->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => $geraet,
    ])->json('data.token');
}

it('gibt beim login ein token aus', function (): void {
    $antwort = $this->postJson('/api/v1/auth/login', [
        'email' => $this->leser->email,
        'password' => 'password',
        'device_name' => 'iPhone',
    ])->assertOk();

    expect($antwort->json('data.token'))->toBeString()->not->toBeEmpty()
        ->and($antwort->json('data.token_type'))->toBe('Bearer')
        // Der Ablauf steht in der Antwort, damit der Client ihn nicht
        // selbst ausrechnet (A9).
        ->and($antwort->json('data.expires_at'))->toBeString();

    expect(PersonalAccessToken::where('name', 'iPhone')->count())->toBe(1);
});

it('nennt bei falschen zugangsdaten nicht, welcher teil falsch war', function (): void {
    $this->postJson('/api/v1/auth/login', [
        'email' => $this->leser->email,
        'password' => 'falsch',
    ])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonPath('error.fields.email.0', 'e-mail oder passwort stimmt nicht.');
});

it('widerruft beim abmelden genau das benutzte token', function (): void {
    $telefon = token($this->leser, 'telefon');
    $tablet = token($this->leser, 'tablet');

    $this->withToken($telefon)->postJson('/api/v1/auth/logout')->assertOk();

    // Das benutzte ist weg ...
    expect(PersonalAccessToken::where('name', 'telefon')->count())->toBe(0)
        // ... das andere lebt.
        ->and(PersonalAccessToken::where('name', 'tablet')->count())->toBe(1);

    $this->withToken($tablet)->getJson('/api/v1/auth/me')->assertOk();
});

it('laesst gaeste lesen', function (): void {
    $this->getJson('/api/v1/posts')->assertOk();
    $this->getJson('/api/v1/posts/'.$this->post->slug)->assertOk();
    $this->getJson('/api/v1/posts/'.$this->post->slug.'/comments')->assertOk();
    $this->getJson('/api/v1/topics')->assertOk();
    $this->getJson('/api/v1/profiles/hallenbad')->assertOk();
});

it('laesst gaeste weder schreiben noch bewerten', function (): void {
    $this->postJson('/api/v1/posts', [])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');

    $this->postJson('/api/v1/votes', [
        'votable_type' => 'post',
        'votable_id' => $this->post->id,
        'value' => Vote::DISLIKE,
    ])->assertStatus(401);

    $this->postJson('/api/v1/posts/'.$this->post->slug.'/comments', [])
        ->assertStatus(401);
});

it('nimmt keine zweite stimme desselben kontos auf dasselbe objekt an', function (): void {
    $stimme = fn () => $this->withToken(token($this->leser))->postJson('/api/v1/votes', [
        'votable_type' => 'post',
        'votable_id' => $this->post->id,
        'value' => Vote::DISLIKE,
    ]);

    $stimme()->assertStatus(201);

    // Dieselbe Richtung erneut nimmt die Stimme zurueck - und legt keine
    // zweite an. Der Unique-Index haelt das ohnehin, aber der Vertrag sagt
    // es dem Client ueber "value": null.
    $stimme()->assertOk()->assertJsonPath('data.value', null);

    expect(Vote::where('user_id', $this->leser->id)->count())->toBe(0);
});

it('nimmt nach ablauf des fensters keine stimme mehr, aber eine antwort', function (): void {
    $this->post->forceFill(['votes_close_at' => now()->subMinute()])->save();

    $this->withToken(token($this->leser))->postJson('/api/v1/votes', [
        'votable_type' => 'post',
        'votable_id' => $this->post->id,
        'value' => Vote::DISLIKE,
    ])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'voting_closed');

    // Geschlossen wird die Bewertung, nicht die Diskussion (E7).
    $this->withToken(token($this->leser))
        ->postJson('/api/v1/posts/'.$this->post->slug.'/comments', [
            'body' => 'Der Vergleich mit dem Kellerabteil hinkt, weil dort niemand parkt.',
            'stance' => Comment::STANCE_DISSENT,
        ])
        ->assertStatus(201);
});

it('sagt dem client im beitrag, ob das fenster offen ist', function (): void {
    $this->getJson('/api/v1/posts/'.$this->post->slug)
        ->assertOk()
        ->assertJsonPath('data.voting_open', true)
        ->assertJsonPath('data.votes_close_at', $this->post->votes_close_at->toAtomString());

    $this->post->forceFill(['votes_close_at' => now()->subMinute()])->save();

    $this->getJson('/api/v1/posts/'.$this->post->slug)
        ->assertOk()
        ->assertJsonPath('data.voting_open', false);
});

it('haelt entwuerfe vor fremden konten verborgen', function (): void {
    $entwurf = app(PostService::class)->saveDraft(
        $this->autor,
        'Ein Gedanke, der noch nicht fertig ist',
        str_repeat('Noch unfertig. ', 20),
        Topic::firstWhere('name', 'Politik'),
    );

    // Ein Entwurf hat keinen Slug - er ist ueber die API gar nicht
    // adressierbar. Auch die Liste zeigt ihn nicht.
    expect($entwurf->slug)->toBeNull();

    $liste = $this->withToken(token($this->leser))->getJson('/api/v1/posts')->assertOk();

    $titel = array_column((array) $liste->json('data'), 'title');

    expect($titel)->not->toContain('Ein Gedanke, der noch nicht fertig ist');
});

/**
 * Web und API teilen sich einen Filter (PostService::listQuery), damit die
 * App nicht zeigt, was auf der Website ausgeblendet ist. Der Test prueft
 * beide Listen im selben Durchgang: eine Filteraenderung, die nur eine
 * Seite erreicht, faellt hier auf und nicht erst in der App.
 */
it('zeigt in der api-liste dieselben beitraege wie im web-feed', function (): void {
    $politik = Topic::firstWhere('name', 'Politik');
    $service = app(PostService::class);
    $text = str_repeat('Genug Text, damit der Beitrag die Mindestlaenge erreicht. ', 3);

    $zurueckgezogen = $service->createPublished($this->autor, 'Vom Autor zurueckgezogen', $text, $politik);
    $zurueckgezogen->forceFill(['withdrawn_at' => now()])->save();

    $entfernt = $service->createPublished($this->autor, 'Von der Moderation entfernt', $text, $politik);
    $entfernt->forceFill(['removed_at' => now()])->save();

    $service->saveDraft($this->autor, 'Liegt noch als Entwurf herum', $text, $politik);

    // Ein abgeschlossener Beitrag bleibt seit dem 8. August 2026 in der
    // Liste - in beiden.
    $abgeschlossen = $service->createPublished($this->autor, 'Das Fenster ist zu, der Beitrag bleibt', $text, $politik);
    $abgeschlossen->forceFill(['votes_close_at' => now()->subHour()])->save();

    $web = $this->get('/')->assertOk();
    $ausApi = array_column((array) $this->getJson('/api/v1/posts')->assertOk()->json('data'), 'title');

    foreach ([$this->post->title, 'Das Fenster ist zu, der Beitrag bleibt'] as $sichtbar) {
        $web->assertSee($sichtbar);
        expect($ausApi)->toContain($sichtbar);
    }

    foreach (['Vom Autor zurueckgezogen', 'Von der Moderation entfernt', 'Liegt noch als Entwurf herum'] as $verborgen) {
        $web->assertDontSee($verborgen);
        expect($ausApi)->not->toContain($verborgen);
    }
});

it('loescht das konto wirklich und widerruft dabei alle token', function (): void {
    $telefon = token($this->leser, 'telefon');
    token($this->leser, 'tablet');

    $id = $this->leser->id;

    $this->withToken($telefon)->deleteJson('/api/v1/account', [
        'password' => 'password',
    ])
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    expect(User::find($id))->toBeNull()
        ->and(PersonalAccessToken::where('tokenable_id', $id)->count())->toBe(0);

    /*
     * Das eben noch gueltige Token oeffnet nichts mehr.
     *
     * forgetGuards() davor ist ein Testartefakt und keine Aussage ueber
     * die Anwendung: innerhalb eines Testlaufs teilen sich mehrere
     * Aufrufe dieselbe Anwendungsinstanz, und der Guard haelt das im
     * vorigen Aufruf aufgeloeste Konto noch im Speicher. In Produktion ist
     * jeder Aufruf ein eigener Prozess.
     */
    $this->app['auth']->forgetGuards();

    $this->withToken($telefon)->getJson('/api/v1/auth/me')->assertStatus(401);
});

it('verlangt fuer die kontoloeschung das passwort', function (): void {
    $this->withToken(token($this->leser))
        ->deleteJson('/api/v1/account', ['password' => 'falsch'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed');

    expect(User::find($this->leser->id))->not->toBeNull();
});

it('haelt das fehlerformat bei 401, 404, 422 und 429 ein', function (): void {
    // 401
    $this->getJson('/api/v1/auth/me')
        ->assertStatus(401)
        ->assertJsonStructure(['error' => ['code', 'message']])
        ->assertJsonPath('error.code', 'unauthenticated');

    // 404 - auch die Modellbindung faellt ins Format, nicht in Laravels
    // Standardantwort.
    $this->getJson('/api/v1/posts/gibt-es-nicht')
        ->assertStatus(404)
        ->assertJsonStructure(['error' => ['code', 'message']])
        ->assertJsonPath('error.code', 'not_found');

    // 422 mit Feldliste
    $this->withToken(token($this->leser))->postJson('/api/v1/posts', [])
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['code', 'message', 'fields']])
        ->assertJsonPath('error.code', 'validation_failed');

    // 429
    $token = token($this->leser);

    for ($i = 0; $i < 6; $i++) {
        $antwort = $this->withToken($token)->postJson('/api/v1/votes', [
            'votable_type' => 'post',
            'votable_id' => $this->post->id,
            'value' => Vote::DISLIKE,
        ]);
    }

    // Die Stimmgrenze liegt bei 120/h - fuer den 429 braucht es den
    // engeren Login-Limiter.
    for ($i = 0; $i < 8; $i++) {
        $antwort = $this->postJson('/api/v1/auth/login', [
            'email' => $this->leser->email,
            'password' => 'falsch',
        ]);
    }

    $antwort->assertStatus(429)
        ->assertJsonStructure(['error' => ['code', 'message']])
        ->assertJsonPath('error.code', 'too_many_requests');
});

it('gibt kein feld aus, das nicht im vertrag steht', function (): void {
    $daten = $this->getJson('/api/v1/posts/'.$this->post->slug)->assertOk()->json('data');

    expect(array_keys($daten))->toEqualCanonicalizing([
        'slug', 'title', 'body', 'author', 'topic', 'digital_source_type',
        'agree_count', 'dissent_count', 'comment_count', 'controversy',
        'voting_open', 'votes_close_at', 'published_at', 'edited_at',
    ]);

    // Kein Fremdschluessel, keine interne id, keine Moderationsspalte.
    expect($daten)->not->toHaveKeys(['id', 'user_id', 'topic_id', 'removed_at', 'removed_by', 'withdrawn_at']);
});

it('nennt im profil keine mailadresse und keinen punktestand', function (): void {
    $daten = $this->getJson('/api/v1/profiles/hallenbad')->assertOk()->json('data');

    expect(array_keys($daten))->toEqualCanonicalizing(['pseudonym', 'registered_at', 'stats'])
        ->and(array_keys($daten['stats']))->toEqualCanonicalizing([
            'posts', 'comments', 'replies_received', 'ratings_received', 'topics',
        ]);

    // A3: kein Karma, keine Followerzahl, kein Avatar.
    expect($daten['stats'])->not->toHaveKeys(['karma', 'score', 'followers', 'following'])
        ->and($daten)->not->toHaveKeys(['email', 'avatar', 'moderator_since']);
});

it('liefert den thread als baum und nicht als flache liste', function (): void {
    $comments = app(CommentService::class);

    $wurzel = $comments->create(
        $this->post,
        $this->leser,
        'Die Flaeche ist knapp, der Preis dafuer ist es nicht.',
        null,
        Comment::STANCE_DISSENT,
    );

    $comments->create(
        $this->post,
        $this->autor,
        'Genau das ist der Punkt: knapp und trotzdem verschenkt.',
        $wurzel,
        Comment::STANCE_AGREE,
    );

    $daten = $this->getJson('/api/v1/posts/'.$this->post->slug.'/comments')
        ->assertOk()
        ->json('data');

    expect($daten)->toHaveCount(1)
        ->and($daten[0]['position'])->toBe('1')
        ->and($daten[0]['replies'])->toHaveCount(1)
        ->and($daten[0]['replies'][0]['position'])->toBe('1.1')
        ->and($daten[0]['replies'][0]['replies'])->toBe([]);
});

/**
 * Ein entfernter Kommentar bleibt im Baum stehen - die Antworten darunter
 * muessen lesbar bleiben -, aber sein Wortlaut kommt nicht mit.
 *
 * Im Web haelt die Blade-Komponente ihn zurueck. Die API hat keine
 * Komponente, also lag der Text offen: eine Entfernung, die sich ueber
 * einen zweiten Kanal rueckgaengig machen laesst, ist keine.
 */
it('gibt den wortlaut eines entfernten kommentars nicht heraus', function (): void {
    $kommentar = app(CommentService::class)->create(
        $this->post,
        $this->leser,
        'Ein Satz, den die Moderation entfernt hat.',
    );

    $kommentar->forceFill(['removed_at' => now()])->save();

    $daten = $this->getJson('/api/v1/posts/'.$this->post->slug.'/comments')
        ->assertOk()
        ->json('data');

    expect($daten)->toHaveCount(1)
        ->and($daten[0]['removed'])->toBeTrue()
        ->and($daten[0]['body'])->toBeNull()
        ->and($daten[0]['stance'])->toBeNull()
        ->and($daten[0]['agree_count'])->toBeNull();

    // Auch nicht fuer ein angemeldetes Konto - entfernt ist entfernt.
    $mitKonto = $this->withToken(token($this->leser))
        ->getJson('/api/v1/posts/'.$this->post->slug.'/comments')
        ->assertOk()
        ->json('data');

    expect($mitKonto[0]['body'])->toBeNull();
});

it('sperrt das schreiben ohne bestaetigte adresse, laesst aber lesen', function (): void {
    $frisch = User::factory()->unverified()->create();

    $token = token($frisch);

    // Ein Token gibt es - dieselbe Regel wie im Web, wo ein unbestaetigtes
    // Konto angemeldet ist und lesen darf.
    $this->withToken($token)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.email_verified', false);

    $this->withToken($token)->postJson('/api/v1/posts', [
        'title' => 'Ein Titel, der lang genug ist',
        'body' => str_repeat('Ein Text mit genuegend Zeichen. ', 10),
        'topic' => 'politik',
    ])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'email_unverified');
});

/**
 * Der Beitrag laesst sich mit nichts als dem bewerten, was die API selbst
 * herausgibt.
 *
 * Das ist der Test, den es vorher nicht gab - und deshalb fiel die Luecke
 * nicht auf: die uebrigen Stimmtests nehmen $this->post->id aus der
 * Factory. Ein Client hat diese Zahl nie. PostResource liefert bewusst
 * keine id, weil der Slug die Adresse des Beitrags ist; ueber
 * POST /votes mit "votable_id" war ein Beitrag damit unerreichbar.
 *
 * Die Regel dahinter ist allgemeiner als dieser eine Fall: ein
 * Vertragstest, der Werte aus der Datenbank nimmt statt aus einer Antwort,
 * prueft die Anwendung und nicht den Vertrag.
 */
it('laesst einen beitrag allein mit den angaben aus der api bewerten', function (): void {
    $token = token($this->leser);

    // Schritt 1: die Liste - mehr weiss ein frisch gestarteter Client nicht.
    $slug = $this->withToken($token)
        ->getJson('/api/v1/posts')
        ->assertOk()
        ->json('data.0.slug');

    expect($slug)->toBeString()->not->toBeEmpty();

    // Der Beitrag selbst gibt keine id her - das ist Absicht und bleibt so.
    $this->withToken($token)->getJson('/api/v1/posts/'.$slug)
        ->assertOk()
        ->assertJsonMissingPath('data.id');

    // Schritt 2: abstimmen, allein mit dem Slug.
    $antwort = $this->withToken($token)
        ->postJson('/api/v1/posts/'.$slug.'/votes', ['value' => Vote::DISLIKE])
        ->assertStatus(201);

    expect($antwort->json('data.value'))->toBe(Vote::DISLIKE)
        ->and($antwort->json('data.dissent_count'))->toBe(1)
        ->and($antwort->json('data.agree_count'))->toBe(0)
        // Die id der Stimme steht in der Antwort, damit DELETE /votes/{id}
        // erreichbar ist. Sie gehoert der Stimme, nicht dem Beitrag.
        ->and($antwort->json('data.id'))->toBeInt();

    // Schritt 3: der Beitrag zeigt die eigene Stimme.
    $this->withToken($token)->getJson('/api/v1/posts/'.$slug)
        ->assertOk()
        ->assertJsonPath('data.my_vote', Vote::DISLIKE)
        ->assertJsonPath('data.dissent_count', 1);

    // Schritt 4: zuruecknehmen ueber die id aus Schritt 2.
    $this->withToken($token)
        ->deleteJson('/api/v1/votes/'.$antwort->json('data.id'))
        ->assertOk()
        ->assertJsonPath('data.dissent_count', 0);
});

it('nimmt dieselbe richtung am beitrag als ruecknahme', function (): void {
    $token = token($this->leser);
    $weg = '/api/v1/posts/'.$this->post->slug.'/votes';

    $this->withToken($token)->postJson($weg, ['value' => Vote::LIKE])
        ->assertStatus(201)
        ->assertJsonPath('data.value', Vote::LIKE);

    // Dieselbe Umschalt-Semantik wie ueber /votes und wie im Web. Was gilt,
    // steht in der Antwort - der Client muss nicht raten.
    $this->withToken($token)->postJson($weg, ['value' => Vote::LIKE])
        ->assertOk()
        ->assertJsonPath('data.value', null)
        ->assertJsonPath('data.agree_count', 0);
});

it('nimmt am beitrag keine stimme ohne konto und keine nach fensterschluss', function (): void {
    $weg = '/api/v1/posts/'.$this->post->slug.'/votes';

    $this->postJson($weg, ['value' => Vote::LIKE])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');

    $this->post->forceFill(['votes_close_at' => now()->subMinute()])->save();

    $this->withToken(token($this->leser))->postJson($weg, ['value' => Vote::LIKE])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'voting_closed');
});

it('gibt einen fremden entwurf auch beim abstimmen als 404 aus', function (): void {
    $entwurf = app(PostService::class)->saveDraft(
        $this->autor,
        'Ein Entwurf, den niemand sonst sieht',
        str_repeat('Noch nicht veroeffentlicht. ', 10),
        Topic::firstWhere('name', 'Politik'),
    );

    // Ein Entwurf hat keinen Slug - schon deshalb ist die Adresse nicht zu
    // bilden. Der Test steht trotzdem: er haelt fest, dass hier 404 gilt
    // und nicht 403. Ein 403 waere die Auskunft, dass es ihn gibt.
    expect($entwurf->slug)->toBeNull();

    $this->withToken(token($this->leser))
        ->postJson('/api/v1/posts/irgendein-nicht-vergebener-slug/votes', ['value' => Vote::LIKE])
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');
});

/*
 * Die Endpunkte, ohne die ein App-Konto feststeckt.
 *
 * Jeder davon loest einen Zustand auf, den die API selbst erzeugt: sie
 * lehnt mit einem Fehlercode ab, und ohne diesen Weg gaebe es aus dem
 * Fehler keinen Ausgang. Ein Fehlercode ohne Ausgang ist eine Sackgasse.
 */
it('laesst die bestaetigungsmail ueber die api neu anfordern', function (): void {
    Notification::fake();

    $frisch = User::factory()->unverified()->create();

    $this->withToken(token($frisch))
        ->postJson('/api/v1/auth/email/resend')
        ->assertOk()
        ->assertJsonPath('data.sent', true);

    Notification::assertSentTo($frisch, VerifyEmail::class);
});

it('sagt bei bereits bestaetigter adresse den zustand, statt noch eine mail zu schicken', function (): void {
    Notification::fake();

    $this->withToken(token($this->leser))
        ->postJson('/api/v1/auth/email/resend')
        ->assertOk()
        ->assertJsonPath('data.sent', false)
        ->assertJsonPath('data.email_verified', true);

    Notification::assertNothingSent();
});

it('schickt einen reset-link, ohne zu verraten ob es das konto gibt', function (): void {
    Notification::fake();

    // Dieselbe Antwort in beiden Faellen - sonst wird der Endpunkt zum
    // Verzeichnis registrierter Adressen.
    $bekannt = $this->postJson('/api/v1/auth/password/forgot', [
        'email' => $this->leser->email,
    ])->assertOk()->json('data');

    $unbekannt = $this->postJson('/api/v1/auth/password/forgot', [
        'email' => 'gibt-es-nicht@example.org',
    ])->assertOk()->json('data');

    expect($bekannt)->toBe($unbekannt);
});

it('setzt das passwort ueber die api neu und widerruft dabei alle token', function (): void {
    $altes = token($this->leser, 'altes-geraet');

    $reset = Password::createToken($this->leser);

    $this->postJson('/api/v1/auth/password/reset', [
        'token' => $reset,
        'email' => $this->leser->email,
        'password' => 'ein-hinreichend-langes-neues-passwort',
        'password_confirmation' => 'ein-hinreichend-langes-neues-passwort',
    ])
        ->assertOk()
        ->assertJsonPath('data.reset', true);

    // Wer sein Passwort zuruecksetzt, tut das oft, weil ein fremdes Geraet
    // Zugriff hatte. Ein Token, das den Reset ueberlebt, waere genau der
    // Zugang, den er schliessen soll.
    expect(PersonalAccessToken::where('name', 'altes-geraet')->count())->toBe(0);

    $this->app['auth']->forgetGuards();
    $this->withToken($altes)->getJson('/api/v1/auth/me')->assertStatus(401);
});

it('loest consent_required ueber die api auf, statt in den browser zu schicken', function (): void {
    // Eine neue Fassung macht die gespeicherte Zustimmung ungueltig.
    config(['klatxt.legal.terms.version' => '2.0']);

    $token = token($this->leser);

    // Schreiben ist zu ...
    $this->withToken($token)->postJson('/api/v1/posts', [
        'title' => 'Ein Titel, der lang genug ist',
        'body' => str_repeat('Ein Text mit genuegend Zeichen. ', 10),
        'topic' => 'politik',
    ])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'consent_required');

    // ... und die App erfaehrt, was offen ist ...
    $this->withToken($token)->getJson('/api/v1/consent')
        ->assertOk()
        ->assertJsonPath('data.outstanding.0.document', 'terms')
        ->assertJsonPath('data.outstanding.0.version', '2.0');

    // ... und kann zustimmen.
    $this->withToken($token)->postJson('/api/v1/consent', ['accepted' => true])
        ->assertOk()
        ->assertJsonPath('data.outstanding', []);

    $this->withToken($token)->postJson('/api/v1/posts', [
        'title' => 'Ein Titel, der lang genug ist',
        'body' => str_repeat('Ein Text mit genuegend Zeichen. ', 10),
        'topic' => 'politik',
    ])->assertStatus(201);
});

it('nennt einem gesperrten konto den grund, statt auf eine webseite zu verweisen', function (): void {
    $this->leser->forceFill([
        'suspended_at' => now(),
        'suspended_until' => now()->addDays(3),
        'suspension_reason' => 'wiederholte beleidigungen in mehreren threads.',
    ])->save();

    $antwort = $this->withToken(token($this->leser))
        ->getJson('/api/v1/auth/me')
        ->assertOk();

    expect($antwort->json('data.suspended'))->toBeTrue()
        ->and($antwort->json('data.suspension.reason'))
        ->toBe('wiederholte beleidigungen in mehreren threads.')
        ->and($antwort->json('data.suspension.until'))->toBeString();
});
