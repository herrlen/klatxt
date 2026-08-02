<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

/*
 * Waechter ueber das Design-System.
 *
 * Diese Tests pruefen keine Gestaltung - Geschmack laesst sich nicht
 * testen. Sie pruefen die Regeln, die sonst still erodieren: dass Farben
 * ueber Tokens laufen, dass nichts von aussen nachgeladen wird und dass
 * die Marke bleibt, wie sie festgelegt wurde.
 */

/** Alle Dateien unter resources/, ohne die veroeffentlichten Fremdvorlagen. */
function gestaltungsdateien(): array
{
    return collect(File::allFiles(resource_path()))
        ->reject(fn ($datei): bool => str_contains($datei->getPathname(), '/vendor/'))
        ->all();
}

/**
 * Inhalt ohne Kommentare. Ein Kommentar, der einen Token oder eine Farbe
 * nur beschreibt, ist keine Verwendung - sonst waere jede Erklaerung ein
 * Testfehler.
 */
function ohneKommentare(string $inhalt): string
{
    return (string) preg_replace(
        ['#/\*.*?\*/#s', '#\{\{--.*?--\}\}#s'],
        '',
        $inhalt
    );
}

it('haelt farbwerte ausschliesslich in tokens.css', function (): void {
    // tokens.css ist die einzige Datei, in der ein Hexcode stehen darf.
    // Ueberall sonst laeuft Farbe ueber var(--token) - sonst driften die
    // Werte auseinander, und niemand merkt es, bis zwei Blautoene
    // nebeneinanderstehen.
    $treffer = [];

    foreach (gestaltungsdateien() as $datei) {
        if ($datei->getFilename() === 'tokens.css') {
            continue;
        }

        // Hexcodes mit 3, 4, 6 oder 8 Stellen. Die Wortgrenze davor
        // verhindert Treffer auf HTML-Entities wie &#9650;.
        preg_match_all(
            '/(?<![\w&])#(?:[0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{3,4})\b/',
            ohneKommentare($datei->getContents()),
            $funde
        );

        foreach ($funde[0] as $fund) {
            $treffer[] = $datei->getRelativePathname().': '.$fund;
        }
    }

    expect($treffer)->toBe([], "Harte Farbwerte gefunden - gehoeren nach tokens.css:\n".implode("\n", $treffer));
});

it('kennt jeden token, den die oberflaeche verwendet', function (): void {
    // Ein var(--nichtvorhanden) faellt im Browser nicht auf: die Regel
    // wird still verworfen und die Schrift bleibt schwarz auf weiss.
    $tokens = [];
    preg_match_all(
        '/^\s*(--[a-z0-9-]+):/m',
        File::get(resource_path('css/tokens.css')),
        $treffer
    );
    $tokens = $treffer[1];

    $verwendet = [];

    foreach (gestaltungsdateien() as $datei) {
        preg_match_all('/var\((--[a-z0-9-]+)/', ohneKommentare($datei->getContents()), $funde);
        $verwendet = array_merge($verwendet, $funde[1]);
    }

    expect(array_values(array_unique(array_diff($verwendet, $tokens))))->toBe([]);
});

it('laedt nichts von aussen nach', function (): void {
    // Das LG Muenchen I hat am 20.01.2022 (3 O 17493/20) Schadensersatz
    // zugesprochen, weil eine Seite Google Fonts dynamisch nachlud. Alles,
    // was extern nachgeladen wird, ist ein Datenschutzvorgang.
    //
    // Der Fall dort war ein Nachladen OHNE Einwilligung. Genau das bleibt
    // verboten - und deshalb bleibt diese Liste, wie sie ist. Ausgenommen
    // ist eine einzige Datei: das Analytics-Partial, das ueberhaupt erst
    // entsteht, wenn eine Einwilligung vorliegt. Dass es die einzige
    // Ausnahme ist und dass die Bedingung darin steht, prueft der Test
    // darunter - ohne ihn waere die Ausnahme ein Freibrief.
    $verboten = [
        'fonts.googleapis', 'fonts.gstatic', 'googleapis.com',
        'google-analytics', 'googletagmanager',
        'cdn.', 'unpkg.com', 'jsdelivr', 'cdnjs',
        '//use.typekit', 'bootstrapcdn',
    ];

    foreach (gestaltungsdateien() as $datei) {
        if ($datei->getRelativePathname() === 'views/partials/analytics.blade.php') {
            continue;
        }

        $inhalt = $datei->getContents();

        foreach ($verboten as $muster) {
            expect(str_contains($inhalt, $muster))->toBeFalse(
                "Externe Referenz '{$muster}' in {$datei->getRelativePathname()}"
            );
        }
    }
});

it('haelt die einzige externe quelle hinter der einwilligung', function (): void {
    // Die Ausnahme oben gilt fuer genau eine Datei, und sie gilt nur, weil
    // die Datei ohne Einwilligung nichts ausgibt. Faellt diese Bedingung
    // weg, faellt der Test - dann ist es kein bedingtes Nachladen mehr,
    // sondern das, was das Urteil oben meint.
    $partial = File::get(resource_path('views/partials/analytics.blade.php'));

    expect($partial)->toContain('AnalyticsConsent::allowsMeasurement(request())')

        // Die Mess-ID steht in der Konfiguration, nicht im Blade.
        ->and($partial)->not->toMatch('/G-[A-Z0-9]{8,}/')

        // Und die Werbeparameter bleiben denied - ohne Weg, sie zu heben.
        ->and($partial)->toContain("ad_storage: 'denied'")
        ->and($partial)->toContain("ad_user_data: 'denied'")
        ->and($partial)->toContain("ad_personalization: 'denied'")
        ->and(substr_count($partial, "'granted'"))->toBe(2);
});

it('haelt die hausschrift im projekt', function (): void {
    // Selbst gehostet heisst: die Dateien liegen hier, nicht bei IBM.
    foreach ([400, 500, 600] as $schnitt) {
        expect(File::exists(public_path("fonts/ibm-plex-mono-{$schnitt}.woff2")))->toBeTrue();
    }

    // Die SIL Open Font License verlangt, dass die Lizenz die Schrift
    // begleitet.
    expect(File::exists(public_path('fonts/LICENSE.txt')))->toBeTrue();

    $fonts = File::get(resource_path('css/fonts.css'));

    // Ohne swap steht die Seite bis zum Laden der Schrift leer da.
    expect(substr_count($fonts, 'font-display: swap'))->toBe(3)
        ->and($fonts)->toContain('/fonts/ibm-plex-mono-400.woff2');
});

it('setzt alles in einer einzigen schriftfamilie', function (): void {
    $css = File::get(resource_path('css/app.css'));

    // Es gibt genau einen Stack. Eine zweite font-family-Deklaration mit
    // eigenem Stack waere der Rueckfall in die Zweischriftigkeit.
    preg_match_all('/font-family:\s*([^;]+);/', $css, $treffer);

    foreach ($treffer[1] as $wert) {
        expect(trim($wert))->toBe('var(--mono)');
    }
});

it('haelt die wortmarke zweifarbig und klein', function (): void {
    $wortmarke = File::get(resource_path('views/components/wordmark.blade.php'));

    expect($wortmarke)->toContain('wordmark__dissent');

    $css = File::get(resource_path('css/app.css'));

    expect($css)->toContain('letter-spacing: var(--track-wordmark)')
        ->and($css)->toContain('text-transform: lowercase');
});

it('setzt den fokusring sichtbar und in agree', function (): void {
    // Ein entfernter Fokusring macht die Seite fuer die Tastatur
    // unbenutzbar - das faellt nur niemandem auf, der eine Maus hat.
    $css = File::get(resource_path('css/app.css'));

    expect($css)->toContain(':focus-visible')
        ->and($css)->toContain('outline: 2px solid var(--agree)')
        ->and($css)->not->toContain('outline: none')
        ->and($css)->not->toContain('outline: 0;');
});
