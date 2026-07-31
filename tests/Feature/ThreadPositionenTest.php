<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Thread;
use App\Models\User;
use App\Services\CommentService;
use App\Services\RatingService;
use App\Models\Rating;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThreadPositionenTest extends TestCase
{
    use RefreshDatabase;

    private function service(): CommentService
    {
        return app(CommentService::class);
    }

    public function test_positionen_werden_im_format_1_1_2_1_vergeben(): void
    {
        $user = User::factory()->create();
        $thread = Thread::factory()->for($user)->create();
        $service = $this->service();

        $erster = $service->create($thread, $user, 'Erster Beitrag.');
        $antwort = $service->create($thread, $user, 'Antwort darauf.', $erster);
        $zweiteAntwort = $service->create($thread, $user, 'Noch eine Antwort.', $erster);
        $tiefer = $service->create($thread, $user, 'Antwort auf die zweite.', $zweiteAntwort);

        $this->assertSame('1', $erster->position);
        $this->assertSame('1.1', $antwort->position);
        $this->assertSame('1.2', $zweiteAntwort->position);
        $this->assertSame('1.2.1', $tiefer->position);
    }

    public function test_geschwister_werden_fortlaufend_nummeriert(): void
    {
        $user = User::factory()->create();
        $thread = Thread::factory()->for($user)->create();
        $service = $this->service();

        $positionen = [];
        for ($i = 0; $i < 3; $i++) {
            $positionen[] = $service->create($thread, $user, "Beitrag {$i}.")->position;
        }

        $this->assertSame(['1', '2', '3'], $positionen);
    }

    public function test_tiefe_wird_mitgefuehrt(): void
    {
        $user = User::factory()->create();
        $thread = Thread::factory()->for($user)->create();
        $service = $this->service();

        $eins = $service->create($thread, $user, 'Ebene eins.');
        $zwei = $service->create($thread, $user, 'Ebene zwei.', $eins);

        $this->assertSame(1, $eins->depth);
        $this->assertSame(2, $zwei->depth);
    }

    public function test_kommentarzaehler_des_threads_waechst_mit(): void
    {
        $user = User::factory()->create();
        $thread = Thread::factory()->for($user)->create();

        $this->service()->create($thread, $user, 'Ein Beitrag.');
        $this->service()->create($thread, $user, 'Noch einer.');

        $this->assertSame(2, $thread->fresh()->comment_count);
    }

    public function test_antwort_auf_fremden_thread_wird_abgelehnt(): void
    {
        $user = User::factory()->create();
        $threadA = Thread::factory()->for($user)->create();
        $threadB = Thread::factory()->for($user)->create();

        $fremder = $this->service()->create($threadB, $user, 'Gehoert zu B.');

        $this->expectException(\InvalidArgumentException::class);
        $this->service()->create($threadA, $user, 'Passt nicht.', $fremder);
    }

    public function test_stimme_wechseln_und_zuruecknehmen(): void
    {
        $user = User::factory()->create();
        $thread = Thread::factory()->for($user)->create();
        $ratings = app(RatingService::class);

        $ratings->rate($user, $thread, Rating::AGREE);
        $this->assertSame(1, $thread->fresh()->agree_count);

        // Wechsel auf Widerspruch: die alte Stimme darf nicht bestehen bleiben.
        $ratings->rate($user, $thread, Rating::DISSENT);
        $thread->refresh();
        $this->assertSame(0, $thread->agree_count);
        $this->assertSame(1, $thread->dissent_count);

        // Dieselbe Richtung erneut nimmt die Stimme zurueck.
        $result = $ratings->rate($user, $thread, Rating::DISSENT);
        $thread->refresh();
        $this->assertNull($result);
        $this->assertSame(0, $thread->dissent_count);
    }

    public function test_eine_stimme_pro_person_und_beitrag(): void
    {
        $thread = Thread::factory()->for(User::factory())->create();
        $ratings = app(RatingService::class);

        $a = User::factory()->create();
        $b = User::factory()->create();

        $ratings->rate($a, $thread, Rating::AGREE);
        $ratings->rate($a, $thread, Rating::AGREE);  // hebt sich auf
        $ratings->rate($a, $thread, Rating::AGREE);  // wieder gesetzt
        $ratings->rate($b, $thread, Rating::DISSENT);

        $thread->refresh();
        $this->assertSame(1, $thread->agree_count);
        $this->assertSame(1, $thread->dissent_count);
        $this->assertSame(2, $thread->ratings()->count());
    }
}
