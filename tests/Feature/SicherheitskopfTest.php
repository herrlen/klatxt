<?php

declare(strict_types=1);

use App\Models\Topic;
use App\Models\User;
use App\Services\PostService;
use App\Support\Schema;
use Database\Seeders\TopicSeeder;
use Illuminate\Support\Facades\File;

/*
 * Content-Security-Policy und die kleinen Schutz-Header.
 *
 * Diese Tests kamen mit der GA4-Einbindung ins Repo, gehoerten aber nie zu
 * ihr: die Richtlinie ist unabhaengig davon, ob irgendwo eine Messung laeuft.
 * Sie stehen deshalb hier weiter, nachdem GA4 entfernt wurde - eine Richtlinie
 * ohne Waechter erodiert bei der ersten Aenderung, die es eilig hat.
 */

it('setzt die csp mit nonce und ohne unsafe-inline fuer skripte', function (): void {
    $csp = (string) $this->get('/')->headers->get('Content-Security-Policy');

    expect($csp)->toContain("default-src 'self'")
        ->and($csp)->toMatch("/script-src 'self' 'nonce-[A-Za-z0-9]{24}'/")
        ->and($csp)->toContain("object-src 'none'")
        ->and($csp)->toContain("frame-ancestors 'none'");

    // 'unsafe-inline' steht ausschliesslich bei style-src - ein
    // eingeschleustes style-Attribut kann Layout verschieben, aber keinen
    // Code ausfuehren.
    expect(substr_count($csp, "'unsafe-inline'"))->toBe(1);

    preg_match('/script-src[^;]*/', $csp, $treffer);
    expect($treffer[0])->not->toContain("'unsafe-inline'");
});

it('erlaubt keine einzige externe quelle', function (): void {
    // Nach dem Rueckbau von GA4 gibt es keine. Die Richtlinie ist damit
    // wieder das, was sie sein soll: alles von hier, nichts von woanders.
    // Kommt je eine Quelle dazu, faellt dieser Test - und dann gehoert sie
    // einzeln nach config/security.php und begruendet nach
    // docs/drittdienste.md.
    $csp = (string) $this->get('/')->headers->get('Content-Security-Policy');

    expect($csp)->not->toContain('http://')
        ->and($csp)->not->toContain('https://')
        ->and($csp)->not->toContain('*.')

        // Und kein Platzhalter, der alles durchlaesst.
        ->and($csp)->not->toContain(' *;')
        ->and($csp)->not->toEndWith(' *');
});

it('gibt dem inline-json-ld dieselbe nonce wie dem header', function (): void {
    // Ein ld+json-Block ist fuer den Browser ein Skriptelement wie jedes
    // andere. Ohne passende Nonce wirft er ihn weg - und die strukturierten
    // Daten waeren still verschwunden.
    $antwort = $this->get('/');

    preg_match("/'nonce-([A-Za-z0-9]{24})'/", (string) $antwort->headers->get('Content-Security-Policy'), $ausHeader);
    preg_match('/<script[^>]*ld\+json[^>]*nonce="([A-Za-z0-9]{24})"/s', $antwort->getContent(), $ausMarkup);

    expect($ausHeader[1] ?? 'a')->toBe($ausMarkup[1] ?? 'b');
});

it('setzt die uebrigen schutz-header', function (): void {
    $antwort = $this->get('/');

    expect($antwort->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($antwort->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin')
        ->and($antwort->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($antwort->headers->get('Permissions-Policy'))->toContain('camera=()');
});

it('haengt keine csp an eine sitemap', function (): void {
    // Ein Header mit Skriptregeln auf einer XML-Datei kostet nur Bytes.
    expect($this->get('/sitemap.xml')->headers->get('Content-Security-Policy'))->toBeNull();
});

it('haelt inline-handler aus dem markup, die die csp blockieren wuerde', function (): void {
    // Eine Nonce gilt fuer Skriptbloecke, nicht fuer Attribute. Ein
    // onsubmit im Markup waere unter dieser Richtlinie stillschweigend
    // wirkungslos - das Formular schickt weiter ab, nur ohne zu fragen.
    // E6 verbietet es ohnehin.
    foreach (File::allFiles(resource_path('views')) as $datei) {
        if (str_contains($datei->getPathname(), '/vendor/')) {
            continue;
        }

        $inhalt = $datei->getContents();

        foreach (['onclick=', 'onsubmit=', 'onchange=', 'javascript:'] as $muster) {
            expect(str_contains($inhalt, $muster))->toBeFalse(
                "Inline-Handler '{$muster}' in {$datei->getRelativePathname()}"
            );
        }
    }
});

it('laesst nutzertext im json-ld nicht aus dem skriptblock ausbrechen', function (): void {
    // Der Graph steht roh in einem <script>-Element. Ein Titel mit
    // "</script>" darf den Block nicht beenden - die CSP haelt zwar
    // Skripte auf, aber kein <meta http-equiv="refresh"> dahinter.
    $titel = 'Ein Titel </script><meta http-equiv="refresh" content="0;url=https://example.org"> & mehr';

    $json = Schema::graph([['@type' => 'Thing', 'name' => $titel]]);

    expect($json)->not->toContain('</script')
        ->and($json)->not->toContain('<meta')
        ->and(json_decode($json, true)['@graph'][0]['name'])->toBe($titel);
});

it('gibt einen boesartigen beitragstitel auf der themenseite nicht als markup aus', function (): void {
    $this->seed(TopicSeeder::class);
    $thema = Topic::firstWhere('name', 'Politik');

    app(PostService::class)->createPublished(
        User::factory()->create(),
        'Wer </script><meta http-equiv="refresh" content="0"> schreibt, verliert',
        str_repeat('Ein Text, der lang genug ist, um als Beitrag durchzugehen. ', 3),
        $thema,
    );

    $html = (string) $this->get(route('topics.show', $thema))->getContent();

    expect($html)->not->toContain('<meta http-equiv="refresh"');
});
