<?php

declare(strict_types=1);

use App\Actions\SuspendUser;
use App\Models\Comment;
use App\Models\ModerationLogEntry;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Notifications\AccountSuspended;
use App\Notifications\ContentRemoved;
use App\Notifications\ReportDecided;
use App\Services\ModerationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Das Moderations-Backend und die begruendete Entscheidung nach Art. 17 DSA.
 *
 * Der Kern ist nicht die Ansicht, sondern dass eine Entscheidung nie halb
 * passiert: Status, Wirkung auf den Inhalt, Protokolleintrag und Mitteilung
 * gehoeren zusammen.
 */
function moderator(): User
{
    return User::factory()->create(['moderator_since' => Carbon::now()]);
}

/**
 * @param  array<string, mixed>  $ueberschreiben
 */
function meldung(?Post $post = null, array $ueberschreiben = []): Report
{
    $post ??= Post::factory()->create();

    return Report::create(array_merge([
        'reference' => 'M-'.fake()->unique()->bothify('????####'),
        'reportable_type' => $post->getMorphClass(),
        'reportable_id' => $post->id,
        'category' => Report::CATEGORY_HARASSMENT,
        'reason' => 'in diesem beitrag steht eine konkrete drohung gegen eine namentlich genannte person.',
        'status' => Report::STATUS_OPEN,
    ], $ueberschreiben));
}

it('laesst niemanden ohne moderationsrecht in die warteschlange', function (): void {
    $this->get(route('moderation.index'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())
        ->get(route('moderation.index'))
        ->assertForbidden();
});

it('zeigt der moderation die offenen meldungen', function (): void {
    $report = meldung();

    $this->actingAs(moderator())
        ->get(route('moderation.index'))
        ->assertOk()
        ->assertSee($report->reference);
});

it('zeigt den gemeldeten text im wortlaut, nicht gekuerzt', function (): void {
    $post = Post::factory()->create();
    $report = meldung($post);

    $this->actingAs(moderator())
        ->get(route('moderation.show', $report))
        ->assertOk()
        ->assertSee($post->title)
        ->assertSee($report->reason);
});

it('entfernt den inhalt und unterrichtet beide seiten', function (): void {
    Notification::fake();

    $autor = User::factory()->create();
    $post = Post::factory()->for($autor)->create();
    $report = meldung($post, ['reporter_email' => 'melderin@example.org']);
    $mod = moderator();

    $this->actingAs($mod)
        ->post(route('moderation.decide', $report), [
            'entscheidung' => 'entfernen',
            'begruendung' => 'die aussage ist eine strafbare drohung nach § 241 stgb.',
        ])
        ->assertRedirect(route('moderation.index'));

    $report->refresh();

    expect($report->status)->toBe(Report::STATUS_UPHELD)
        ->and($report->decided_by)->toBe($mod->id)
        ->and($report->decision_reason)->toContain('§ 241');

    // Seit dem 16. August 2026 bleibt kein Datensatz zurueck, auf dem ein
    // removed_at stehen koennte: der Beitrag ist weg.
    expect(Post::query()->whereKey($post->id)->exists())->toBeFalse();

    // Art. 17 DSA: die meldende Person UND das betroffene Konto. Das Konto
    // wird unterrichtet, obwohl der Beitrag nicht mehr existiert - die
    // Mitteilung haengt an der Entscheidung, nicht am Inhalt.
    Notification::assertSentOnDemand(ReportDecided::class);
    Notification::assertSentTo($autor, ContentRemoved::class);
});

it('weist eine meldung ab, ohne den autor zu behelligen', function (): void {
    Notification::fake();

    $autor = User::factory()->create();
    $post = Post::factory()->for($autor)->create();
    $report = meldung($post, ['reporter_email' => 'melderin@example.org']);

    $this->actingAs(moderator())
        ->post(route('moderation.decide', $report), [
            'entscheidung' => 'abweisen',
            'begruendung' => 'der text zitiert die aussage, er stellt sie nicht auf.',
        ]);

    expect($report->refresh()->status)->toBe(Report::STATUS_REJECTED)
        ->and($post->refresh()->isRemoved())->toBeFalse();

    Notification::assertSentOnDemand(ReportDecided::class);

    // Eine abgewiesene Meldung ist keine Beschraenkung. Eine Mail darueber
    // wuerde nur mitteilen, dass jemand gemeldet hat.
    Notification::assertNotSentTo($autor, ContentRemoved::class);
});

it('nimmt keine entscheidung ohne begruendung an', function (): void {
    Notification::fake();

    $report = meldung();

    $this->actingAs(moderator())
        ->from(route('moderation.show', $report))
        ->post(route('moderation.decide', $report), [
            'entscheidung' => 'entfernen',
            'begruendung' => 'nein',
        ])
        ->assertSessionHasErrors('begruendung');

    expect($report->refresh()->status)->toBe(Report::STATUS_OPEN);
    Notification::assertNothingSent();
});

it('haelt entscheidung und wortlaut im protokoll fest', function (): void {
    Notification::fake();

    $post = Post::factory()->create(['title' => 'die strittige these']);
    $report = meldung($post);

    $this->actingAs(moderator())->post(route('moderation.decide', $report), [
        'entscheidung' => 'entfernen',
        'begruendung' => 'die aussage ist eine strafbare drohung nach § 241 stgb.',
    ]);

    $eintrag = ModerationLogEntry::query()
        ->where('action', ModerationLogEntry::ACTION_CONTENT_REMOVED)
        ->sole();

    expect($eintrag->payload['reference'])->toBe($report->reference)
        ->and($eintrag->payload['decision_reason'])->toContain('§ 241')
        // Der Wortlaut wandert mit: der Text im Datensatz kann sich spaeter
        // aendern, und bei einem geloeschten Konto ist er ganz weg.
        ->and($eintrag->payload['wortlaut'])->toContain('die strittige these');
});

it('entscheidet nicht zweimal ueber denselben vorgang', function (): void {
    Notification::fake();

    $report = meldung();
    $mod = moderator();

    $this->actingAs($mod)->post(route('moderation.decide', $report), [
        'entscheidung' => 'abweisen',
        'begruendung' => 'der text zitiert die aussage, er stellt sie nicht auf.',
    ]);

    $this->actingAs($mod)->post(route('moderation.decide', $report), [
        'entscheidung' => 'entfernen',
        'begruendung' => 'jetzt doch entfernen, ohne dass es jemand merkt.',
    ])->assertRedirect(route('moderation.show', $report));

    expect($report->refresh()->status)->toBe(Report::STATUS_REJECTED)
        ->and($report->decision_reason)->toContain('zitiert');
});

it('wirft im dienst, statt eine zweite entscheidung still zu schlucken', function (): void {
    Notification::fake();

    $report = meldung();
    $mod = moderator();
    $dienst = app(ModerationService::class);

    $dienst->reject($report, $mod, 'der text zitiert die aussage, er stellt sie nicht auf.');

    expect(fn () => $dienst->uphold($report, $mod, 'zweite entscheidung zum selben vorgang.'))
        ->toThrow(InvalidArgumentException::class);
});

it('nimmt einen entfernten beitrag aus liste, suche und sitemap', function (): void {
    Notification::fake();

    $post = Post::factory()->create(['title' => 'unauffindbar nach der entfernung']);
    Comment::factory()->for($post)->create();
    $report = meldung($post);

    $this->get('/')->assertSee($post->title);

    $this->actingAs(moderator())->post(route('moderation.decide', $report), [
        'entscheidung' => 'entfernen',
        'begruendung' => 'die aussage ist eine strafbare drohung nach § 241 stgb.',
    ]);

    $this->get('/')->assertDontSee($post->title);
    $this->get(route('search', ['q' => 'unauffindbar']))->assertDontSee($post->title);

    $xml = $this->get(route('sitemap.part', ['teil' => 'beitraege-1']))->getContent();
    expect($xml)->not->toContain($post->canonicalUrl());
});

it('nimmt den ganzen strang mit und liefert danach 410', function (): void {
    // Bis zum 16. August 2026 blieb hier eine Notiz stehen und der Strang
    // mit ihr. Das hiess, dass ein wegen Rechtswidrigkeit entfernter Text
    // unbefristet in der Datenbank lag - und die Antworten darunter bauten
    // weiter auf ihm auf. Der Grund, aus dem der Beitrag geht, gilt auch
    // fuer die Diskussion, die auf ihm steht.
    Notification::fake();

    $post = Post::factory()->create(['body' => 'der entfernte wortlaut steht hier.']);
    $comment = Comment::factory()->for($post)->create(['body' => 'diese antwort haengt daran.']);
    $report = meldung($post);

    $this->actingAs(moderator())->post(route('moderation.decide', $report), [
        'entscheidung' => 'entfernen',
        'begruendung' => 'die aussage ist eine strafbare drohung nach § 241 stgb.',
    ]);

    $this->get(route('posts.show', ['post' => $post->slug]))->assertStatus(410);

    expect(Post::query()->whereKey($post->id)->exists())->toBeFalse()
        ->and(Comment::query()->whereKey($comment->id)->exists())->toBeFalse();
});

it('ersetzt eine entfernte antwort durch eine notiz', function (): void {
    Notification::fake();

    $comment = Comment::factory()->create(['body' => 'der entfernte kommentartext.']);
    $report = meldung(null, [
        'reportable_type' => $comment->getMorphClass(),
        'reportable_id' => $comment->id,
    ]);

    $this->actingAs(moderator())->post(route('moderation.decide', $report), [
        'entscheidung' => 'entfernen',
        'begruendung' => 'die aussage ist eine beleidigung nach § 185 stgb.',
    ]);

    $this->get(route('posts.show', ['post' => $comment->post->slug]))
        ->assertOk()
        ->assertDontSee('der entfernte kommentartext.')
        ->assertSee(__('klatxt.removed.comment'));
});

it('nimmt auf entfernte inhalte weder stimmen noch antworten an', function (): void {
    Notification::fake();

    $konto = User::factory()->create();
    $post = Post::factory()->create();
    $report = meldung($post);

    $this->actingAs(moderator())->post(route('moderation.decide', $report), [
        'entscheidung' => 'entfernen',
        'begruendung' => 'die aussage ist eine strafbare drohung nach § 241 stgb.',
    ]);

    $this->actingAs($konto)
        ->post(route('votes.post', $post), ['richtung' => 'like'])
        ->assertNotFound();

    $this->actingAs($konto)
        ->get(route('comments.create', $post))
        ->assertNotFound();
});

it('vergibt und entzieht das moderationsrecht ueber das kommando', function (): void {
    $konto = User::factory()->create(['pseudonym' => 'nordwand']);

    $this->artisan('klatxt:moderator', ['pseudonym' => 'nordwand'])->assertSuccessful();
    expect($konto->refresh()->isModerator())->toBeTrue();

    $this->artisan('klatxt:moderator', ['pseudonym' => 'nordwand', '--entziehen' => true])
        ->assertSuccessful();
    expect($konto->refresh()->isModerator())->toBeFalse();

    // Kein stiller Abbruch bei einem Pseudonym, das es nicht gibt.
    $this->artisan('klatxt:moderator', ['pseudonym' => 'gibtesnicht'])->assertFailed();
});

it('sperrt ein konto mit begruendung und unterrichtet es', function (): void {
    Notification::fake();

    $autor = User::factory()->create();
    $post = Post::factory()->for($autor)->create();
    $report = meldung($post);

    $this->actingAs(moderator())
        ->post(route('moderation.suspend', $report), [
            'begruendung' => 'wiederholte beleidigungen trotz vorheriger verwarnung.',
            'tage' => 7,
        ])
        ->assertRedirect(route('moderation.show', $report));

    $autor->refresh();

    expect($autor->isSuspended())->toBeTrue();
    expect($autor->suspension_reason)->toContain('wiederholte beleidigungen');
    expect($autor->suspendedUntil())->not->toBeNull();

    Notification::assertSentTo($autor, AccountSuspended::class);
});

it('nimmt einem gesperrten konto das schreiben, nicht den zugang', function (): void {
    Notification::fake();

    $autor = User::factory()->create();
    app(SuspendUser::class)->suspend($autor, moderator(), 'wiederholte beleidigungen trotz verwarnung.', 7);

    // Kein stiller 403: der Weg führt auf die Seite mit Grund und Dauer.
    $this->actingAs($autor)->get(route('posts.create'))->assertRedirect(route('suspended'));
    $this->actingAs($autor)->get(route('suspended'))
        ->assertOk()
        ->assertSee('wiederholte beleidigungen');

    // Lesen, die eigenen Daten und das Melden bleiben offen - eine Sperre,
    // die davon etwas nimmt, wäre keine Moderationsmaßnahme mehr.
    $post = Post::factory()->create();

    $this->actingAs($autor)->get('/')->assertOk();
    $this->actingAs($autor)->get(route('account.show'))->assertOk();
    $this->actingAs($autor)->get(route('account.export'))->assertOk();
    $this->actingAs($autor)->get(route('account.delete'))->assertOk();
    // Melden lief bis zum 8. August 2026 ueber ein Formular. Es gibt jetzt
    // keins mehr - Meldungen kommen per Mail an die Kontaktstelle, und die
    // steht jedem offen, gesperrt oder nicht.
    $this->actingAs($autor)->get(route('legal.kontakt'))->assertOk();
});

it('laesst eine befristete sperre von selbst enden', function (): void {
    Notification::fake();

    $autor = User::factory()->create();
    app(SuspendUser::class)->suspend($autor, moderator(), 'wiederholte beleidigungen trotz verwarnung.', 1);

    expect($autor->refresh()->isSuspended())->toBeTrue();

    $this->travel(2)->days();

    // Die Spur bleibt stehen: suspended_at wird nicht aufgeräumt.
    expect($autor->refresh()->isSuspended())->toBeFalse();
    expect($autor->suspended_at)->not->toBeNull();

    $this->actingAs($autor)->get(route('posts.create'))->assertOk();
});

it('sperrt kein moderierendes konto', function (): void {
    $mod = moderator();

    expect(fn () => app(SuspendUser::class)->suspend($mod, moderator(), 'irgendein grund, der lang genug ist.', 7))
        ->toThrow(InvalidArgumentException::class);
});

it('haelt sperre und aufhebung im protokoll fest', function (): void {
    Notification::fake();

    $autor = User::factory()->create();
    $mod = moderator();
    $sperren = app(SuspendUser::class);

    $sperren->suspend($autor, $mod, 'wiederholte beleidigungen trotz verwarnung.', 7);
    $sperren->lift($autor->refresh(), $mod);

    $aktionen = ModerationLogEntry::query()->pluck('action')->all();

    expect($aktionen)->toContain(SuspendUser::ACTION_SUSPENDED)
        ->and($aktionen)->toContain(SuspendUser::ACTION_LIFTED);

    expect($autor->refresh()->isSuspended())->toBeFalse();
});

it('haelt die interne notiz aus mails und datenexport heraus', function (): void {
    $report = meldung();

    $this->actingAs(moderator())
        ->post(route('moderation.note', $report), ['notiz' => 'derselbe text wurde schon dreimal gemeldet.'])
        ->assertRedirect(route('moderation.show', $report));

    $report->refresh();

    expect($report->moderator_note)->toBe('derselbe text wurde schon dreimal gemeldet.');

    // Verschlüsselt in der Datenbank und aus jeder Serialisierung heraus.
    $roh = DB::table('reports')->where('id', $report->id)->value('moderator_note');

    expect($roh)->not->toContain('dreimal gemeldet')
        ->and($report->toArray())->not->toHaveKey('moderator_note');
});
