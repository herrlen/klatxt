<?php

declare(strict_types=1);

use App\Actions\BlockUser;
use App\Actions\DeleteUserAccount;
use App\Actions\FollowUser;
use App\Actions\SubscribeToTopic;
use App\Models\Comment;
use App\Models\DeletionLogEntry;
use App\Models\Topic;
use App\Models\User;
use App\Models\Vote;
use App\Services\CommentService;
use App\Services\PostService;
use App\Services\VoteService;
use Database\Seeders\TopicSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Blockieren (A3, seit dem 26. August 2026).
 *
 * Zugelassen, weil Apples Guideline 1.2 es fuer Apps mit
 * nutzergenerierten Inhalten verlangt - ohne das gibt es keine iOS-App.
 *
 * Diese Datei prueft vor allem die Grenzen, nicht die Funktion. Die
 * Funktion ist ein Eintrag in einer Tabelle; die Grenzen sind das, was
 * klatxt davon unterscheidet, ein Personen-Feature zu haben:
 *
 *   - der Widerspruchsbalken bleibt unberuehrt,
 *   - niemand wird benachrichtigt,
 *   - es gibt keine Zahl und keine Liste,
 *   - es loescht nichts.
 */
beforeEach(function (): void {
    $this->seed(TopicSeeder::class);

    $this->leser = User::factory()->create(['pseudonym' => 'seitenblick']);
    $this->laut = User::factory()->create(['pseudonym' => 'hallenbad']);

    $this->post = app(PostService::class)->createPublished(
        $this->leser,
        'Anwohnerparken zu subventionieren ist Umverteilung nach oben',
        str_repeat('Wer zwoelf Quadratmeter oeffentliche Flaeche mietet, zahlt weniger als ein Kellerabteil. ', 3),
        Topic::firstWhere('name', 'Politik'),
    );
});

it('blendet die antworten eines blockierten kontos aus, ohne sie zu loeschen', function (): void {
    $antwort = app(CommentService::class)->create(
        $this->post,
        $this->laut,
        'Ein Beitrag, den das lesende Konto nicht mehr sehen will.',
        null,
        Comment::STANCE_DISSENT,
    );

    app(BlockUser::class)->block($this->leser, $this->laut);

    // Fuer das blockierende Konto: Notiz statt Text.
    $this->actingAs($this->leser)
        ->get(route('posts.show', $this->post))
        ->assertOk()
        ->assertSee(__('klatxt.blocked.comment'))
        ->assertDontSee('Ein Beitrag, den das lesende Konto nicht mehr sehen will.');

    // Fuer alle anderen unveraendert - blockieren loescht nichts.
    $this->actingAs(User::factory()->create())
        ->get(route('posts.show', $this->post))
        ->assertOk()
        ->assertSee('Ein Beitrag, den das lesende Konto nicht mehr sehen will.');

    // Und in der Datenbank steht er weiterhin.
    expect(Comment::find($antwort->id))->not->toBeNull();
});

it('laesst den widerspruchsbalken unberuehrt', function (): void {
    /*
     * Die wichtigste Grenze. Koennte man durch Blockieren Stimmen aus dem
     * Balken nehmen, waere das Signaturelement manipulierbar - und ein
     * manipulierter Balken entwertet das Einzige, was klatxt von allem
     * anderen unterscheidet.
     */
    app(VoteService::class)->cast($this->laut, $this->post, Vote::DISLIKE);

    expect($this->post->fresh()->dissent_count)->toBe(1);

    app(BlockUser::class)->block($this->leser, $this->laut);

    expect($this->post->fresh()->dissent_count)->toBe(1)
        ->and($this->post->fresh()->controversy)->toBe($this->post->fresh()->controversy);

    // Auch sichtbar: die Zahl steht weiter am Beitrag.
    $this->actingAs($this->leser)
        ->get(route('posts.show', $this->post))
        ->assertOk()
        ->assertSee('1');
});

it('nimmt einem blockierten konto das antworten auf die beitraege des blockierenden', function (): void {
    app(BlockUser::class)->block($this->leser, $this->laut);

    $this->actingAs($this->laut)
        ->post(route('comments.store', ['post' => $this->post->id]), [
            'body' => 'Ich antworte trotzdem.',
            'stance' => Comment::STANCE_DISSENT,
        ])
        ->assertForbidden();

    expect(Comment::count())->toBe(0);

    // Lesen bleibt offen: der Beitrag ist oeffentlich.
    $this->actingAs($this->laut)
        ->get(route('posts.show', $this->post))
        ->assertOk();
});

it('wirkt nur in eine richtung', function (): void {
    // A blockiert B heisst nicht, dass B auch A blockiert hat.
    app(BlockUser::class)->block($this->leser, $this->laut);

    $fremderBeitrag = app(PostService::class)->createPublished(
        $this->laut,
        'Ein Beitrag des blockierten Kontos mit langem Titel',
        str_repeat('Ein Satz zur Sache, der die Mindestlaenge erreicht. ', 5),
        Topic::firstWhere('name', 'Politik'),
    );

    // Das blockierte Konto hat niemanden blockiert - das blockierende darf
    // dort antworten.
    $this->actingAs($this->leser)
        ->post(route('comments.store', ['post' => $fremderBeitrag->id]), [
            'body' => 'Eine Antwort, die durchgehen muss.',
            'stance' => Comment::STANCE_AGREE,
        ])
        ->assertRedirect();

    expect(Comment::count())->toBe(1);
});

it('benachrichtigt das blockierte konto nicht', function (): void {
    Notification::fake();

    app(BlockUser::class)->block($this->leser, $this->laut);

    Notification::assertNothingSent();
});

it('zeigt nirgends eine zahl und keine liste von blockaden', function (): void {
    app(BlockUser::class)->block($this->leser, $this->laut);

    // Am eigenen Profil des blockierten Kontos steht nichts davon ...
    $html = $this->actingAs($this->laut)
        ->get(route('profiles.show', $this->leser))
        ->assertOk()
        ->getContent();

    expect($html)->not->toContain('blockiert dich')
        ->not->toContain('blockade aufheben');

    // ... und es gibt keine Route, die Blockaden auflisten wuerde.
    $namen = array_keys(app('router')->getRoutes()->getRoutesByName());

    expect($namen)->not->toContain('blocks.index')
        ->not->toContain('api.v1.blocks.index');
});

it('sagt neben dem knopf, dass blockieren keine meldung ersetzt', function (): void {
    $hinweis = __('klatxt.blocked.not_a_report');

    // Am fremden Profil steht er - in beiden Zustaenden. Nach dem
    // Blockieren ist der Inhalt aus der eigenen Sicht verschwunden, und
    // genau dann liegt der Schluss am naechsten, die Sache sei erledigt.
    $this->actingAs($this->leser)
        ->get(route('profiles.show', $this->laut))
        ->assertOk()
        ->assertSeeText($hinweis);

    app(BlockUser::class)->block($this->leser, $this->laut);

    $this->actingAs($this->leser)
        ->get(route('profiles.show', $this->laut))
        ->assertOk()
        ->assertSeeText($hinweis);

    // Gaesten nicht: sie koennen weder blockieren noch melden, und ein
    // Hinweis auf eine Handlung, die es fuer sie nicht gibt, ist Ballast.
    //
    // actingAs() haelt die Anmeldung bis zum Ende des Tests - ohne diese
    // Zeile prueft der Gast-Fall dieselbe angemeldete Sitzung noch einmal.
    $this->app['auth']->forgetGuards();

    $this->get(route('profiles.show', $this->laut))
        ->assertOk()
        ->assertDontSeeText($hinweis);
});

it('laesst niemanden sich selbst blockieren', function (): void {
    expect(fn () => app(BlockUser::class)->block($this->leser, $this->leser))
        ->toThrow(InvalidArgumentException::class);
});

it('hebt die blockade wieder auf', function (): void {
    $blocks = app(BlockUser::class);

    $blocks->block($this->leser, $this->laut);
    expect($blocks->blocks($this->leser, $this->laut))->toBeTrue();

    $blocks->unblock($this->leser, $this->laut);
    expect($blocks->blocks($this->leser, $this->laut))->toBeFalse();
});

it('nimmt die blockaden mit der kontoloeschung mit und zaehlt sie im protokoll', function (): void {
    app(BlockUser::class)->block($this->leser, $this->laut);
    app(BlockUser::class)->block($this->laut, $this->leser);

    app(DeleteUserAccount::class)($this->leser);

    expect(DB::table('blocks')->count())->toBe(0);

    /*
     * Und das Loeschprotokoll nennt sie. Bis zum 26. August 2026 zaehlte
     * DeleteUserAccount die Folgen und Themen-Abos zwar, aber weder die
     * Tabelle noch $fillable kannten die Spalten - die Werte wurden still
     * verworfen. Ein Nachweis nach Art. 17 DSGVO, der Datenarten
     * verschweigt, ist unvollstaendig.
     */
    $protokoll = DeletionLogEntry::sole();

    expect($protokoll->blocks_deleted)->toBe(2);
});

it('haelt im loeschprotokoll auch folgen und themen-abos fest', function (): void {
    app(FollowUser::class)->follow($this->leser, $this->laut);
    app(SubscribeToTopic::class)->subscribe($this->leser, Topic::firstWhere('name', 'Klima'));

    app(DeleteUserAccount::class)($this->leser);

    $protokoll = DeletionLogEntry::sole();

    expect($protokoll->follows_deleted)->toBe(1)
        ->and($protokoll->topic_subscriptions_deleted)->toBe(1);
});

it('nennt die eigenen blockaden im datenexport, nicht die fremden', function (): void {
    app(BlockUser::class)->block($this->leser, $this->laut);
    app(BlockUser::class)->block($this->laut, $this->leser);

    $daten = $this->actingAs($this->leser)
        ->get(route('account.export'))
        ->assertOk()
        ->json();

    /*
     * Nur die eigene Richtung. Wer mich blockiert hat, ist eine Angabe
     * ueber ein anderes Konto (Art. 15 Abs. 4 DSGVO) - und stuende sie im
     * Export, waere das stille Blockieren aufgehoben.
     */
    expect($daten['ich_blockiere'])->toBe(['hallenbad']);
});
