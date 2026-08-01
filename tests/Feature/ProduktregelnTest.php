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

    public function test_standardsortierung_ist_neu(): void
    {
        $this->assertSame('neu', config('klatxt.sorts.default'));
        $this->assertSame(['neu', 'positiv', 'negativ'], config('klatxt.sorts.available'));
    }

    public function test_umstritten_und_aktiv_werden_nicht_angeboten(): void
    {
        // Beide sind implementiert und jederzeit zurueckholbar - nur nicht
        // waehlbar. Wer sie in der Leiste sucht, findet sie nicht.
        $html = $this->get('/')->getContent();

        $this->assertStringNotContainsString('sort=umstritten', $html);
        $this->assertStringNotContainsString('sort=aktiv', $html);
    }

    public function test_positiv_und_negativ_sortieren_nach_menge(): void
    {
        $user = User::factory()->create();

        $wenig = Post::factory()->for($user)->create(['agree_count' => 3, 'dissent_count' => 0]);
        $viel = Post::factory()->for($user)->create(['agree_count' => 80, 'dissent_count' => 20]);

        // Anteilig steht "wenig" mit 100 Prozent besser da - zugestimmt
        // haben trotzdem mehr Leute dem anderen.
        $positiv = Post::query()->published()->sorted('positiv')->pluck('id');
        $this->assertSame($viel->id, $positiv->first());

        $negativ = Post::query()->published()->sorted('negativ')->pluck('id');
        $this->assertSame($viel->id, $negativ->first());
    }

    public function test_der_claim_steht_nicht_in_der_oberflaeche(): void
    {
        // Er verspricht eine Sortierung, die es gerade nicht gibt.
        $this->assertStringNotContainsString(
            'was strittig ist, steht oben',
            $this->get('/')->getContent()
        );
    }

    public function test_die_kuratierten_themen_stehen_fest(): void
    {
        $this->assertSame([
            'Arbeit', 'Bildung', 'Digitales', 'Klima',
            'Medien', 'Politik', 'Recht', 'Social Media',
            'Stadt', 'Wissenschaft',
        ], config('klatxt.topics'));
    }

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
