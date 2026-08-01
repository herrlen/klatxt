<?php

declare(strict_types=1);

use App\Support\Contrast;

/*
 * Die Kontrastrechnung.
 *
 * Sie steht hier und nicht im Befehl, weil Kontrast die eine Gestaltungsfrage
 * ist, bei der Geschmack nicht zaehlt - und weil eine Rechnung, die niemand
 * prueft, beim naechsten Farbwechsel still falsch wird.
 */

it('rechnet die bekannten grenzfaelle richtig', function (): void {
    // Schwarz auf Weiss ist das Maximum, das die Formel hergibt.
    expect(Contrast::ratio('#000000', '#FFFFFF'))->toBe(21.0);

    // Dieselbe Farbe hat keinen Kontrast zu sich selbst.
    expect(Contrast::ratio('#14171B', '#14171B'))->toBe(1.0);

    // Die Reihenfolge darf nichts aendern: das Verhaeltnis ist symmetrisch.
    expect(Contrast::ratio('#FFFFFF', '#767676'))
        ->toBe(Contrast::ratio('#767676', '#FFFFFF'));
});

it('trifft den WCAG-grenzwert von 4,5 zu 1', function (): void {
    // #767676 auf Weiss ist das kanonische Beispiel fuer knapp bestandenes
    // AA - es taucht in Googles wie in W3Cs Dokumentation auf.
    expect(Contrast::ratio('#767676', '#FFFFFF'))->toBeGreaterThanOrEqual(4.5)
        ->and(Contrast::ratio('#777777', '#FFFFFF'))->toBeLessThan(4.5);
});

it('versteht die kurzschreibweise', function (): void {
    expect(Contrast::ratio('#000', '#FFF'))->toBe(21.0)
        ->and(Contrast::ratio('fff', '#FFFFFF'))->toBe(1.0);
});

it('weist an, was kein hexwert ist', function (): void {
    // Lieber laut scheitern als eine erfundene Zahl zurueckgeben: ein
    // Kontrastwert, den niemand nachrechnet, ist schlimmer als keiner.
    expect(fn () => Contrast::ratio('rebeccapurple', '#FFFFFF'))
        ->toThrow(InvalidArgumentException::class);
});

it('gewichtet gruen staerker als blau', function (): void {
    // Die Leuchtdichte ist keine Mittelung der Kanaele. Reines Gruen ist
    // deutlich heller als reines Blau, obwohl beide denselben Hexabstand zu
    // Schwarz haben - genau deshalb laesst sich Kontrast nicht schaetzen.
    expect(Contrast::luminance('#00FF00'))
        ->toBeGreaterThan(Contrast::luminance('#0000FF'));
});
