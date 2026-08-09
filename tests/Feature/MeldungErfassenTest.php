<?php

declare(strict_types=1);

use App\Models\Comment;
use App\Models\ModerationLogEntry;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ReportReceived;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * Eine per Mail eingegangene Meldung ins Verfahren eintragen.
 *
 * Ohne diesen Weg waere die Moderationswarteschlange seit dem Wegfall des
 * Formulars von aussen unerreichbar: die Mail laege im Postfach, das
 * Protokoll wuesste nichts davon, und die Entscheidung nach Art. 17 haette
 * nichts, woran sie haengt.
 */
it('legt aus einer mail einen vorgang an und bestaetigt ihn', function (): void {
    Notification::fake();

    $post = Post::factory()->create();

    $this->artisan('klatxt:meldung', [
        '--url' => 'https://klatxt.de/'.$post->slug,
        '--kategorie' => Report::CATEGORY_HARASSMENT,
        '--grund' => 'in diesem beitrag steht eine konkrete drohung gegen eine namentlich genannte person.',
        '--mail' => 'melderin@example.org',
    ])->assertSuccessful();

    $report = Report::sole();

    expect($report->reference)->toStartWith('M-');
    expect($report->status)->toBe(Report::STATUS_OPEN);
    expect($report->reportable_id)->toBe($post->id);
    expect($report->reporter_email)->toBe('melderin@example.org');

    // Eine Mail ist nicht angemeldet - auch dann nicht, wenn die Adresse zu
    // einem Konto gehoert.
    expect($report->reporter_id)->toBeNull();

    Notification::assertSentOnDemand(ReportReceived::class);
});

it('haelt im protokoll fest, dass die meldung per mail kam', function (): void {
    Notification::fake();

    $post = Post::factory()->create();
    $mod = User::factory()->create(['pseudonym' => 'len', 'moderator_since' => Carbon::now()]);

    $this->artisan('klatxt:meldung', [
        '--url' => 'https://klatxt.de/'.$post->slug,
        '--kategorie' => Report::CATEGORY_ILLEGAL_CONTENT,
        '--grund' => 'in diesem beitrag steht eine konkrete drohung gegen eine namentlich genannte person.',
        '--erfasser' => 'len',
    ])->assertSuccessful();

    $eintrag = ModerationLogEntry::sole();

    // Eine von Hand uebertragene Meldung ist etwas anderes als eine, die
    // ein Formular selbst erzeugt hat. Im Streitfall muss sich das
    // unterscheiden lassen.
    expect($eintrag->payload['channel'])->toBe('email');
    expect($eintrag->payload['erfasst_von'])->toBe('len');
    expect($eintrag->actor_id)->toBe($mod->id);
});

it('findet eine gemeldete antwort ueber das fragment', function (): void {
    Notification::fake();

    $comment = Comment::factory()->create();

    $this->artisan('klatxt:meldung', [
        '--url' => 'https://klatxt.de/'.$comment->post->slug.'#k'.$comment->id,
        '--kategorie' => Report::CATEGORY_HATE_SPEECH,
        '--grund' => 'in dieser antwort steht eine konkrete drohung gegen eine namentlich genannte person.',
    ])->assertSuccessful();

    expect(Report::sole()->reportable_type)->toBe($comment->getMorphClass());
    expect(Report::sole()->reportable_id)->toBe($comment->id);
});

it('nimmt ohne adresse an und sagt, dass es keine rueckmeldung gibt', function (): void {
    Notification::fake();

    $post = Post::factory()->create();

    $this->artisan('klatxt:meldung', [
        '--url' => 'https://klatxt.de/'.$post->slug,
        '--kategorie' => Report::CATEGORY_OTHER,
        '--grund' => 'in diesem beitrag steht eine konkrete drohung gegen eine namentlich genannte person.',
    ])
        ->expectsOutputToContain('Ohne Adresse')
        ->assertSuccessful();

    expect(Report::count())->toBe(1);
    Notification::assertNothingSent();
});

it('erzwingt dieselbe mindestbegruendung wie das fruehere formular', function (): void {
    Notification::fake();

    $post = Post::factory()->create();

    $this->artisan('klatxt:meldung', [
        '--url' => 'https://klatxt.de/'.$post->slug,
        '--kategorie' => Report::CATEGORY_OTHER,
        '--grund' => 'geht gar nicht',
    ])->assertFailed();

    // Eine Meldung, die per Mail schlampiger sein darf als eine ueber ein
    // Formular, waeren zwei Verfahren und nicht eines.
    expect(Report::count())->toBe(0);
    expect(ModerationLogEntry::count())->toBe(0);
});

it('weist eine fundstelle ab, die es nicht gibt', function (): void {
    Notification::fake();

    $this->artisan('klatxt:meldung', [
        '--url' => 'https://klatxt.de/gibt-es-nicht',
        '--kategorie' => Report::CATEGORY_OTHER,
        '--grund' => 'in diesem beitrag steht eine konkrete drohung gegen eine namentlich genannte person.',
    ])->assertFailed();

    $this->artisan('klatxt:meldung', [
        '--url' => 'https://klatxt.de/egal#k999999',
        '--kategorie' => Report::CATEGORY_OTHER,
        '--grund' => 'in dieser antwort steht eine konkrete drohung gegen eine namentlich genannte person.',
    ])->assertFailed();

    expect(Report::count())->toBe(0);
});

it('weist eine unbekannte kategorie und ein unbekanntes erfasser-konto ab', function (): void {
    Notification::fake();

    $post = Post::factory()->create();
    $grund = 'in diesem beitrag steht eine konkrete drohung gegen eine namentlich genannte person.';

    $this->artisan('klatxt:meldung', [
        '--url' => 'https://klatxt.de/'.$post->slug,
        '--kategorie' => 'gefaellt-mir-nicht',
        '--grund' => $grund,
    ])->assertFailed();

    $this->artisan('klatxt:meldung', [
        '--url' => 'https://klatxt.de/'.$post->slug,
        '--kategorie' => Report::CATEGORY_OTHER,
        '--grund' => $grund,
        '--erfasser' => 'gibtesnicht',
    ])->assertFailed();

    expect(Report::count())->toBe(0);
});
