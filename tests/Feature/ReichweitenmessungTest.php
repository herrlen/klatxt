<?php

declare(strict_types=1);

use App\Jobs\LogCrawlerVisit;
use App\Jobs\SendMatomoPageView;
use App\Models\Post;
use App\Models\User;
use App\Support\AnalyticsOptOut;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

/*
 * Reichweitenmessung mit selbst gehostetem Matomo.
 *
 * Zwei Saetze tragen diese Datei: die Messung darf die Auslieferung nie
 * anfassen, und was jemand schreibt, geht nie mit. Alles Weitere prueft, dass
 * sich diese beiden Zusagen nicht auf einem Umweg umgehen lassen.
 */

function messungAn(): void
{
    config([
        'analytics.enabled' => true,
        'analytics.matomo.url' => 'https://analytics.klatxt.de',
        'analytics.matomo.site_id' => 1,
        'analytics.matomo.token_auth' => 'geheim',
    ]);
}

/**
 * Ein gewoehnlicher Browser, der eine Seite aufruft - sonst greifen die
 * Bot-Erkennung oder der Navigationsfilter.
 *
 * @return array<string, string>
 */
function alsLeser(): array
{
    return [
        'User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15',
        'Sec-Fetch-Mode' => 'navigate',
        'Sec-Fetch-Dest' => 'document',
    ];
}

/**
 * Liest die Werte aus einem eingereihten Job.
 *
 * @return array<string, mixed>
 */
function jobDaten(SendMatomoPageView $job): array
{
    return (array) (fn () => get_object_vars($this))->call($job);
}

it('reiht den seitenaufruf ein, statt ihn synchron zu senden', function (): void {
    // Der Kern: ein langsames Matomo darf die Auslieferung nie verzoegern.
    Queue::fake();
    messungAn();

    $this->withHeaders(alsLeser())->get('/')->assertOk();

    Queue::assertPushed(SendMatomoPageView::class, 1);
});

it('reiht nichts ein, wenn widersprochen wurde', function (): void {
    Queue::fake();
    messungAn();

    $this->withHeaders(alsLeser())
        ->withCookie(AnalyticsOptOut::cookieName(), 'aus')
        ->get('/')
        ->assertOk();

    Queue::assertNothingPushed();
});

it('reiht nichts ein, wenn der schalter aus ist', function (): void {
    Queue::fake();
    config(['analytics.enabled' => false, 'analytics.matomo.url' => 'https://analytics.klatxt.de']);

    $this->withHeaders(alsLeser())->get('/')->assertOk();

    Queue::assertNothingPushed();
});

it('achtet do-not-track', function (): void {
    // Ein Signal, das man auswerten kann, aber ignoriert, ist schlimmer als
    // keines.
    Queue::fake();
    messungAn();

    $this->withHeaders(alsLeser() + ['DNT' => '1'])->get('/')->assertOk();

    Queue::assertNothingPushed();
});

it('haelt bots aus dem nutzer-reporting heraus', function (): void {
    // F8: getrennt auswerten, nicht mitzaehlen. Die getrennte Auswertung
    // laeuft ueber die Server-Logfiles, nicht ueber Matomo.
    Queue::fake();
    messungAn();

    foreach ([
        'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
        'Mozilla/5.0 (compatible; ClaudeBot/1.0)',
        'curl/8.4.0',
        '',
    ] as $agent) {
        $this->withHeaders(['User-Agent' => $agent])->get('/');
    }

    // Nicht "gar kein Job": seit dem 16. August 2026 bekommt ein erkannter
    // Crawler eine Zeile im eigenen Bot-Log (F8/F9). Was hier nicht passieren
    // darf, ist die Zaehlung als Lesender.
    Queue::assertNotPushed(SendMatomoPageView::class);

    // Googlebot und ClaudeBot stehen in der Crawler-Liste, curl und der leere
    // Agent nicht - die sind Bots, aber keine benannten.
    Queue::assertPushed(LogCrawlerVisit::class, 2);
});

it('zaehlt weder handlungen noch fehlseiten noch xml', function (): void {
    Queue::fake();
    messungAn();

    // Ein POST ist eine Handlung, kein Seitenaufruf.
    $this->withHeaders(alsLeser())->post(route('settings.update'), ['messung' => 'aus']);

    // Ein 404 ist kein Besuch.
    $this->withHeaders(alsLeser())->get('/gibt-es-nicht')->assertNotFound();

    // Und eine Sitemap ist keine gelesene Seite.
    $this->withHeaders(alsLeser())->get('/sitemap.xml')->assertOk();

    Queue::assertNothingPushed();
});

it('schickt keinen beitragstext und keinen titel mit', function (): void {
    // Was jemand schreibt, gehoert nicht in ein Analysewerkzeug - auch nicht
    // in ein eigenes.
    Http::fake();
    messungAn();

    $nutzer = User::factory()->create();
    $beitrag = Post::factory()->for($nutzer)->create([
        'title' => 'Anwohnerparken ist Umverteilung nach oben',
        'body' => str_repeat('Ein hinreichend langer Text mit einem Kellerabteil darin. ', 5),
        'published_at' => now(),
    ]);

    (new SendMatomoPageView(
        url: $beitrag->canonicalUrl(),
        title: 'beitrag/'.$beitrag->slug,
        referrer: null,
        maskedIp: '203.0.0.0',
        userAgent: 'Mozilla/5.0',
        language: 'de',
    ))->handle();

    Http::assertSent(function ($anfrage) use ($beitrag): bool {
        $inhalt = (string) $anfrage->body();

        expect($inhalt)->not->toContain('Kellerabteil')
            ->and($inhalt)->not->toContain('Umverteilung')
            ->and($inhalt)->not->toContain(rawurlencode($beitrag->title))

            // Kein Nutzerschluessel, keine Custom Dimensions, keine Events.
            ->and($inhalt)->not->toContain('uid=')
            ->and($inhalt)->not->toContain('dimension')
            ->and($inhalt)->not->toContain('e_c=');

        // Der Slug dagegen schon - er steht ohnehin in der Adresszeile.
        return str_contains($inhalt, rawurlencode($beitrag->slug));
    });
});

it('kuerzt die adresse, bevor sie den server verlaesst', function (): void {
    Http::fake();
    messungAn();

    (new SendMatomoPageView(
        url: 'https://klatxt.de/',
        title: 'posts.index',
        referrer: null,
        maskedIp: '203.0.0.0',
        userAgent: 'Mozilla/5.0',
        language: 'de',
    ))->handle();

    Http::assertSent(fn ($anfrage): bool => str_contains((string) $anfrage->body(), 'cip=203.0.0.0'));
});

it('laesst die auslieferung unberuehrt, wenn matomo nicht erreichbar ist', function (): void {
    // E2: kein stiller Abbruch - aber auch keine Nutzerauswirkung. Wer die
    // Seite gelesen hat, ist laengst weiter; die Messung ist nicht sein
    // Anliegen.
    $log = Log::spy();
    Http::fake(fn () => throw new ConnectionException('Connection refused'));
    messungAn();

    $antwort = $this->withHeaders(alsLeser())->get('/');

    $antwort->assertOk();

    (new SendMatomoPageView(
        url: 'https://klatxt.de/',
        title: 'posts.index',
        referrer: null,
        maskedIp: '203.0.0.0',
        userAgent: 'Mozilla/5.0',
        language: 'de',
    ))->handle();

    // Protokolliert, damit es auffaellt.
    $log->shouldHaveReceived('warning')
        ->withArgs(fn (string $meldung, array $kontext): bool => str_contains($meldung, 'Matomo')
            // Und ohne personenbezogene Daten (A11): keine IP, kein
            // User-Agent im Logeintrag.
            && ! isset($kontext['ip'], $kontext['cip'], $kontext['ua']));
});

it('liefert weder matomo.js noch einen google-schnipsel aus', function (): void {
    messungAn();

    $html = $this->withHeaders(alsLeser())->get('/')->getContent();

    expect($html)->not->toContain('matomo.js')
        ->and($html)->not->toContain('analytics.klatxt.de')
        ->and($html)->not->toContain('googletagmanager.com')
        ->and($html)->not->toContain('_paq');
});

it('bietet den widerspruch ohne konto und ohne javascript an', function (): void {
    messungAn();

    // Offen fuer alle, nicht hinter der Anmeldung.
    $this->get(route('settings.show'))
        ->assertOk()
        ->assertSee('zählung abschalten')
        ->assertSee('action="'.route('settings.update').'"', false);

    $antwort = $this->post(route('settings.update'), ['messung' => 'aus']);

    $cookie = null;

    foreach ($antwort->headers->getCookies() as $kandidat) {
        if ($kandidat->getName() === AnalyticsOptOut::cookieName()) {
            $cookie = $kandidat;
        }
    }

    expect($cookie)->not->toBeNull();
});

it('haelt die einstellungsseite aus dem index heraus', function (): void {
    // F6: eine Einstellungsseite ist kein Inhalt.
    messungAn();

    $this->get(route('settings.show'))
        ->assertSee('<meta name="robots" content="noindex, follow">', false);
});

it('nimmt keine erfundene entscheidung an', function (): void {
    $this->post(route('settings.update'), ['messung' => 'vielleicht'])
        ->assertSessionHasErrors('messung');
});

it('schickt den suchbegriff nicht mit', function (): void {
    // Der Suchbegriff steht im Parameter q und ist Nutzertext - noch dazu
    // unveroeffentlichter. Das Suchformular haelt ihn ausdruecklich aus den
    // Serverlogs heraus; ihn an ein Analysewerkzeug zu schicken hoebe genau
    // das auf.
    Queue::fake();
    messungAn();

    $this->withHeaders(alsLeser())->get('/suche?q=schulden+meiner+mutter')->assertOk();

    Queue::assertPushed(function (SendMatomoPageView $job): bool {
        $daten = (array) (fn () => get_object_vars($this))->call($job);

        expect($daten['url'])->toBe('http://localhost/suche')
            ->not->toContain('schulden')
            ->not->toContain('q=');

        return true;
    });
});

it('laesst sortier- und seitenparameter weg', function (): void {
    // Laut F1 erzeugen sie keine eigene Seite, sondern dieselbe Liste in
    // anderer Reihenfolge - ihr Canonical zeigt auf die parameterlose Form.
    Queue::fake();
    messungAn();

    $this->withHeaders(alsLeser())->get('/?sort=like&seite=3')->assertOk();

    Queue::assertPushed(function (SendMatomoPageView $job): bool {
        $daten = (array) (fn () => get_object_vars($this))->call($job);

        expect($daten['url'])->toBe('http://localhost');

        return true;
    });
});

it('zaehlt nur navigationen eines browsers', function (): void {
    // Oktober 2026: rund 99 Prozent der Zaehlung kamen von einem Client mit
    // unauffaelligem User-Agent ("Chrome 112 auf Linux"), alle 30 Sekunden,
    // ohne Referrer. Am User-Agent war er nicht zu erkennen - an den
    // fehlenden Sec-Fetch-Kopfzeilen schon.
    Queue::fake();
    messungAn();

    $browser = alsLeser()['User-Agent'];

    // Kopfzeilen je Aufruf und nicht ueber withHeaders: die bleiben fuer
    // alle folgenden Aufrufe stehen und wuerden sich hier addieren.

    // Ganz ohne Fetch-Metadaten: Monitor, Skript, einfacher Scraper.
    $this->get('/', ['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/112.0.0.0 Safari/537.36'])
        ->assertOk();

    // Nur eine der beiden Kopfzeilen.
    $this->get('/', ['User-Agent' => $browser, 'Sec-Fetch-Mode' => 'navigate']);
    $this->get('/', ['User-Agent' => $browser, 'Sec-Fetch-Dest' => 'document']);

    // Ein Abruf aus einem Skript oder ein eingebetteter Rahmen ist kein
    // Seitenaufruf.
    $this->get('/', ['User-Agent' => $browser, 'Sec-Fetch-Mode' => 'cors', 'Sec-Fetch-Dest' => 'empty']);
    $this->get('/', ['User-Agent' => $browser, 'Sec-Fetch-Mode' => 'navigate', 'Sec-Fetch-Dest' => 'iframe']);

    // Vorabgeladen ist nicht gelesen.
    $this->get('/', alsLeser() + ['Sec-Purpose' => 'prefetch;prerender']);
    $this->get('/', alsLeser() + ['Purpose' => 'prefetch']);

    Queue::assertNotPushed(SendMatomoPageView::class);

    // Und die Gegenprobe: derselbe Aufruf mit beiden Kopfzeilen zaehlt.
    $this->get('/', alsLeser())->assertOk();

    Queue::assertPushed(SendMatomoPageView::class, 1);
});

it('liest die fetch-metadaten ohne ruecksicht auf schreibweise', function (): void {
    Queue::fake();
    messungAn();

    $this->withHeaders([
        'User-Agent' => alsLeser()['User-Agent'],
        'Sec-Fetch-Mode' => 'Navigate',
        'Sec-Fetch-Dest' => 'DOCUMENT',
    ])->get('/')->assertOk();

    Queue::assertPushed(SendMatomoPageView::class, 1);
});

it('protokolliert crawler auch ohne fetch-metadaten', function (): void {
    // Das Crawler-Log (F8/F9) steht vor jeder Bedingung der Zaehlung und
    // braucht keine Sec-Fetch-Kopfzeilen - Crawler schicken sie nicht.
    Queue::fake();
    messungAn();

    $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'])
        ->get('/');

    Queue::assertPushed(LogCrawlerVisit::class, 1);
    Queue::assertNotPushed(SendMatomoPageView::class);
});

it('zaehlt nur auf dem kanonischen host', function (): void {
    // mittwalds p-dlpp78.project.space ist kein Ort, an dem jemand liest.
    // Hier ohne Umleitung, damit die Seite tatsaechlich ausgeliefert wird
    // und nur die Zaehlung geprueft ist.
    Queue::fake();
    messungAn();
    config(['app.url' => 'https://klatxt.de', 'seo.canonical_host.redirect' => false]);

    $this->withHeaders(alsLeser())->get('https://p-dlpp78.project.space/')->assertOk();
    $this->withHeaders(alsLeser())->get('https://www.klatxt.de/');

    Queue::assertNotPushed(SendMatomoPageView::class);

    $this->withHeaders(alsLeser())->get('https://klatxt.de/')->assertOk();

    Queue::assertPushed(SendMatomoPageView::class, 1);
});

it('kuerzt ipv4 um zwei bytes', function (): void {
    // Zwei Bytes bleiben stehen: genug fuer das Land, zu wenig fuer einen
    // Anschluss. Mit nur einem Byte hat Matomo die Herkunft geraten.
    Queue::fake();
    messungAn();

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.42'])
        ->withHeaders(alsLeser())
        ->get('/')
        ->assertOk();

    Queue::assertPushed(function (SendMatomoPageView $job): bool {
        return jobDaten($job)['maskedIp'] === '198.51.0.0';
    });
});

it('kuerzt ipv6 auf die ersten 48 bit', function (string $adresse, string $gekuerzt): void {
    Queue::fake();
    messungAn();

    $this->withServerVariables(['REMOTE_ADDR' => $adresse])
        ->withHeaders(alsLeser())
        ->get('/')
        ->assertOk();

    Queue::assertPushed(function (SendMatomoPageView $job) use ($gekuerzt): bool {
        return jobDaten($job)['maskedIp'] === $gekuerzt;
    });
})->with([
    'ausgeschrieben' => ['2001:0db8:abcd:0012:3456:789a:bcde:f012', '2001:db8:abcd::'],
    // Die verkuerzte Textform ist der Grund, warum bitweise gekuerzt wird:
    // ueber die Gruppen gezaehlt waere hier "2001:db8::1" die dritte Gruppe.
    'verkuerzt' => ['2001:db8::1', '2001:db8::'],
]);
