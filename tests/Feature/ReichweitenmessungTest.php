<?php

declare(strict_types=1);

use App\Support\AnalyticsConsent;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\File;

/*
 * Reichweitenmessung und Einwilligung.
 *
 * Der Kern dieser Datei ist ein einziger Satz: ohne Einwilligung steht kein
 * Google-Zeichen im Dokument. Nicht "lädt, sendet aber nicht" - gar nichts.
 * Alles Weitere hier prüft, dass sich dieser Zustand nicht auf einem Umweg
 * doch herstellen lässt.
 */

/** Setzt Schalter und Mess-ID, wie sie in Produktion stehen wuerden. */
function messungAn(): void
{
    config([
        'analytics.enabled' => true,
        'analytics.measurement_id' => 'G-248W42B6P1',
    ]);
}

/** Ein Einwilligungs-Cookie im Klartext, wie der Browser es zuruecksendet. */
function einwilligung(string $zustand, ?string $fassung = null): string
{
    return (string) json_encode([
        'state' => $zustand,
        'at' => '2026-08-02T12:00:00+00:00',
        'version' => $fassung ?? AnalyticsConsent::version(),
    ]);
}

it('laedt ohne einwilligung kein einziges google-zeichen', function (): void {
    messungAn();

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->not->toContain('googletagmanager.com')
        ->not->toContain('google-analytics')
        ->not->toContain('G-248W42B6P1')
        ->not->toContain('dataLayer')
        ->not->toContain('gtag');
});

it('fragt, solange nicht entschieden wurde', function (): void {
    messungAn();

    $this->get('/')
        ->assertSee('reichweitenmessung')
        ->assertSee('ablehnen')
        ->assertSee('zustimmen');
});

it('stellt ablehnen und zustimmen gleichwertig nebeneinander', function (): void {
    messungAn();

    $html = $this->get('/')->getContent();

    // Dieselbe Klasse, dieselbe Form - keine der beiden Antworten wiegt
    // optisch schwerer. Und ablehnen steht zuerst.
    expect(substr_count($html, 'class="button button--quiet consent__button"'))->toBe(2)
        ->and(strpos($html, 'value="denied"'))
        ->toBeLessThan(strpos($html, 'value="granted"'))

        // Kein vorausgewaehltes Haekchen, das man erst abwaehlen muesste.
        ->and($html)->not->toContain('checked');
});

it('laedt nach zustimmung, mit nonce und ohne werbeparameter', function (): void {
    messungAn();

    $html = $this->withCookie(AnalyticsConsent::cookieName(), einwilligung('granted'))
        ->get('/')
        ->assertOk()
        ->getContent();

    expect($html)->toContain('googletagmanager.com/gtag/js')
        ->and($html)->toContain('G-248W42B6P1')

        // Die Nonce steht am Skript und im Header - sonst fuehrt der
        // Browser den Block nicht aus.
        ->and($html)->toMatch('/<script nonce="[A-Za-z0-9]{24}">/')

        // Consent Mode v2: alles denied, nur analytics_storage gehoben.
        ->and($html)->toContain("gtag('consent', 'update', { analytics_storage: 'granted' })")
        ->and($html)->toContain("ad_storage: 'denied'")
        ->and($html)->toContain("ad_user_data: 'denied'")
        ->and($html)->toContain("ad_personalization: 'denied'")

        // Keine Werbefunktionen, keine Google-Signale.
        ->and($html)->toContain('allow_google_signals: false')
        ->and($html)->toContain('allow_ad_personalization_signals: false');
});

it('nimmt nach dem widerruf das skript wieder heraus', function (): void {
    messungAn();

    $antwort = $this->withCookie(AnalyticsConsent::cookieName(), einwilligung('granted'))
        ->post(route('analytics.consent'), ['entscheidung' => 'denied']);

    $antwort->assertRedirect();

    // Der Cookie traegt jetzt "denied", samt Zeitpunkt und Fassung.
    $cookie = null;

    foreach ($antwort->headers->getCookies() as $kandidat) {
        if ($kandidat->getName() === AnalyticsConsent::cookieName()) {
            $cookie = $kandidat;
        }
    }

    expect($cookie)->not->toBeNull();

    // Der Cookie geht verschluesselt hinaus - auch ein First-Party-Cookie
    // liegt bei klatxt nicht offen im Browser.
    $daten = json_decode(
        CookieValuePrefix::remove(decrypt((string) $cookie->getValue(), false)),
        true,
    );

    expect($daten['state'])->toBe('denied')
        ->and($daten['version'])->toBe(AnalyticsConsent::version())
        ->and($daten['at'])->not->toBeEmpty();

    // Und die Seite ist wieder frei davon.
    $html = $this->withCookie(AnalyticsConsent::cookieName(), einwilligung('denied'))
        ->get('/')
        ->getContent();

    expect($html)->not->toContain('googletagmanager.com')
        ->and($html)->not->toContain('G-248W42B6P1')

        // Und wird nicht erneut gefragt - eine Ablehnung ist eine Antwort.
        ->and($html)->not->toContain('consent__button');
});

it('laedt nichts, wenn der schalter aus ist - egal was im cookie steht', function (): void {
    config(['analytics.enabled' => false, 'analytics.measurement_id' => 'G-248W42B6P1']);

    $html = $this->withCookie(AnalyticsConsent::cookieName(), einwilligung('granted'))
        ->get('/')
        ->getContent();

    expect($html)->not->toContain('googletagmanager.com')
        ->and($html)->not->toContain('G-248W42B6P1')

        // Auch nicht gefragt und kein Widerrufsschalter: es gibt nichts zu
        // widerrufen.
        ->and($html)->not->toContain('consent__button')
        ->and($html)->not->toContain('messung widerrufen');
});

it('laedt nichts ohne mess-id, auch mit schalter und einwilligung', function (): void {
    config(['analytics.enabled' => true, 'analytics.measurement_id' => null]);

    $html = $this->withCookie(AnalyticsConsent::cookieName(), einwilligung('granted'))
        ->get('/')
        ->getContent();

    expect($html)->not->toContain('googletagmanager.com');
});

it('laesst eine einwilligung zur alten fassung verfallen', function (): void {
    messungAn();

    // Aendert sich der Text, gilt die Zustimmung zum alten nicht weiter.
    $html = $this->withCookie(AnalyticsConsent::cookieName(), einwilligung('granted', '0.9'))
        ->get('/')
        ->getContent();

    expect($html)->not->toContain('googletagmanager.com')

        // Sie zaehlt als "noch nicht entschieden", nicht als Ablehnung -
        // es wird neu gefragt.
        ->and($html)->toContain('consent__button');
});

it('bietet den widerruf im fuss jeder seite an', function (): void {
    messungAn();

    $html = $this->withCookie(AnalyticsConsent::cookieName(), einwilligung('granted'))
        ->get('/')
        ->getContent();

    // Art. 7 Abs. 3 DSGVO: so einfach wie die Erteilung. Ein Formular, ein
    // Knopf, kein Zwischenschritt.
    expect($html)->toContain('messung widerrufen')
        ->and($html)->toContain('action="'.route('analytics.consent').'"');
});

it('nimmt keine erfundene entscheidung an', function (): void {
    messungAn();

    $this->post(route('analytics.consent'), ['entscheidung' => 'vielleicht'])
        ->assertSessionHasErrors('entscheidung');
});

it('setzt die csp mit nonce und ohne unsafe-inline fuer skripte', function (): void {
    $csp = (string) $this->get('/')->headers->get('Content-Security-Policy');

    expect($csp)->toContain("default-src 'self'")
        ->and($csp)->toMatch("/script-src 'self' 'nonce-[A-Za-z0-9]{24}'/")
        ->and($csp)->toContain("object-src 'none'")
        ->and($csp)->toContain("frame-ancestors 'none'");

    // 'unsafe-inline' steht ausschliesslich bei style-src - ein Attribut
    // kann Layout verschieben, aber keinen Code ausfuehren.
    expect(substr_count($csp, "'unsafe-inline'"))->toBe(1);

    preg_match('/script-src[^;]*/', $csp, $treffer);
    expect($treffer[0])->not->toContain("'unsafe-inline'");
});

it('nennt die google-quellen erst, wenn die messung eingeschaltet ist', function (): void {
    // Aus: Google taucht in keinem Header auf.
    config(['analytics.enabled' => false]);

    $csp = (string) $this->get('/')->headers->get('Content-Security-Policy');

    expect($csp)->not->toContain('googletagmanager.com')
        ->and($csp)->not->toContain('google-analytics.com');

    // An: jede Quelle einzeln, nichts pauschal.
    messungAn();

    $csp = (string) $this->get('/')->headers->get('Content-Security-Policy');

    expect($csp)->toContain('script-src')
        ->and($csp)->toContain('https://www.googletagmanager.com')
        ->and($csp)->toContain('https://*.google-analytics.com')
        ->and($csp)->toContain('https://*.analytics.google.com')
        ->and($csp)->toContain('https://*.googletagmanager.com')

        // Kein Platzhalter, der alles durchlaesst.
        ->and($csp)->not->toContain(' *;')
        ->and($csp)->not->toContain('https: ');
});

it('setzt die uebrigen schutz-header', function (): void {
    $antwort = $this->get('/');

    expect($antwort->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($antwort->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin')
        ->and($antwort->headers->get('X-Frame-Options'))->toBe('DENY');
});

it('haengt keine csp an eine sitemap', function (): void {
    // Ein Header mit Skriptregeln auf einer XML-Datei kostet nur Bytes.
    expect($this->get('/sitemap.xml')->headers->get('Content-Security-Policy'))->toBeNull();
});

it('nennt die messung in der datenschutzerklaerung, sobald es sie gibt', function (): void {
    // Ein Abschnitt ueber eine Verarbeitung, die nicht stattfindet, ist
    // keine Vorsicht, sondern eine falsche Angabe - und umgekehrt.
    config(['analytics.enabled' => false]);

    $aus = $this->get(route('legal.datenschutz'))->getContent();

    expect($aus)->not->toContain('google analytics')
        ->and($aus)->toContain('beim aufruf einer seite gehen anfragen ausschließlich an diese');

    messungAn();

    $an = $this->get(route('legal.datenschutz'))->getContent();

    expect($an)->toContain('google ireland limited')
        ->and($an)->toContain('art. 6 abs. 1 lit. a dsgvo')
        ->and($an)->toContain('§ 25 abs. 1 tdddg')
        ->and($an)->toContain('widerruf')
        ->and($an)->toContain('data privacy framework')

        // Und die Zusicherung "nur eigene Domain" steht nicht mehr
        // unbedingt da (E7).
        ->and($an)->toContain('außer der oben genannten reichweitenmessung');
});

it('haelt beitragsinhalte aus der messung heraus', function (): void {
    // Was gemessen wird, ist Reichweite - nicht das, was jemand schreibt.
    $partial = file_get_contents(resource_path('views/partials/analytics.blade.php'));

    foreach (['title', 'body', 'comment', 'pseudonym', 'email'] as $feld) {
        expect($partial)->not->toContain('$post->'.$feld)
            ->and($partial)->not->toContain('$comment->'.$feld);
    }

    // Keine eigenen Events und keine Custom Dimensions - der Block
    // konfiguriert und laedt, mehr nicht.
    expect($partial)->not->toContain("gtag('event'")
        ->not->toContain('custom_map')
        ->not->toContain('user_id');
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
