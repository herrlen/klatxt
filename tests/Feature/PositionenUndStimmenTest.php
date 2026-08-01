<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use App\Models\Vote;
use App\Services\CommentService;
use App\Services\VoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PositionenUndStimmenTest extends TestCase
{
    use RefreshDatabase;

    private function service(): CommentService
    {
        return app(CommentService::class);
    }

    public function test_positionen_werden_im_format_1_1_2_1_vergeben(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->for($user)->create();
        $service = $this->service();

        $erster = $service->create($post, $user, 'Erster Beitrag.');
        $antwort = $service->create($post, $user, 'Antwort darauf.', $erster);
        $zweiteAntwort = $service->create($post, $user, 'Noch eine Antwort.', $erster);
        $tiefer = $service->create($post, $user, 'Antwort auf die zweite.', $zweiteAntwort);

        $this->assertSame('1', $erster->position);
        $this->assertSame('1.1', $antwort->position);
        $this->assertSame('1.2', $zweiteAntwort->position);
        $this->assertSame('1.2.1', $tiefer->position);
    }

    public function test_geschwister_werden_fortlaufend_nummeriert(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->for($user)->create();
        $service = $this->service();

        $positionen = [];
        for ($i = 0; $i < 3; $i++) {
            $positionen[] = $service->create($post, $user, "Beitrag {$i}.")->position;
        }

        $this->assertSame(['1', '2', '3'], $positionen);
    }

    public function test_tiefe_wird_mitgefuehrt(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->for($user)->create();
        $service = $this->service();

        $eins = $service->create($post, $user, 'Ebene eins.');
        $zwei = $service->create($post, $user, 'Ebene zwei.', $eins);

        $this->assertSame(1, $eins->depth);
        $this->assertSame(2, $zwei->depth);
    }

    public function test_kommentarzaehler_des_beitrags_waechst_mit(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->for($user)->create();

        $this->service()->create($post, $user, 'Ein Beitrag.');
        $this->service()->create($post, $user, 'Noch einer.');

        $this->assertSame(2, $post->fresh()->comment_count);
    }

    public function test_antwort_auf_fremden_beitrag_wird_abgelehnt(): void
    {
        $user = User::factory()->create();
        $postA = Post::factory()->for($user)->create();
        $postB = Post::factory()->for($user)->create();

        $fremder = $this->service()->create($postB, $user, 'Gehoert zu B.');

        $this->expectException(\InvalidArgumentException::class);
        $this->service()->create($postA, $user, 'Passt nicht.', $fremder);
    }

    public function test_stimme_wechseln_und_zuruecknehmen(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->for($user)->create();
        $votes = app(VoteService::class);

        $votes->cast($user, $post, Vote::AGREE);
        $this->assertSame(1, $post->fresh()->agree_count);

        // Wechsel auf Widerspruch: die alte Stimme darf nicht bestehen bleiben.
        $votes->cast($user, $post, Vote::DISSENT);
        $post->refresh();
        $this->assertSame(0, $post->agree_count);
        $this->assertSame(1, $post->dissent_count);

        // Dieselbe Richtung erneut nimmt die Stimme zurueck.
        $result = $votes->cast($user, $post, Vote::DISSENT);
        $post->refresh();
        $this->assertNull($result);
        $this->assertSame(0, $post->dissent_count);
    }

    public function test_eine_stimme_pro_person_und_beitrag(): void
    {
        $post = Post::factory()->for(User::factory())->create();
        $votes = app(VoteService::class);

        $a = User::factory()->create();
        $b = User::factory()->create();

        $votes->cast($a, $post, Vote::AGREE);
        $votes->cast($a, $post, Vote::AGREE);  // hebt sich auf
        $votes->cast($a, $post, Vote::AGREE);  // wieder gesetzt
        $votes->cast($b, $post, Vote::DISSENT);

        $post->refresh();
        $this->assertSame(1, $post->agree_count);
        $this->assertSame(1, $post->dissent_count);
        $this->assertSame(2, $post->votes()->count());
    }
}
