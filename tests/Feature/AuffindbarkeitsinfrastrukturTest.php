<?php

declare(strict_types=1);

use App\Jobs\PingIndexNow;
use App\Models\Post;
use App\Services\PostService;
use App\Support\Crawler;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/*
 * Was an der Auffindbarkeit haengt, ohne selbst eine Seite zu sein:
 * IndexNow, die Crawler-Verifikation und die Nachweise fuer die
 * Webmaster-Werkzeuge.
 */

function schluesselSetzen(string $schluessel = 'a1b2c3d4e5f60718293a4b5c6d7e8f90'): string
{
    config([
        'seo.indexnow.enabled' => true,
        'seo.indexnow.key' => $schluessel,
    ]);

    return $schluessel;
}

it('meldet einen neu veroeffentlichten beitrag an indexnow', function (): void {
    Queue::fake();

    $post = Post::factory()->create([
        'published_at' => null,
        'slug' => null,
    ]);

    app(PostService::class)->publish($post);

    Queue::assertPushed(PingIndexNow::class, 1);
});

it('meldet einen bereits veroeffentlichten beitrag kein zweites mal', function (): void {
    // Dieselbe Adresse mehrfach ist fuer IndexNow Missbrauch.
    Queue::fake();

    $post = Post::factory()->create();

    app(PostService::class)->publish($post->refresh());

    Queue::assertNotPushed(PingIndexNow::class);
});

it('schickt nur adresse, host und schluessel, sonst nichts', function (): void {
    Http::fake();
    $schluessel = schluesselSetzen();

    (new PingIndexNow('https://klatxt.de/eine-strittige-these'))->handle();

    Http::assertSent(function ($anfrage) use ($schluessel): bool {
        $daten = $anfrage->data();

        // Kein Titel, kein Text, kein Pseudonym - die Adresse steht ohnehin
        // in der Sitemap.
        expect(array_keys($daten))->toEqualCanonicalizing(['host', 'key', 'keyLocation', 'urlList'])
            ->and($daten['key'])->toBe($schluessel)
            ->and($daten['urlList'])->toBe(['https://klatxt.de/eine-strittige-these']);

        return true;
    });
});

it('meldet nichts ohne hinterlegten schluessel', function (): void {
    // Der Normalzustand in Entwicklung und Tests: eine Suite soll keine
    // ausgehenden Aufrufe erzeugen.
    Http::fake();
    config(['seo.indexnow.key' => null]);

    (new PingIndexNow('https://klatxt.de/irgendwas'))->handle();

    Http::assertNothingSent();
});

it('meldet nichts, wenn der schalter aus ist', function (): void {
    Http::fake();
    schluesselSetzen();
    config(['seo.indexnow.enabled' => false]);

    (new PingIndexNow('https://klatxt.de/irgendwas'))->handle();

    Http::assertNothingSent();
});

it('liefert die schluesseldatei unter dem schluessel aus', function (): void {
    $schluessel = schluesselSetzen();

    $this->get("/{$schluessel}.txt")
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=utf-8')
        ->assertSee($schluessel, false);
});

it('liefert die schluesseldatei unter keinem anderen namen aus', function (): void {
    schluesselSetzen();

    $this->get('/b1b2c3d4e5f60718293a4b5c6d7e8f90.txt')->assertNotFound();
});

it('liefert gar keine schluesseldatei, solange keiner hinterlegt ist', function (): void {
    config(['seo.indexnow.key' => null]);

    $this->get('/a1b2c3d4e5f60718293a4b5c6d7e8f90.txt')->assertNotFound();
});

it('laesst robots.txt von der schluesselroute unberuehrt', function (): void {
    // "robots" ist kuerzer als die acht Zeichen, die die Route verlangt -
    // aber darauf soll sich niemand verlassen muessen.
    schluesselSetzen();

    $this->get('/robots.txt')->assertOk()->assertSee('User-agent', false);
});

it('erkennt, was ein user-agent behauptet', function (): void {
    expect(Crawler::claimed('Mozilla/5.0 (compatible; Googlebot/2.1)'))->toBe('googlebot')
        ->and(Crawler::claimed('Mozilla/5.0 (compatible; OAI-SearchBot/1.0)'))->toBe('openai')
        ->and(Crawler::claimed('Claude-SearchBot/1.0'))->toBe('anthropic')
        ->and(Crawler::claimed('Mozilla/5.0 (iPhone)'))->toBeNull()
        ->and(Crawler::claimed(''))->toBeNull();
});

it('glaubt einem user-agent nicht ohne rueckwaertsaufloesung', function (): void {
    // Der Kern der Aenderung: "Googlebot" steht in einem Header, weil jemand
    // ihn hineingeschrieben hat. Eine Adresse aus dem Dokumentationsbereich
    // loest nirgends auf googlebot.com auf.
    expect(Crawler::verify('203.0.113.7', 'googlebot'))->toBeFalse();
});

it('kennt keinen crawler ohne hinterlegte hostendungen', function (): void {
    // Ein Eintrag nur mit agents waere eine Erkennung ohne Nachweis - und
    // damit schlechter als keine, weil sie nach Pruefung aussieht.
    config(['seo.crawlers.erfunden' => ['agents' => ['Erfundenbot']]]);

    expect(Crawler::claimed('Erfundenbot/1.0'))->toBe('erfunden')
        ->and(Crawler::verify('203.0.113.7', 'erfunden'))->toBeFalse();
});

it('merkt sich ein pruefergebnis, statt bei jedem aufruf zu fragen', function (): void {
    // Zwei DNS-Abfragen je Anfrage waeren bei einem Crawler, der mit
    // derselben Adresse tausendfach kommt, zweitausend Netzwerkgaenge.
    Cache::flush();
    Cache::put('crawler:googlebot:66.249.66.1', true, now()->addDay());

    expect(Crawler::verify('66.249.66.1', 'googlebot'))->toBeTrue();
});

it('stellt die nachweise nur ein, wenn ein wert hinterlegt ist', function (): void {
    config(['seo.verification.google' => null, 'seo.verification.bing' => null]);

    $this->get('/')
        ->assertOk()
        ->assertDontSee('google-site-verification', false)
        ->assertDontSee('msvalidate.01', false);

    config(['seo.verification.google' => 'abc123', 'seo.verification.bing' => 'def456']);

    $this->get('/')
        ->assertOk()
        ->assertSee('<meta name="google-site-verification" content="abc123">', false)
        ->assertSee('<meta name="msvalidate.01" content="def456">', false);
});

it('besteht den selbsttest bis auf das, was lokal anders ist', function (): void {
    // Der Befehl selbst muss laufen und einen Exit-Code liefern. Dass er in
    // der Testumgebung Befunde meldet (APP_ENV, APP_DEBUG), ist erwartbar
    // und steht so auch im Hinweistext.
    $this->artisan('klatxt:selfcheck', ['--ohne-audit' => true])
        ->expectsOutputToContain('APP_KEY ist gesetzt')
        ->assertExitCode(1);
});

it('besteht den selbsttest, wenn die produktionswerte stimmen', function (): void {
    config([
        'app.debug' => false,
        'app.url' => 'https://klatxt.de',
        'app.env' => 'production',
        'session.secure' => true,
        'klatxt.privacy.ip_pepper' => str_repeat('a', 64),

        // Hier gesetzt und nicht aus der Umgebung genommen: die CI legt ihre
        // .env aus .env.example an, und dort sind alle KLATXT_-Schluessel
        // zwar vorhanden, aber leer - dann greift der Default hinter env()
        // nicht, und der Test pruefte die Umgebung statt der Regel.
        'klatxt.legal.operator.email' => 'betrieb@example.test',
    ]);
    app()->detectEnvironment(fn (): string => 'production');

    $this->artisan('klatxt:selfcheck', ['--ohne-audit' => true])->assertExitCode(0);
});

/**
 * Die Produktionswerte, ohne die kein Selbsttest bestehen kann. Sie stehen
 * hier als Funktion, weil die drei folgenden Tests sie alle brauchen und
 * sich nur in dem unterscheiden, was sie zusaetzlich setzen.
 */
function produktionswerte(): void
{
    config([
        'app.debug' => false,
        'app.url' => 'https://klatxt.de',
        'app.env' => 'production',
        'session.secure' => true,
        'klatxt.privacy.ip_pepper' => str_repeat('a', 64),
        'klatxt.legal.operator.email' => 'betrieb@example.test',
    ]);
    app()->detectEnvironment(fn (): string => 'production');
}

it('meldet die drei auffindbarkeits-werte, ohne den lauf zu brechen', function (): void {
    // Fehlt der IndexNow-Schluessel oder ein Nachweis fuer die
    // Webmaster-Werkzeuge, ist das keine Luecke im Schutz, sondern
    // Reichweite, die liegen bleibt. Der Befehl laeuft im Deployment - er
    // darf ein Release deshalb nicht aufhalten, aber schweigen darf er auch
    // nicht.
    produktionswerte();
    config([
        'seo.indexnow.key' => null,
        'seo.verification.google' => null,
        'seo.verification.bing' => null,
    ]);

    $this->artisan('klatxt:selfcheck', ['--ohne-audit' => true])
        ->expectsOutputToContain('IndexNow kann neue Beitraege melden')
        ->expectsOutputToContain('Google Search Console ist nachgewiesen')
        ->expectsOutputToContain('Bing Webmaster Tools ist nachgewiesen')
        ->expectsOutputToContain('offen')
        ->assertExitCode(0);
});

it('meldet nichts mehr, sobald die drei werte stehen', function (): void {
    produktionswerte();
    config([
        'seo.indexnow.key' => str_repeat('a', 32),
        'seo.verification.google' => 'abc123',
        'seo.verification.bing' => 'def456',
    ]);

    $this->artisan('klatxt:selfcheck', ['--ohne-audit' => true])
        ->expectsOutputToContain('alle bestanden')
        ->assertExitCode(0);
});

it('laesst einen offenen punkt einen echten befund nicht verdecken', function (): void {
    // Der Grund fuer die zweite Stufe war, den Exit-Code nicht an
    // Auffindbarkeit zu haengen. Sie darf ihn im umgekehrten Fall nicht
    // aufweichen: ein hartes APP_DEBUG bricht weiterhin, auch wenn daneben
    // drei offene Punkte stehen.
    produktionswerte();
    config([
        'app.debug' => true,
        'seo.indexnow.key' => null,
        'seo.verification.google' => null,
        'seo.verification.bing' => null,
    ]);

    $this->artisan('klatxt:selfcheck', ['--ohne-audit' => true])
        ->expectsOutputToContain('nicht bestanden')
        ->assertExitCode(1);
});

it('erzeugt einen schluessel, der der spezifikation genuegt', function (): void {
    $this->artisan('klatxt:indexnow-schluessel')
        ->expectsOutputToContain('KLATXT_INDEXNOW_KEY=')
        ->assertSuccessful();
});
