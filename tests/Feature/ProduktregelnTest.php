<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use App\Services\PostService;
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
        // Seit dem 8. August 2026 (fuenfte Lockerung in A1). Der Test steht
        // weiter hier und wurde nicht geloescht: er haelt fest, welche
        // Entscheidung gilt - und dass sie eine Entscheidung war.
        $this->assertSame('neu', config('klatxt.sorts.default'));

        // Umstritten steht weiterhin an erster Stelle im Waehler. Der
        // Ausgangszustand hat sich geaendert, die Reihenfolge im Menue
        // nicht: was das Produkt beschreibt, steht oben.
        $this->assertSame(
            ['umstritten', 'neu', 'alt', 'like', 'dislike'],
            config('klatxt.sorts.available'),
        );
        $this->assertSame('umstritten', config('klatxt.sorts.available')[0]);
    }

    public function test_neu_ist_der_ausgangszustand_und_alt_bleibt_waehlbar(): void
    {
        // Seit dem 4. August 2026 wieder waehlbar. Der Einwand gilt
        // unveraendert: eine Liste nach Eingangsdatum sagt nichts darueber,
        // worueber gestritten wird, und sie ist der einzige Weg, auf dem ein
        // Beitrag ohne jede Reaktion nach oben kommt. Sie traegt deshalb nur,
        // was jemand ausdruecklich waehlt.
        $this->assertContains('neu', config('klatxt.sorts.available'));
        $this->assertContains('alt', config('klatxt.sorts.available'));

        $user = User::factory()->create();
        $frueher = Post::factory()->for($user)->create([
            'published_at' => now()->subYear(),
            'agree_count' => 50,
            'dissent_count' => 50,
            'controversy' => 100.0,
        ]);
        $spaeter = Post::factory()->for($user)->create([
            'published_at' => now(),
            'controversy' => 0.0,
        ]);

        // Gewaehlt sortieren sie nach dem Datum der Veroeffentlichung.
        $this->assertSame(
            $spaeter->id,
            Post::query()->published()->sorted('neu')->value('id'),
        );
        $this->assertSame(
            $frueher->id,
            Post::query()->published()->sorted('alt')->value('id'),
        );

        // Ohne Parameter und bei einem Tippfehler faellt es auf den
        // Ausgangszustand zurueck - seit dem 8. August 2026 ist das "neu".
        // Wichtig bleibt, dass ein unbekannter Wert nicht irgendwo landet,
        // sondern genau dort.
        foreach (['', 'neuu', 'aktuell'] as $eingabe) {
            $this->assertSame(
                'neu',
                app(PostService::class)->resolveSort($eingabe),
            );
            $this->assertSame(
                $spaeter->id,
                Post::query()->published()->sorted(
                    app(PostService::class)->resolveSort($eingabe)
                )->value('id'),
            );
        }
    }

    public function test_like_und_dislike_sortieren_nach_menge(): void
    {
        $user = User::factory()->create();

        Post::factory()->for($user)->create(['agree_count' => 3, 'dissent_count' => 0]);
        $viel = Post::factory()->for($user)->create(['agree_count' => 80, 'dissent_count' => 20]);

        // Anteilig steht der kleine Beitrag mit 100 Prozent besser da -
        // zugestimmt haben trotzdem mehr Leute dem anderen.
        $this->assertSame(
            $viel->id,
            Post::query()->published()->sorted('like')->pluck('id')->first(),
        );

        $this->assertSame(
            $viel->id,
            Post::query()->published()->sorted('dislike')->pluck('id')->first(),
        );
    }

    public function test_umstritten_sortiert_nach_reibung_und_nicht_nach_zustimmung(): void
    {
        $user = User::factory()->create();

        // Viel Zustimmung, kein Widerspruch: laut, aber unstrittig.
        $einhellig = Post::factory()->for($user)->create([
            'agree_count' => 200, 'dissent_count' => 0, 'controversy' => 0.0,
        ]);

        // Deutlich weniger Stimmen, dafuer gespalten.
        $gespalten = Post::factory()->for($user)->create([
            'agree_count' => 30, 'dissent_count' => 28, 'controversy' => 54.1379,
        ]);

        $reihenfolge = Post::query()->published()->sorted('umstritten')->pluck('id');

        $this->assertSame($gespalten->id, $reihenfolge->first());
        $this->assertSame($einhellig->id, $reihenfolge->last());
    }

    public function test_der_claim_steht_nicht_in_der_oberflaeche(): void
    {
        // Die Sortierung haelt ihn inzwischen ein - ausgeschrieben steht er
        // trotzdem nirgends. Ein Versprechen, das die Liste selbst einloest,
        // muss nicht auch noch behauptet werden.
        $this->assertStringNotContainsString(
            'was strittig ist, steht oben',
            $this->get('/')->getContent()
        );
    }

    public function test_die_kuratierten_themen_stehen_fest(): void
    {
        $this->assertSame([
            'Arbeit', 'Bildung', 'Deutschland', 'Digitales', 'Europa',
            'Gesellschaft', 'Gesundheit', 'KI', 'Klima', 'Medien', 'Politik',
            'Recht', 'Sicherheit', 'Social Media', 'Stadt', 'Wirtschaft',
            'Wissenschaft', 'Wohnen',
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
