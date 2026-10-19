<?php

declare(strict_types=1);

use App\Http\Middleware\CanonicalUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/*
 * Ein Host je Seite.
 *
 * Die App antwortet bei mittwald auch unter p-dlpp78.project.space. Ohne
 * Umleitung stehen dieselben Thesen dort ein zweites Mal - mit eigener
 * Sitemap, die auf genau diesen Namen zeigt. Im Oktober 2026 kam ausserdem
 * ein grosser Teil der gezaehlten Aufrufe ueber diesen Namen.
 */

beforeEach(function (): void {
    config([
        'app.url' => 'https://klatxt.de',
        'seo.canonical_host.redirect' => true,
    ]);
});

it('leitet einen fremden host mit pfad und parametern auf klatxt.de um', function (): void {
    $this->get('https://p-dlpp78.project.space/themen?sort=neu')
        ->assertStatus(301)
        ->assertRedirect('https://klatxt.de/themen?sort=neu');

    $this->get('http://p-dlpp78.project.space/')
        ->assertStatus(301)
        ->assertRedirect('https://klatxt.de/');
});

it('fuehrt host und schreibweise in einer einzigen weiterleitung zusammen', function (): void {
    // Zwei Umlaeufe hintereinander waeren einer zu viel. Direkt gegen die
    // Middleware, weil der Testclient den Schraegstrich am Ende abschneidet.
    $antwort = (new CanonicalUrl)->handle(
        Request::create('https://www.klatxt.de/Eine-These/'),
        fn () => new Response('durchgelassen'),
    );

    expect($antwort->getStatusCode())->toBe(301)
        ->and($antwort->headers->get('Location'))->toBe('https://klatxt.de/eine-these');
});

it('laesst den kanonischen host durch', function (): void {
    $this->get('https://klatxt.de/')->assertOk();
});

it('laesst den gesundheitspruefpunkt auf jedem host antworten', function (): void {
    $this->get('https://p-dlpp78.project.space/up')->assertOk();
});

it('leitet die api nicht um', function (): void {
    // A9: ein 301 mit HTML-Rumpf ist kein vereinbarter Fehlerkoerper.
    $antwort = $this->getJson('https://p-dlpp78.project.space/api/v1/posts');

    expect($antwort->getStatusCode())->not->toBe(301);
});

it('laesst .well-known auf dem angefragten host', function (): void {
    $antwort = (new CanonicalUrl)->handle(
        Request::create('https://p-dlpp78.project.space/.well-known/acme-challenge/abc'),
        fn () => new Response('durchgelassen'),
    );

    expect($antwort->getContent())->toBe('durchgelassen');
});

it('leitet kein formular um', function (): void {
    // Ein 301 auf ein POST verwandelt es in ein GET und verschluckt das
    // Formular - das gilt auch auf einem fremden Host.
    $antwort = (new CanonicalUrl)->handle(
        Request::create('https://p-dlpp78.project.space/einstellungen', 'POST'),
        fn () => new Response('durchgelassen'),
    );

    expect($antwort->getContent())->toBe('durchgelassen');
});

it('leitet ohne den schalter nicht um', function (): void {
    // Lokal und in den Tests ist er aus: dort laeuft die App unter
    // localhost, 127.0.0.1 oder einem .test-Namen.
    config(['seo.canonical_host.redirect' => false]);

    $this->get('https://p-dlpp78.project.space/')->assertOk();
});
