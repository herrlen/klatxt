<?php

declare(strict_types=1);

use App\Models\Comment;
use App\Models\GoneSlug;
use App\Models\Post;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;

/*
 * Der Altbestand an Notizen.
 *
 * Seit dem 16. August 2026 nimmt eine Moderationsentscheidung den Beitrag
 * sofort ganz mit. Was davor entfernt wurde, steht weiter als Notiz in der
 * Datenbank. Dieser Befehl holt das nach - und zwar nur, wenn ihn jemand
 * tippt: eine unumkehrbare Loeschung gehoert nicht in einen geplanten
 * Auftrag und nicht in eine Migration, die beim naechsten Deployment von
 * selbst liefe.
 */

function notiz(int $antworten = 0): Post
{
    $post = Post::factory()->create();

    for ($i = 0; $i < $antworten; $i++) {
        Comment::factory()->for($post)->create();
    }

    $post->forceFill([
        'removed_at' => Carbon::now()->subDays(3),
        'comment_count' => $antworten,
    ])->save();

    return $post;
}

it('loescht eine notiz endgueltig, samt antworten', function (): void {
    $post = notiz(antworten: 2);

    $this->artisan('klatxt:notizen-raeumen', ['--force' => true])->assertSuccessful();

    expect(Post::query()->whereKey($post->id)->exists())->toBeFalse()
        ->and(Comment::query()->where('post_id', $post->id)->exists())->toBeFalse();
});

it('hinterlaesst die adresse als 410', function (): void {
    $post = notiz();
    $slug = $post->slug;

    $this->artisan('klatxt:notizen-raeumen', ['--force' => true])->assertSuccessful();

    expect(GoneSlug::query()->where('slug', $slug)->exists())->toBeTrue();

    $this->get('/'.$slug)->assertStatus(410);
});

it('laesst zurueckgezogene beitraege in ruhe', function (): void {
    // Die Grenze: dort haengen Antworten anderer Konten daran, und deshalb
    // bleibt der Strang stehen.
    $zurueckgezogen = Post::factory()->create();
    $zurueckgezogen->forceFill(['withdrawn_at' => Carbon::now()])->save();

    $this->artisan('klatxt:notizen-raeumen', ['--force' => true])->assertSuccessful();

    expect(Post::query()->whereKey($zurueckgezogen->id)->exists())->toBeTrue();
});

it('laesst unversehrte beitraege in ruhe', function (): void {
    $normal = Post::factory()->create();

    $this->artisan('klatxt:notizen-raeumen', ['--force' => true])->assertSuccessful();

    expect(Post::query()->whereKey($normal->id)->exists())->toBeTrue();
});

it('aendert im trockenlauf nichts', function (): void {
    $post = notiz();

    $this->artisan('klatxt:notizen-raeumen', ['--trocken' => true])
        ->expectsOutputToContain($post->slug)
        ->assertSuccessful();

    expect(Post::query()->whereKey($post->id)->exists())->toBeTrue()
        ->and(GoneSlug::query()->count())->toBe(0);
});

it('sagt es, wenn es nichts zu raeumen gibt', function (): void {
    Post::factory()->create();

    $this->artisan('klatxt:notizen-raeumen', ['--force' => true])
        ->expectsOutputToContain('nichts zu raeumen.')
        ->assertSuccessful();
});

it('laeuft ausdruecklich nicht von selbst', function (): void {
    // Der Punkt der ganzen Sache: kein geplanter Auftrag. Ein Deployment
    // soll keine Inhalte loeschen, an die in dem Moment niemand denkt.
    $eingeplant = collect(app(Schedule::class)->events())
        ->contains(fn ($event): bool => str_contains((string) $event->command, 'klatxt:notizen-raeumen'));

    expect($eingeplant)->toBeFalse();
});
