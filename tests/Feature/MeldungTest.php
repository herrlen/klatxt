<?php

declare(strict_types=1);

use App\Models\Comment;
use App\Models\ModerationLogEntry;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ReportReceived;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Meldeverfahren nach Art. 16 DSA.
 *
 * Die Pflicht trifft jeden Hostingdiensteanbieter, auch eine Plattform mit
 * einer einzigen betreibenden Person. Was hier abgesichert ist: melden geht
 * ohne Konto, eine Begruendung ist Pflicht, der Eingang wird protokolliert
 * und - sofern eine Adresse vorliegt - bestaetigt.
 *
 * Zur Vorgeschichte: das Formular war vom 8. bis zum 26. August 2026
 * ausgebaut, Meldungen liefen in dieser Zeit ausschliesslich ueber die
 * Kontaktadresse. Es ist zurueck, weil die API einen Meldeendpunkt hat und
 * Web und App dasselbe koennen muessen - eine Funktion, die es nur in der
 * App gibt, ist die zweite Wahrheit, die A9 ausschliesst.
 *
 * Der Mailweg bleibt daneben bestehen und ist weiterhin abgesichert: die
 * Kontaktseite muss sagen, was eine Meldung enthalten muss, sonst kommen
 * Meldungen an, die sich nicht bearbeiten lassen.
 */
/**
 * @param  array<string, string>  $ueberschreiben
 * @return array<string, string>
 */
function meldedaten(array $ueberschreiben = []): array
{
    return array_merge([
        'category' => Report::CATEGORY_HARASSMENT,
        'reason' => 'in dieser antwort steht eine konkrete drohung gegen eine namentlich genannte person.',
    ], $ueberschreiben);
}

it('nimmt eine meldung ohne konto entgegen und bestaetigt sie mit vorgangsnummer', function (): void {
    Notification::fake();

    $post = Post::factory()->create();

    $this->post(route('reports.store', ['art' => 'beitrag', 'id' => $post->id]), meldedaten([
        'reporter_email' => 'melderin@example.org',
    ]))->assertRedirect(route('posts.show', ['post' => $post->slug]));

    $report = Report::sole();

    expect($report->reference)->toStartWith('M-')
        ->and($report->status)->toBe(Report::STATUS_OPEN)
        ->and($report->reporter_id)->toBeNull()
        ->and($report->reporter_email)->toBe('melderin@example.org')
        ->and($report->reportable_id)->toBe($post->id);

    Notification::assertSentOnDemand(ReportReceived::class);
});

it('haelt den eingang im protokoll fest', function (): void {
    Notification::fake();

    $post = Post::factory()->create();

    $this->post(route('reports.store', ['art' => 'beitrag', 'id' => $post->id]), meldedaten());

    $eintrag = ModerationLogEntry::sole();

    expect($eintrag->action)->toBe(ModerationLogEntry::ACTION_REPORT_RECEIVED)
        ->and($eintrag->subject_id)->toBe(Report::sole()->id)
        ->and($eintrag->payload['anonymous'])->toBeTrue();
});

it('verlangt eine begruendung, statt eine leere meldung anzunehmen', function (): void {
    Notification::fake();

    $post = Post::factory()->create();

    $this->from(route('reports.create', ['art' => 'beitrag', 'id' => $post->id]))
        ->post(route('reports.store', ['art' => 'beitrag', 'id' => $post->id]), meldedaten(['reason' => 'nein']))
        ->assertSessionHasErrors('reason');

    expect(Report::count())->toBe(0);
    Notification::assertNothingSent();
});

it('schickt ohne adresse keine mail und nimmt die meldung trotzdem an', function (): void {
    Notification::fake();

    $post = Post::factory()->create();

    $this->post(route('reports.store', ['art' => 'beitrag', 'id' => $post->id]), meldedaten());

    expect(Report::count())->toBe(1)
        ->and(Report::sole()->contactAddress())->toBeNull();

    Notification::assertNothingSent();
});

it('nimmt beim angemeldeten konto dessen adresse und weist ein zweites feld ab', function (): void {
    Notification::fake();

    $konto = User::factory()->create(['email' => 'konto@example.org']);
    $post = Post::factory()->create();

    $this->actingAs($konto)
        ->from(route('reports.create', ['art' => 'beitrag', 'id' => $post->id]))
        ->post(route('reports.store', ['art' => 'beitrag', 'id' => $post->id]), meldedaten([
            'reporter_email' => 'fremde@example.org',
        ]))
        ->assertSessionHasErrors('reporter_email');

    expect(Report::count())->toBe(0);

    $this->actingAs($konto)
        ->post(route('reports.store', ['art' => 'beitrag', 'id' => $post->id]), meldedaten());

    $report = Report::sole();

    expect($report->reporter_id)->toBe($konto->id)
        ->and($report->reporter_email)->toBeNull()
        ->and($report->contactAddress())->toBe('konto@example.org');
});

it('legt die adresse einer meldung ohne konto verschluesselt ab', function (): void {
    Notification::fake();

    $post = Post::factory()->create();

    $this->post(route('reports.store', ['art' => 'beitrag', 'id' => $post->id]), meldedaten([
        'reporter_email' => 'melderin@example.org',
    ]));

    $roh = DB::table('reports')->where('id', Report::sole()->id)->value('reporter_email');

    expect($roh)->not->toContain('melderin@example.org');
});

it('meldet auch eine antwort', function (): void {
    Notification::fake();

    $comment = Comment::factory()->create();

    $this->post(route('reports.store', ['art' => 'antwort', 'id' => $comment->id]), meldedaten())
        ->assertRedirect(route('posts.show', ['post' => $comment->post->slug]));

    expect(Report::sole()->reportable_type)->toBe($comment->getMorphClass());
});

it('bietet keinen weg, einen entwurf zu melden', function (): void {
    $entwurf = Post::factory()->draft()->create();

    $this->get(route('reports.create', ['art' => 'beitrag', 'id' => $entwurf->id]))
        ->assertNotFound();

    $this->post(route('reports.store', ['art' => 'beitrag', 'id' => $entwurf->id]), meldedaten())
        ->assertNotFound();
});

it('nimmt keine erfundene inhaltsart entgegen', function (): void {
    $this->get(route('reports.create', ['art' => 'beitrag', 'id' => 999999]))
        ->assertNotFound();

    $this->get('/melden/konto/1')->assertNotFound();
});

it('zeigt den meldeweg an beitrag und antwort, auch ohne konto', function (): void {
    $comment = Comment::factory()->create();

    $this->get(route('posts.show', ['post' => $comment->post->slug]))
        ->assertOk()
        ->assertSee(route('reports.create', ['art' => 'beitrag', 'id' => $comment->post_id]))
        ->assertSee(route('reports.create', ['art' => 'antwort', 'id' => $comment->id]));
});

it('trennt melden von widersprechen, statt beides zu vermischen', function (): void {
    $post = Post::factory()->create();

    // Der Satz ist keine Verzierung: auf einer Plattform, deren Kernfunktion
    // Widerspruch heisst, ist genau diese Verwechslung der Normalfall.
    $this->get(route('reports.create', ['art' => 'beitrag', 'id' => $post->id]))
        ->assertOk()
        ->assertSee(__('klatxt.report.intro'));
});

it('begrenzt die anzahl der meldungen pro stunde', function (): void {
    Notification::fake();

    $post = Post::factory()->create();
    $grenze = (int) config('klatxt.reporting.per_hour');

    for ($i = 0; $i < $grenze; $i++) {
        $this->post(route('reports.store', ['art' => 'beitrag', 'id' => $post->id]), meldedaten())
            ->assertRedirect();
    }

    $this->post(route('reports.store', ['art' => 'beitrag', 'id' => $post->id]), meldedaten())
        ->assertStatus(429);
});

it('haelt den rechten platz in der knopfreihe fuer das antworten frei', function (): void {
    /*
     * Der rechte Platz ist auf dem Telefon der Daumenweg der Haltehand -
     * .actions > .action:last-child traegt dafuer margin-left: auto. Er
     * gehoert der Handlung, die man staendig braucht, nicht der seltensten.
     *
     * Der Test steht hier, weil genau das beim Einbau des Meldeknopfes
     * schon einmal gekippt ist: "melden" kam ans Ende der Reihe und hat
     * "antworten" aus dem rechten Platz verdraengt.
     */
    $konto = User::factory()->create();
    $comment = Comment::factory()->create();

    $this->actingAs($konto)
        ->get(route('posts.show', ['post' => $comment->post->slug]))
        ->assertOk()
        ->assertSeeInOrder([
            route('reports.create', ['art' => 'beitrag', 'id' => $comment->post_id]),
            route('comments.create', $comment->post),
        ])
        ->assertSeeInOrder([
            route('reports.create', ['art' => 'antwort', 'id' => $comment->id]),
            route('comments.create', ['post' => $comment->post, 'parent' => $comment]),
        ]);
});

it('nennt auf der kontaktseite weiterhin, was eine meldung per mail enthalten muss', function (): void {
    /*
     * Art. 16 Abs. 2 DSA: eine Meldung muss hinreichend genau und
     * ausreichend begruendet sein. Das Formular fragt danach; die Mail
     * kann es nicht, also muss die Kontaktseite es sagen.
     *
     * Der Test bleibt, obwohl es das Formular wieder gibt: der Mailweg ist
     * nicht abgeschafft, sondern der zweite Weg - und wer ihn nimmt,
     * bekommt keine Feldbeschriftung, die ihn fuehrt.
     */
    $html = $this->get(route('legal.kontakt'))->assertOk()->getContent();

    expect($html)->toContain('art. 16')
        ->toContain('adresse des beitrags')
        ->toContain('begründung');
});

it('beschreibt in den nutzungsbedingungen beide wege, die es wirklich gibt', function (): void {
    $html = $this->get(route('legal.terms'))->assertOk()->getContent();

    expect($html)->toContain('art. 16')
        ->toContain('art. 17')
        // Das Formular ...
        ->toContain('melden')
        // ... und die Adresse daneben.
        ->toContain('kontakt');
});

it('wiederholt im formular keinen wortlaut, den die moderation genommen hat', function (): void {
    /*
     * Das Meldeformular zeigt den gemeldeten Auszug, damit niemand
     * versehentlich das Falsche meldet. Genau das macht es zur zweiten
     * Leseansicht - und damit zu einem Weg, entfernten Text weiterhin
     * abzurufen.
     *
     * Der Fall war real: bis zum 26. August 2026 prüfte resolve() nur auf
     * Entwürfe. Ein von der Moderation entfernter Beitrag und eine
     * entfernte Antwort waren über /melden/... im Wortlaut zu lesen, ohne
     * Konto.
     */
    $post = Post::factory()->create(['body' => 'der entfernte wortlaut steht hier.']);
    $comment = Comment::factory()->for($post)->create(['body' => 'diese antwort wurde genommen.']);

    $comment->forceFill(['removed_at' => now()])->save();

    $this->get(route('reports.create', ['art' => 'antwort', 'id' => $comment->id]))
        ->assertNotFound();

    $post->forceFill(['removed_at' => now()])->save();

    $this->get(route('reports.create', ['art' => 'beitrag', 'id' => $post->id]))
        ->assertNotFound();
});

it('meldet nichts, was zurueckgezogen wurde oder an einem entwurf haengt', function (): void {
    $zurueckgezogen = Post::factory()->create(['title' => 'Ein zurueckgezogener Beitrag']);
    $zurueckgezogen->forceFill(['withdrawn_at' => now()])->save();

    $this->get(route('reports.create', ['art' => 'beitrag', 'id' => $zurueckgezogen->id]))
        ->assertNotFound();

    /*
     * Eine Antwort unter einem Entwurf lieferte vorher einen 500er - der
     * Auszug stand trotzdem im Fehlerdokument. Ein Fehlerpfad ohne
     * sichtbare Rueckmeldung ist ausserdem der Fall, den E2 ausschliesst.
     */
    $entwurf = Post::factory()->draft()->create();
    $daran = Comment::factory()->for($entwurf)->create(['body' => 'haengt an einem entwurf.']);

    $this->get(route('reports.create', ['art' => 'antwort', 'id' => $daran->id]))
        ->assertNotFound();

    $this->post(route('reports.store', ['art' => 'antwort', 'id' => $daran->id]), meldedaten())
        ->assertNotFound();
});
