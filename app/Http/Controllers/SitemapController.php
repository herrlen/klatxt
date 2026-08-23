<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\Topic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Sitemap-Index und Teilsitemaps.
 *
 * Zwei Regeln tragen das Ganze:
 *
 * 1. Enthalten ist ausschliesslich, was kanonisch, indexierbar und 200 ist.
 *    Eine Sitemap mit noindex-Seiten oder Weiterleitungen darin ist kein
 *    Angebot, sondern ein Widerspruchssignal.
 *
 * 2. lastmod muss stimmen. Suchmaschinen ignorieren das Feld, sobald sie es als
 *    unglaubwuerdig einstufen - und dann ist es fuer immer wertlos. Deshalb
 *    zaehlt der letzte Kommentar, nicht die letzte Bewertung: eine Stimme
 *    aendert kein Wort.
 *
 * Erzeugt wird aus dem Cache, nie pro Request: ein Sitemap-Aufbau ueber alle
 * Beitraege bei jedem Crawler-Besuch ist eine Einladung an den ersten
 * ernsthaften Bot.
 */
class SitemapController extends Controller
{
    public function index(): Response
    {
        $xml = Cache::remember('sitemap:index', $this->ttl(), function (): string {
            $eintraege = [];

            // Teil 1 ist immer die Uebersicht: Startseite und Themenseiten.
            $eintraege[] = ['loc' => route('sitemap.part', ['teil' => 'themen'])];

            $seiten = max(1, (int) ceil($this->indexablePosts()->count() / $this->chunk()));

            for ($seite = 1; $seite <= $seiten; $seite++) {
                $eintraege[] = ['loc' => route('sitemap.part', ['teil' => 'beitraege-'.$seite])];
            }

            return $this->renderIndex($eintraege);
        });

        return $this->xmlResponse($xml);
    }

    public function part(string $teil): Response
    {
        $xml = Cache::remember('sitemap:'.$teil, $this->ttl(), function () use ($teil): ?string {
            if ($teil === 'themen') {
                return $this->renderUrlset($this->overviewUrls());
            }

            if (preg_match('/^beitraege-(\d+)$/', $teil, $treffer) === 1) {
                return $this->renderUrlset($this->postUrls((int) $treffer[1]));
            }

            return null;
        });

        if ($xml === null) {
            throw new NotFoundHttpException;
        }

        return $this->xmlResponse($xml);
    }

    /**
     * Startseite und Themenseiten.
     *
     * Leere Themenseiten bleiben draussen: eine Seite, die nur sagt "hier steht
     * noch nichts", gehoert nicht in eine Sitemap.
     *
     * @return list<array{loc: string, lastmod?: string, changefreq?: string}>
     */
    private function overviewUrls(): array
    {
        $urls = [[
            'loc' => url('/'),
            'changefreq' => 'hourly',
        ]];

        /*
         * Die Rechtstexte. Sie stehen hier und nicht auf noindex, obwohl
         * viele Seiten sie ausschliessen: bei einem Markennamen, der
         * phonetisch nah an einem gebraeuchlichen deutschen Wort liegt,
         * sind Impressum und Kontakt die Stellen, an denen sich die Marke
         * einer realen Organisation zuordnen laesst (F7).
         *
         * "yearly", weil sie sich genau dann aendern, wenn sich etwas
         * aendert - und ein haeufigerer Wert waere eine Behauptung.
         */
        foreach (['legal.impressum', 'legal.datenschutz', 'legal.terms', 'legal.guidelines', 'legal.kontakt'] as $name) {
            $urls[] = [
                'loc' => route($name),
                'changefreq' => 'yearly',
            ];
        }

        Topic::query()
            ->whereHas('posts', fn ($query) => $query->published()->notRemoved()->notWithdrawn())
            ->orderBy('name')
            ->get()
            ->each(function (Topic $topic) use (&$urls): void {
                $urls[] = [
                    'loc' => route('topics.show', $topic),
                    'changefreq' => 'daily',
                ];
            });

        return $urls;
    }

    /**
     * Eine Seite Beitraege.
     *
     * @return list<array{loc: string, lastmod?: string, changefreq?: string}>
     */
    private function postUrls(int $seite): array
    {
        $urls = [];

        $this->indexablePosts()
            ->orderBy('id')
            ->forPage($seite, $this->chunk())
            ->get(['id', 'slug', 'published_at', 'last_activity_at'])
            ->each(function (Post $post) use (&$urls): void {
                $urls[] = array_filter([
                    'loc' => $post->canonicalUrl(),
                    'lastmod' => $post->lastContentChangeAt()?->toAtomString(),
                ]);
            });

        return $urls;
    }

    /**
     * Die Abfrage hinter beiden Stellen: veroeffentlicht, mit Slug, und ueber
     * der Antwortschwelle aus config/seo.php. Ein Beitrag ohne Antwort traegt
     * noindex - er darf entsprechend auch nicht in der Sitemap stehen.
     */
    private function indexablePosts(): Builder
    {
        return Post::query()
            ->published()
            ->notRemoved()->notWithdrawn()
            ->whereNotNull('slug')
            ->where('comment_count', '>=', (int) config('seo.index.min_comments_for_post', 0));
    }

    /**
     * @param  list<array{loc: string}>  $eintraege
     */
    private function renderIndex(array $eintraege): string
    {
        $zeilen = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];

        foreach ($eintraege as $eintrag) {
            $zeilen[] = '  <sitemap><loc>'.e($eintrag['loc']).'</loc></sitemap>';
        }

        $zeilen[] = '</sitemapindex>';

        return implode("\n", $zeilen);
    }

    /**
     * @param  list<array{loc: string, lastmod?: string, changefreq?: string}>  $urls
     */
    private function renderUrlset(array $urls): string
    {
        $zeilen = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];

        foreach ($urls as $url) {
            $zeilen[] = '  <url>';
            $zeilen[] = '    <loc>'.e($url['loc']).'</loc>';

            if (isset($url['lastmod'])) {
                $zeilen[] = '    <lastmod>'.e($url['lastmod']).'</lastmod>';
            }

            if (isset($url['changefreq'])) {
                $zeilen[] = '    <changefreq>'.e($url['changefreq']).'</changefreq>';
            }

            $zeilen[] = '  </url>';
        }

        $zeilen[] = '</urlset>';

        return implode("\n", $zeilen);
    }

    private function xmlResponse(string $xml): Response
    {
        return response($xml, 200)
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    private function chunk(): int
    {
        return max(1, (int) config('seo.sitemap.chunk', 10000));
    }

    private function ttl(): int
    {
        return (int) config('seo.sitemap.cache_ttl', 3600);
    }
}
