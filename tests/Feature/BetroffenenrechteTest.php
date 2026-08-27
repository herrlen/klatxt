<?php

declare(strict_types=1);

use App\Models\Comment;
use App\Models\Consent;
use App\Models\DeletionLogEntry;
use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use App\Models\Vote;
use App\Services\CommentService;
use App\Services\PostService;
use App\Services\VoteService;
use Database\Seeders\TopicSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function (): void {
    $this->seed(TopicSeeder::class);

    $this->user = User::factory()->create([
        'pseudonym' => 'seitenblick',
        'email' => 'seitenblick@example.org',
        'password' => Hash::make('wortwolke-mit-luft'),
    ]);

    $this->post = app(PostService::class)->createPublished(
        $this->user,
        'Ob Beteiligung an Bauleitplanung wirklich etwas aendert',
        str_repeat('Ein Satz zur Sache, der lang genug ist, um die Mindestlaenge zu erreichen. ', 4),
        Topic::firstWhere('name', 'Politik'),
    );
});

/*
 * Auskunft und Datenuebertragbarkeit
 */

it('gibt alle eigenen daten als json-download heraus', function (): void {
    app(CommentService::class)->create($this->post, $this->user, 'Sehe ich anders.');
    app(VoteService::class)->cast($this->user, $this->post, Vote::LIKE);

    $response = $this->actingAs($this->user)->get(route('account.export'));

    $response->assertOk()
        ->assertHeader('content-disposition', 'attachment; filename="klatxt-datenexport-'
            .now()->format('Y-m-d').'.json"');

    $daten = $response->json();

    expect($daten['konto']['pseudonym'])->toBe('seitenblick')
        ->and($daten['konto']['email'])->toBe('seitenblick@example.org')
        ->and($daten['beitraege'])->toHaveCount(1)
        ->and($daten['kommentare'])->toHaveCount(1)
        ->and($daten['stimmen'])->toHaveCount(1);
});

it('nennt im export die richtung jeder stimme, wie sie abgegeben wurde', function (): void {
    /*
     * Der Export ist eine Auskunft nach Art. 15 DSGVO - er muss stimmen.
     * Eine Zustimmung, die dort als Widerspruch steht, ist keine
     * Ungenauigkeit, sondern eine falsche Auskunft ueber die
     * Meinungsaeusserung der betroffenen Person.
     *
     * Der Fall war real: die Uebersetzung verglich gegen 'agree', die
     * gespeicherten Werte heissen seit dem 1. August 2026 aber like und
     * dislike (Migration stimmen_heissen_like_und_dislike). Damit wurde
     * jede Stimme als Widerspruch ausgewiesen - auch jede Zustimmung.
     *
     * Der Test vorher zaehlt die Stimmen und prueft ihre Richtung nicht.
     * Genau durch diese Luecke ist der Fehler gegangen.
     */
    $fremd = User::factory()->create();
    $fremderBeitrag = app(PostService::class)->createPublished(
        $fremd,
        'Ein Beitrag, dem widersprochen wird und der lang genug heisst',
        str_repeat('Ein Satz zur Sache, der die Mindestlaenge erreicht. ', 5),
        Topic::firstWhere('name', 'Politik'),
    );

    // Auch eine Stimme auf einen Kommentar: die Uebersetzung gilt fuer
    // beide Arten, und der Export nennt sie in derselben Liste.
    $kommentar = app(CommentService::class)->create($fremderBeitrag, $fremd, 'Sehe ich anders.');

    app(VoteService::class)->cast($this->user, $this->post, Vote::LIKE);
    app(VoteService::class)->cast($this->user, $fremderBeitrag, Vote::DISLIKE);
    app(VoteService::class)->cast($this->user, $kommentar, Vote::LIKE);

    $stimmen = (array) $this->actingAs($this->user)
        ->get(route('account.export'))
        ->json('stimmen');

    /*
     * Nach Art getrennt und nicht ueber alles hinweg nach Titel: ein
     * Kommentar traegt im Export den Titel seines Beitrags, und ein
     * gemeinsamer Schluessel wuerde die beiden Eintraege uebereinander
     * schreiben.
     */
    $aufBeitrag = array_column(
        array_filter($stimmen, fn (array $stimme): bool => $stimme['auf'] === 'beitrag'),
        'richtung',
        'titel',
    );

    $aufKommentar = array_column(
        array_filter($stimmen, fn (array $stimme): bool => $stimme['auf'] === 'kommentar'),
        'richtung',
    );

    expect($aufBeitrag[$this->post->title])->toBe('zustimmung')
        ->and($aufBeitrag[$fremderBeitrag->title])->toBe('widerspruch')
        ->and($aufKommentar)->toBe(['zustimmung']);
});

it('nennt im export zweck, empfaenger und speicherdauer', function (): void {
    // Art. 15 verlangt mehr als die Rohdaten - wer exportiert, soll nicht
    // zusaetzlich ein Rechtsdokument lesen muessen.
    $daten = $this->actingAs($this->user)->get(route('account.export'))->json();

    expect($daten['hinweis'])->toHaveKeys([
        'was_ist_das', 'zwecke', 'empfaenger', 'speicherdauer', 'rechte',
    ]);
});

it('liefert den ip-hash aus dem einwilligungsnachweis nicht mit aus', function (): void {
    $this->user->consents()->create([
        'document_type' => Consent::TYPE_TERMS,
        'document_version' => '1.0',
        'accepted_at' => now(),
        'ip_hash' => str_repeat('a', 64),
    ]);

    $roh = $this->actingAs($this->user)->get(route('account.export'))->getContent();

    expect($roh)->not->toContain(str_repeat('a', 64))
        ->and($roh)->not->toContain('ip_hash');
});

it('laesst niemanden fremde daten exportieren', function (): void {
    $this->get(route('account.export'))->assertRedirect(route('login'));
});

/*
 * Loeschung
 */

it('loescht das konto und anonymisiert die inhalte', function (): void {
    app(CommentService::class)->create($this->post, $this->user, 'Sehe ich anders.');

    $this->actingAs($this->user)
        ->delete(route('account.destroy'), ['password' => 'wortwolke-mit-luft'])
        ->assertRedirect(route('posts.index'))
        ->assertSessionHas('deletion_reference');

    expect(User::count())->toBe(0);

    $post = Post::first();
    $comment = Comment::first();

    // Der Text bleibt, der Personenbezug faellt weg.
    expect($post)->not->toBeNull()
        ->and($post->user_id)->toBeNull()
        ->and($post->title)->toContain('Bauleitplanung')
        ->and($comment->user_id)->toBeNull()
        ->and($comment->body)->toBe('Sehe ich anders.');

    $this->assertGuest();
});

it('hebt das alte pseudonym nirgends auf', function (): void {
    $this->actingAs($this->user)
        ->delete(route('account.destroy'), ['password' => 'wortwolke-mit-luft']);

    // Eine Anonymisierung, die den Namen in einem Feld behaelt, ist keine.
    // Deshalb wird hier jede Spalte jeder betroffenen Tabelle durchsucht,
    // statt nur die zu pruefen, an die man gerade denkt.
    //
    // "users" steht bewusst mit in der Liste: ohne sie hat dieser Test
    // einmal uebersehen, dass Auth::logout() das geloeschte Konto wieder
    // eingefuegt hat.
    foreach (['users', 'posts', 'comments', 'votes', 'consents', 'deletion_log', 'sessions'] as $tabelle) {
        foreach (DB::table($tabelle)->get() as $zeile) {
            expect(json_encode($zeile, JSON_UNESCAPED_UNICODE))
                ->not->toContain('seitenblick')
                ->not->toContain('seitenblick@example.org');
        }
    }
});

/**
 * Die Zugriffstoken der App gehen mit dem Konto - auf beiden Wegen.
 *
 * Bis zum 27. August 2026 loeschte sie nur der API-Controller. Wer sein
 * Konto ueber die Website loeschte, liess sie stehen: tokenable ist
 * polymorph und hat keinen Fremdschluessel, es raeumt also niemand
 * hinterher auf. Ein Token traegt den selbst vergebenen Geraetenamen und
 * ist damit ein personenbezogenes Datum, das eine Loeschung ueberlebt hat.
 */
it('widerruft die zugriffstoken auch bei der loeschung ueber das web', function (): void {
    $this->user->createToken('iPhone von seitenblick');
    $this->user->createToken('altes telefon');

    expect(PersonalAccessToken::count())->toBe(2);

    $this->actingAs($this->user)
        ->delete(route('account.destroy'), ['password' => 'wortwolke-mit-luft'])
        ->assertRedirect(route('posts.index'));

    expect(PersonalAccessToken::count())->toBe(0);

    // Und der Nachweis nach Art. 17 nennt sie. Eine Datenart, die im
    // Protokoll fehlt, ist im Nachweis nicht geloescht worden.
    expect(DeletionLogEntry::sole()->tokens_deleted)->toBe(2);
});

it('zeigt anonymisierte beitraege im feed ohne pseudonym', function (): void {
    $this->actingAs($this->user)
        ->delete(route('account.destroy'), ['password' => 'wortwolke-mit-luft']);

    $this->get(route('posts.index'))
        ->assertOk()
        ->assertSee(__('klatxt.deleted_author'))
        ->assertDontSee('seitenblick');

    $this->get(route('posts.show', Post::first()))
        ->assertOk()
        ->assertSee(__('klatxt.deleted_author'));
});

it('loescht die stimmen und zaehlt die betroffenen beitraege neu aus', function (): void {
    $fremd = User::factory()->create();
    $fremderBeitrag = app(PostService::class)->createPublished(
        $fremd,
        'Ein zweiter Beitrag mit einem ausreichend langen Titel',
        str_repeat('Text, der die Mindestlaenge ueberschreitet und nichts weiter tut. ', 4),
        Topic::first(),
    );

    app(VoteService::class)->cast($this->user, $fremderBeitrag, Vote::LIKE);
    app(VoteService::class)->cast($fremd, $fremderBeitrag, Vote::DISLIKE);

    expect($fremderBeitrag->fresh()->agree_count)->toBe(1);

    $this->actingAs($this->user)
        ->delete(route('account.destroy'), ['password' => 'wortwolke-mit-luft']);

    // Die Stimme ist weg - und der Zaehler laeuft nicht davon.
    expect(Vote::count())->toBe(1)
        ->and($fremderBeitrag->fresh()->agree_count)->toBe(0)
        ->and($fremderBeitrag->fresh()->dissent_count)->toBe(1);
});

it('protokolliert die loeschung ohne personenbezug', function (): void {
    app(CommentService::class)->create($this->post, $this->user, 'Sehe ich anders.');
    app(VoteService::class)->cast($this->user, $this->post, Vote::LIKE);

    $response = $this->actingAs($this->user)
        ->delete(route('account.destroy'), ['password' => 'wortwolke-mit-luft']);

    $eintrag = DeletionLogEntry::sole();

    expect($eintrag->reference)->toBe(session('deletion_reference'))
        ->and($eintrag->posts_anonymised)->toBe(1)
        ->and($eintrag->comments_anonymised)->toBe(1)
        ->and($eintrag->votes_deleted)->toBe(1);

    // Kein Fremdschluessel, keine Adresse, kein Pseudonym.
    expect(array_keys($eintrag->getAttributes()))->not->toContain('user_id', 'email');

    $response->assertSessionHas('deletion_reference');
});

it('loescht ohne passwort nichts', function (): void {
    $this->actingAs($this->user)
        ->delete(route('account.destroy'), ['password' => 'falsch-aber-lang-genug'])
        ->assertSessionHasErrors('password');

    expect(User::count())->toBe(1);
    $this->assertAuthenticated();
});

it('nennt vor dem loeschen, was mit den beitraegen passiert', function (): void {
    // Die Anonymisierung stuetzt sich auf ein berechtigtes Interesse und
    // ist deshalb nur zulaessig, wenn sie transparent gemacht wird.
    $this->actingAs($this->user)->get(route('account.delete'))
        ->assertOk()
        ->assertSee('ohne autorenangabe', false)
        ->assertSee(__('klatxt.deleted_author'), false)
        ->assertSee('stimmen werden gelöscht', false);
});
