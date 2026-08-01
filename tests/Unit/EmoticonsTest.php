<?php

declare(strict_types=1);

use App\Support\Emoticons;

/*
 * Die einzige Stelle, an der klatxt eingegebenen Text verändert. Genau
 * deshalb steht hier mehr über das, was NICHT umgewandelt wird, als über
 * das, was umgewandelt wird.
 */

it('wandelt getippte kürzel in emojis', function (string $eingabe, string $erwartet): void {
    expect(Emoticons::render($eingabe))->toBe($erwartet);
})->with([
    'am satzende' => ['das sehe ich auch so :)', 'das sehe ich auch so 🙂'],
    'mitten im satz' => ['naja :( aber gut', 'naja 🙁 aber gut'],
    'mit nase' => ['stimmt :-)', 'stimmt 🙂'],
    'zwinkern' => ['klar ;)', 'klar 😉'],
    'herz' => ['dafür <3', 'dafür ❤️'],
    'vor einem punkt' => ['schade :(.', 'schade 🙁.'],
    'vor einem komma' => ['tja :|, sei es drum', 'tja 😐, sei es drum'],
    'mehrere' => [':) und :(', '🙂 und 🙁'],
]);

it('lässt in adressen und zahlen alles stehen', function (string $eingabe): void {
    // Ohne Wortgrenze wäre jede URL mit Doppelpunkt betroffen - und eine
    // zerschossene Quellenangabe ist schlimmer als ein fehlendes Emoji.
    expect(Emoticons::render($eingabe))->toBe($eingabe);
})->with([
    'adresse mit schrägstrich' => ['siehe http://example.org/:) weiter'],
    'zeitangabe' => ['um 12:00 Uhr'],
    'ohne leerraum davor' => ['abc:)def'],
    'doppelpunkt allein' => ['fazit: das war es'],
    'verhältnis' => ['das steht 3:1'],
]);

it('rührt normalen text nicht an', function (): void {
    $text = "Ein Beitrag über Städte, Bäume und Straßen.\nMit Umbruch und 62 Zeichen.";

    expect(Emoticons::render($text))->toBe($text);
});

it('schleust kein markup ein', function (): void {
    // Die Umwandlung läuft nach dem Escapen und darf ausschließlich
    // Zeichen einfügen. Ein Kürzel, das zu einem Tag würde, wäre eine
    // Sicherheitslücke.
    $ergebnis = Emoticons::render(e('<script>alert(1)</script> :)'));

    expect($ergebnis)->not->toContain('<script>')
        ->and($ergebnis)->toContain('&lt;script&gt;')
        ->and($ergebnis)->toContain('🙂');
});

it('zaehlt ein emoji als ein zeichen', function (): void {
    // Die Längenprüfung läuft über mb_strlen - ein Emoji darf nicht
    // vier Zeichen des Kontingents fressen.
    expect(mb_strlen('🙂'))->toBe(1)
        ->and(mb_strlen(Emoticons::render('ok :)')))->toBe(4);
});

it('nennt beispiele fuer den hinweis unter dem feld', function (): void {
    $beispiele = Emoticons::examples();

    expect($beispiele)->not->toBeEmpty();

    foreach ($beispiele as $kuerzel => $emoji) {
        expect(Emoticons::render($kuerzel))->toBe($emoji);
    }
});
