<?php

declare(strict_types=1);

use App\Support\CookieRegistry;
use Illuminate\Support\Facades\File;

/**
 * Null Anfragen an fremde Hosts.
 *
 * Die Definition of Done aus Sprint 6 verlangt einen leeren Netzwerk-Tab.
 * Ein Test ist billiger als eine Sichtpruefung, die niemand wiederholt: er
 * schlaegt an, sobald jemand eine Schrift vom CDN einbindet oder ein
 * Vorschaubild von einer fremden Domain laedt.
 *
 * Der Grund ist nicht Aesthetik. Jede fremde Einbettung uebertraegt die
 * IP-Adresse der lesenden Person an einen Dritten - und genau daran haengt
 * die Frage, ob klatxt ohne Einwilligungsbanner auskommt.
 */
/**
 * @return list<string>
 */
function quelldateien(): array
{
    return collect([
        ...File::allFiles(resource_path('views')),
        ...File::allFiles(resource_path('css')),
        ...File::allFiles(resource_path('js')),
    ])->map(fn ($datei): string => $datei->getPathname())->all();
}

it('bindet nichts von einem fremden host ein', function (): void {
    /*
     * Die Liste ist absichtlich breiter als das, was heute vorkommen
     * koennte: sie soll den Griff zum naechstliegenden CDN abfangen, bevor
     * er im Diff untergeht.
     */
    $verboten = [
        'fonts.googleapis.com',
        'fonts.gstatic.com',
        'ajax.googleapis.com',
        'google-analytics.com',
        'googletagmanager.com',
        'cdn.jsdelivr.net',
        'unpkg.com',
        'cdnjs.cloudflare.com',
        'code.jquery.com',
        'bootstrapcdn.com',
        'use.typekit.net',
        'platform.twitter.com',
        'connect.facebook.net',
        'youtube.com/embed',
        'gravatar.com',
    ];

    $treffer = [];

    foreach (quelldateien() as $pfad) {
        $inhalt = (string) File::get($pfad);

        foreach ($verboten as $host) {
            if (str_contains($inhalt, $host)) {
                $treffer[] = basename($pfad).' → '.$host;
            }
        }
    }

    expect($treffer)->toBe([]);
});

it('laedt auch keine unbekannte fremde adresse aus einem attribut', function (): void {
    /*
     * Die schwarze Liste oben faengt nur, was jemand vorher gedacht hat.
     * Diese Pruefung faengt jede absolute Adresse in src, href oder url()
     * - und laesst nur durch, was zur eigenen Domain gehoert oder in einem
     * Kommentar bzw. einer Auszeichnung steht.
     */
    $erlaubt = [
        'schema.org',        // Microdata-Vokabular, wird nicht geladen
        'www.w3.org',        // SVG-Namensraum, wird nicht geladen
        'klatxt.de',
        'example.org',       // Platzhalter in Hinweistexten
        'example.com',
    ];

    $treffer = [];

    foreach (quelldateien() as $pfad) {
        $inhalt = (string) File::get($pfad);

        preg_match_all(
            '#(?:src|href)\s*=\s*["\']https?://([^/"\'\s]+)|url\(\s*["\']?https?://([^/"\')\s]+)#i',
            $inhalt,
            $funde,
        );

        $hosts = array_filter([...$funde[1], ...$funde[2]]);

        foreach ($hosts as $host) {
            $bekannt = collect($erlaubt)->contains(fn (string $eigen): bool => str_contains($host, $eigen));

            if (! $bekannt) {
                $treffer[] = basename($pfad).' → '.$host;
            }
        }
    }

    expect($treffer)->toBe([]);
});

it('setzt kein cookie, das nicht technisch notwendig waere', function (): void {
    // Kippt, sobald jemand ein Cookie in die Registry eintraegt, das nicht
    // unter § 25 Abs. 2 TDDDG faellt - dann braucht klatxt ein
    // Einwilligungsbanner, und das soll vor dem Merge auffallen.
    expect(CookieRegistry::bannerFree())->toBeTrue();
});

it('schreibt den cookie-nachweis, statt ihn von hand zu pflegen', function (): void {
    $ziel = 'storage/framework/testing/cookie-audit.md';

    $this->artisan('legal:cookie-audit', ['--pfad' => $ziel])->assertSuccessful();

    $inhalt = (string) File::get(base_path($ziel));

    expect($inhalt)->toContain('§ 25 Abs. 2 TDDDG')
        ->and($inhalt)->toContain('Kein Einwilligungsbanner erforderlich.');

    foreach (CookieRegistry::all() as $cookie) {
        expect($inhalt)->toContain($cookie['name']);
    }

    File::delete(base_path($ziel));
});
