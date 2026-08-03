<?php

declare(strict_types=1);

use App\Models\Vote;
use App\Support\Contest;

/*
 * Die Schwellen aus docs/design-spec.md, jeweils an ihrer Grenze geprueft.
 * Genau dafuer steht die Logik in einer eigenen Klasse und nicht im
 * Blade-Template.
 */

it('leitet die einordnung aus der abweichung von 50 prozent ab', function (int $agree, int $dissent, string $label): void {
    expect(Contest::label($agree, $dissent))->toBe($label);
})->with([
    // Genau 50/50 - der interessanteste Fall, Abweichung 0.
    'ausgeglichen' => [50, 50, 'stark umstritten'],

    // Abweichung genau 6 Punkte: noch stark umstritten.
    'grenze stark umstritten' => [56, 44, 'stark umstritten'],

    // Abweichung 7 Punkte: eine Stufe weiter.
    'knapp darueber' => [57, 43, 'umstritten'],

    // Abweichung genau 15 Punkte.
    'grenze umstritten' => [65, 35, 'umstritten'],
    'knapp darueber wieder' => [66, 34, 'tendenz erkennbar'],

    // Abweichung genau 28 Punkte.
    'grenze tendenz' => [78, 22, 'tendenz erkennbar'],
    'darueber' => [79, 21, 'weitgehend einmütig'],

    // Die Extremfaelle.
    'einhellig zustimmend' => [100, 0, 'weitgehend einmütig'],
    'einhellig ablehnend' => [0, 100, 'weitgehend einmütig'],
]);

it('haengt nicht an der zahl der stimmen, sondern am verhaeltnis', function (): void {
    // 3 zu 3 und 300 zu 300 sind gleichermassen strittig. Wie viel
    // Beteiligung dahintersteckt, sagt der Umstritten-Wert, der die
    // Sortierung traegt - nicht diese Beschriftung.
    expect(Contest::label(3, 3))->toBe(Contest::label(300, 300));
});

it('behauptet ohne stimmen keine einmuetigkeit', function (): void {
    // "weitgehend einmuetig" bei null Stimmen waere eine Aussage ueber
    // eine Meinung, die es nicht gibt.
    expect(Contest::label(0, 0))->toBeNull()
        ->and(Contest::agreeShare(0, 0))->toBeNull()
        ->and(Contest::deviation(0, 0))->toBeNull()
        ->and(Contest::isStronglyContested(0, 0))->toBeFalse();
});

it('hebt nur die staerkste stufe farbig hervor', function (): void {
    expect(Contest::isStronglyContested(50, 50))->toBeTrue()
        ->and(Contest::isStronglyContested(56, 44))->toBeTrue()
        ->and(Contest::isStronglyContested(57, 43))->toBeFalse()
        ->and(Contest::isStronglyContested(90, 10))->toBeFalse();
});

it('leitet equal aus dem verhaeltnis ab, statt es abstimmen zu lassen', function (): void {
    // equal ist der dritte Bewertungswert - aber keiner, den jemand abgibt.
    // Wer "unentschieden" waehlen koennte, gaebe eine Stimme ohne Richtung ab;
    // der Balken misst aber Richtungen, nicht Teilnahme.
    expect(Contest::state(50, 50))->toBe(Vote::EQUAL)
        ->and(Contest::state(53, 47))->toBe(Vote::EQUAL)
        ->and(Contest::state(80, 20))->toBe(Vote::LIKE)
        ->and(Contest::state(20, 80))->toBe(Vote::DISLIKE);

    // Die Grenze ist dieselbe wie fuer "stark umstritten": sechs
    // Prozentpunkte um die Mitte. Ein zweiter Schwellenwert fuer denselben
    // Sachverhalt waere eine zweite Wahrheit.
    expect(Contest::state(56, 44))->toBe(Vote::EQUAL)
        ->and(Contest::state(57, 43))->toBe(Vote::LIKE);

    // Ohne Stimmen gibt es keinen Stand.
    expect(Contest::state(0, 0))->toBeNull();
});

it('nennt den widerspruch als satz, mit anteil und anzahl', function (): void {
    // Der zitierfaehige Satz unter der These. Aus der Sicht des Widerspruchs
    // formuliert, weil der Balken Umstrittenheit misst und nicht Beliebtheit.
    //
    // Zwei Angaben, nicht drei: die Einordnung stand bis zum 3. August 2026
    // am Satzende und brach die Zeile zwischen den beiden Bewertungsknoepfen
    // um. Sie kommt jetzt aus label() und wird vom Balken ausgeblendet
    // mitgegeben.
    expect(Contest::statement(38, 62))->toBe('62% widerspruch bei 100 bewertungen');

    // Einzahl, nicht "1 bewertungen".
    expect(Contest::statement(0, 1))->toBe('100% widerspruch bei 1 bewertung');

    // Der interessanteste Wert des Produkts, ausgeschrieben.
    expect(Contest::statement(50, 50))->toBe('50% widerspruch bei 100 bewertungen');

    // Ohne Stimmen keine Zahl - eine Null zu behaupten, wo keine Meinung
    // vorliegt, waere eine erfundene Zahl.
    expect(Contest::statement(0, 0))->toBeNull();
});

it('rechnet anteile auf zwei stellen genau', function (): void {
    expect(Contest::agreeShare(1, 2))->toBe(33.33)
        ->and(Contest::agreeShare(2, 1))->toBe(66.67);
});

it('nennt die seite, die vorn liegt', function (): void {
    // Entschieden am 2. August 2026: der Satz nannte vorher immer den
    // Widerspruchsanteil. Bei 11 Prozent Widerspruch begann die Zeile damit
    // mit dem Wort "widerspruch", obwohl vier Fuenftel zugestimmt hatten -
    // und trug seit der Einfaerbung auch noch die Farbe der Zustimmung.
    expect(Contest::statement(89, 11))->toStartWith('89% zustimmung')
        ->and(Contest::statement(11, 89))->toStartWith('89% widerspruch');
});

it('nennt beim ausgeglichenen stand weiter den widerspruch', function (): void {
    // Innerhalb der Sechs-Punkte-Mitte liegt niemand vorn. Eine Seite zu
    // nennen behauptete einen Vorsprung von hoechstens sechs Punkten als
    // Ergebnis - und genau dieser Stand ist der interessanteste.
    expect(Contest::statement(50, 50))->toStartWith('50% widerspruch')
        ->and(Contest::statement(53, 47))->toStartWith('47% widerspruch')
        ->and(Contest::statement(47, 53))->toStartWith('53% widerspruch');
});

it('nennt die seite, deren farbe der satz traegt', function (): void {
    // namedSide() ist nicht state(): beim ausgeglichenen Stand liegt niemand
    // vorn, genannt wird trotzdem der Widerspruchsanteil - und die Zeile
    // traegt die Farbe des Wortes, das in ihr steht.
    expect(Contest::namedSide(80, 20))->toBe(Vote::LIKE)
        ->and(Contest::namedSide(20, 80))->toBe(Vote::DISLIKE)
        ->and(Contest::namedSide(50, 50))->toBe(Vote::DISLIKE)
        ->and(Contest::namedSide(53, 47))->toBe(Vote::DISLIKE)
        ->and(Contest::namedSide(0, 0))->toBeNull();
});

it('haelt einordnung und sortierung unabhaengig vom wortlaut', function (): void {
    // Der Wortlaut dreht sich, die Bewertung der Strittigkeit nicht. Sonst
    // waere aus der Umstellung eine Produktaenderung geworden.
    expect(Contest::label(89, 11))->toBe('weitgehend einmütig')
        ->and(Contest::label(11, 89))->toBe('weitgehend einmütig')
        ->and(Contest::deviation(89, 11))->toBe(Contest::deviation(11, 89));
});
