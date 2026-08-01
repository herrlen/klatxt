<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Die harten Produktregeln als ausfuehrbare Pruefung.
 *
 * Was hier faellt, ist keine Geschmacksfrage, sondern ein Regelbruch.
 */
class ProduktregelnTest extends TestCase
{
    use RefreshDatabase;

    /* ---------------------------------------------------------------
       Die Textlaengen an ihren Grenzen liegen in GrenzwerteTest (Pest).
       Hier stehen die Regeln, die sich nicht als Zahlenreihe pruefen
       lassen.
       --------------------------------------------------------------- */

    /* ---------------------------------------------------------------
       Sortierung
       --------------------------------------------------------------- */

    public function test_standardsortierung_ist_umstritten(): void
    {
        $this->assertSame('umstritten', config('klatxt.sorts.default'));

        $response = $this->get('/');

        $response->assertOk();
        $response->assertViewHas('sort', 'umstritten');
    }

    public function test_umstrittene_themen_stehen_oben(): void
    {
        $user = User::factory()->create();

        $einhellig = Post::factory()->for($user)->create([
            'agree_count' => 100, 'dissent_count' => 0, 'controversy' => 0,
        ]);
        $gespalten = Post::factory()->for($user)->create([
            'agree_count' => 40, 'dissent_count' => 38, 'controversy' => 74.1,
        ]);

        $reihenfolge = $this->get('/')->viewData('posts')->pluck('id')->all();

        $this->assertSame(
            [$gespalten->id, $einhellig->id],
            $reihenfolge,
            'Bei Standardsortierung muss das umstrittene Thema oben stehen.'
        );
    }

    /* ---------------------------------------------------------------
       Keine klickbaren Links, keine Hashtags
       --------------------------------------------------------------- */

    public function test_hashtags_bleiben_roher_text(): void
    {
        $post = Post::factory()->for(User::factory())->create([
            'body' => str_repeat('Text zum Thema. ', 15).'Und dazu #meinung dann.',
        ]);

        $html = $this->get(route('posts.show', $post))->getContent();

        $this->assertStringContainsString('#meinung', $html);
        $this->assertStringNotContainsString('href="/tag/meinung"', $html);
        $this->assertStringNotContainsString('class="hashtag"', $html);
    }

    public function test_html_im_beitrag_wird_escaped(): void
    {
        $post = Post::factory()->for(User::factory())->create([
            'body' => str_repeat('Harmloser Satz. ', 15).'<script>alert(1)</script>',
        ]);

        $html = $this->get(route('posts.show', $post))->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    /* ---------------------------------------------------------------
       Wortmarke und Schreibweise
       --------------------------------------------------------------- */

    public function test_wortmarke_ist_zweifarbig(): void
    {
        $html = $this->get('/')->getContent();

        $this->assertStringContainsString('>kla<', $html);
        $this->assertStringContainsString('wordmark__dissent', $html);
        $this->assertStringContainsString('>txt<', $html);
    }

    public function test_der_claim_steht_klein_und_mit_punkt(): void
    {
        // Er erklaert an genau der Stelle, an der er steht, warum
        // "umstritten" die Standardsortierung ist.
        $this->get('/')->assertSee('was strittig ist, steht oben.', false);
    }

    public function test_das_wort_klartext_kommt_in_der_oberflaeche_nicht_vor(): void
    {
        foreach (['/', route('posts.show', Post::factory()->for(User::factory())->create())] as $url) {
            $this->assertStringNotContainsStringIgnoringCase(
                'klartext',
                $this->get($url)->getContent(),
                "Das Wort darf in der Oberflaeche nicht auftauchen: {$url}"
            );
        }
    }

    /* ---------------------------------------------------------------
       Keine externen Ressourcen
       --------------------------------------------------------------- */

    public function test_keine_externen_ressourcen_im_markup(): void
    {
        $html = $this->get('/')->getContent();

        foreach (['fonts.googleapis.com', 'fonts.gstatic.com', 'cdn.', 'unpkg.com', 'jsdelivr'] as $verboten) {
            $this->assertStringNotContainsString(
                $verboten,
                $html,
                "Externe Ressource gefunden: {$verboten}"
            );
        }
    }
}
