<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Thread;
use App\Models\User;
use App\Validation\ContentRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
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
       Textlaengen
       --------------------------------------------------------------- */

    public function test_titel_haelt_sich_an_15_bis_120_zeichen(): void
    {
        $this->assertFails(['title' => str_repeat('a', 14)], ['title' => ContentRules::title()]);
        $this->assertPasses(['title' => str_repeat('a', 15)], ['title' => ContentRules::title()]);
        $this->assertPasses(['title' => str_repeat('a', 120)], ['title' => ContentRules::title()]);
        $this->assertFails(['title' => str_repeat('a', 121)], ['title' => ContentRules::title()]);
    }

    public function test_beitrag_haelt_sich_an_200_bis_5000_zeichen(): void
    {
        $this->assertFails(['body' => str_repeat('a', 199)], ['body' => ContentRules::post()]);
        $this->assertPasses(['body' => str_repeat('a', 200)], ['body' => ContentRules::post()]);
        $this->assertPasses(['body' => str_repeat('a', 5000)], ['body' => ContentRules::post()]);
        $this->assertFails(['body' => str_repeat('a', 5001)], ['body' => ContentRules::post()]);
    }

    public function test_kommentar_haelt_sich_an_2_bis_2000_zeichen(): void
    {
        $this->assertFails(['body' => 'a'], ['body' => ContentRules::comment()]);
        $this->assertPasses(['body' => 'ja'], ['body' => ContentRules::comment()]);
        $this->assertPasses(['body' => str_repeat('a', 2000)], ['body' => ContentRules::comment()]);
        $this->assertFails(['body' => str_repeat('a', 2001)], ['body' => ContentRules::comment()]);
    }

    public function test_laengen_zaehlen_zeichen_nicht_bytes(): void
    {
        // 15 Umlaute sind 30 Bytes, aber 15 Zeichen - und damit gueltig.
        $this->assertPasses(
            ['title' => str_repeat('ä', 15)],
            ['title' => ContentRules::title()]
        );
    }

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

        $einhellig = Thread::factory()->for($user)->create([
            'agree_count' => 100, 'dissent_count' => 0, 'controversy' => 0,
        ]);
        $gespalten = Thread::factory()->for($user)->create([
            'agree_count' => 40, 'dissent_count' => 38, 'controversy' => 74.1,
        ]);

        $reihenfolge = $this->get('/')->viewData('threads')->pluck('id')->all();

        $this->assertSame(
            [$gespalten->id, $einhellig->id],
            $reihenfolge,
            'Bei Standardsortierung muss das umstrittene Thema oben stehen.'
        );
    }

    /* ---------------------------------------------------------------
       Keine klickbaren Links, keine Hashtags
       --------------------------------------------------------------- */

    public function test_urls_im_beitrag_werden_nicht_verlinkt(): void
    {
        $thread = Thread::factory()->for(User::factory())->create([
            'body' => 'Steht so bei https://example.com/artikel und auch bei www.example.org',
        ]);

        $html = $this->get(route('threads.show', $thread))->getContent();

        $this->assertStringNotContainsString('<a href="https://example.com', $html);
        $this->assertStringNotContainsString('<a href="http://www.example.org', $html);
        // Als roher Text muss die URL aber sichtbar bleiben.
        $this->assertStringContainsString('https://example.com/artikel', $html);
    }

    public function test_hashtags_bleiben_roher_text(): void
    {
        $thread = Thread::factory()->for(User::factory())->create([
            'body' => str_repeat('Text zum Thema. ', 15).'Und dazu #meinung dann.',
        ]);

        $html = $this->get(route('threads.show', $thread))->getContent();

        $this->assertStringContainsString('#meinung', $html);
        $this->assertStringNotContainsString('href="/tag/meinung"', $html);
        $this->assertStringNotContainsString('class="hashtag"', $html);
    }

    public function test_html_im_beitrag_wird_escaped(): void
    {
        $thread = Thread::factory()->for(User::factory())->create([
            'body' => str_repeat('Harmloser Satz. ', 15).'<script>alert(1)</script>',
        ]);

        $html = $this->get(route('threads.show', $thread))->getContent();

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
        foreach (['/', route('threads.show', Thread::factory()->for(User::factory())->create())] as $url) {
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

    /* ---------------------------------------------------------------
       Hilfsmethoden
       --------------------------------------------------------------- */

    private function assertPasses(array $data, array $rules): void
    {
        $this->assertFalse(
            Validator::make($data, $rules)->fails(),
            'Eingabe haette gueltig sein muessen: '.json_encode(array_map('mb_strlen', $data))
        );
    }

    private function assertFails(array $data, array $rules): void
    {
        $this->assertTrue(
            Validator::make($data, $rules)->fails(),
            'Eingabe haette abgelehnt werden muessen: '.json_encode(array_map('mb_strlen', $data))
        );
    }
}
