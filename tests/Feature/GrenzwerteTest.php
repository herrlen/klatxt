<?php

declare(strict_types=1);

use App\Models\Post;
use App\Models\User;
use App\Validation\ContentRules;
use Illuminate\Support\Facades\Validator;

/*
 * Die Textlaengen an ihren Grenzen. Jeweils der Wert direkt unterhalb,
 * das Minimum, das Maximum und der Wert direkt darueber.
 *
 * Diese Regeln gelten serverseitig - die Zaehler im Formular sind Komfort,
 * kein Schutz.
 */

function passt(array $daten, array $regeln): bool
{
    return ! Validator::make($daten, $regeln)->fails();
}

dataset('titel', [
    'ein Zeichen zu kurz' => [14, false],
    'genau die Mindestlaenge' => [15, true],
    'genau die Hoechstlaenge' => [120, true],
    'ein Zeichen zu lang' => [121, false],
]);

dataset('beitrag', [
    'ein Zeichen zu kurz' => [199, false],
    'genau die Mindestlaenge' => [200, true],
    'genau die Hoechstlaenge' => [5000, true],
    'ein Zeichen zu lang' => [5001, false],
]);

dataset('kommentar', [
    'ein Zeichen zu kurz' => [2, false],
    'genau die Mindestlaenge' => [3, true],
    'genau die Hoechstlaenge' => [2000, true],
    'ein Zeichen zu lang' => [2001, false],
]);

it('begrenzt den Titel auf 15 bis 120 Zeichen', function (int $laenge, bool $erwartet) {
    expect(passt(['title' => str_repeat('a', $laenge)], ['title' => ContentRules::title()]))
        ->toBe($erwartet);
})->with('titel');

it('begrenzt den Beitrag auf 200 bis 5000 Zeichen', function (int $laenge, bool $erwartet) {
    expect(passt(['body' => str_repeat('a', $laenge)], ['body' => ContentRules::post()]))
        ->toBe($erwartet);
})->with('beitrag');

it('begrenzt den Kommentar auf 3 bis 2000 Zeichen', function (int $laenge, bool $erwartet) {
    expect(passt(['body' => str_repeat('a', $laenge)], ['body' => ContentRules::comment()]))
        ->toBe($erwartet);
})->with('kommentar');

it('zaehlt Zeichen, nicht Bytes', function () {
    // 15 Umlaute sind 30 Bytes, aber 15 Zeichen - und damit gueltig.
    expect(passt(['title' => str_repeat('ä', 15)], ['title' => ContentRules::title()]))
        ->toBeTrue();
});

it('laesst die Mindestlaenge von 200 Zeichen nicht auf Kommentare durchschlagen', function () {
    // Kurze Zustimmung ist erlaubt - die 200 gelten nur fuer Beitraege.
    // Seit dem 5. August 2026 aber ab drei Zeichen: "ja" liess nicht mehr
    // erkennen, ob jemand geantwortet oder das Feld gestreift hat.
    expect(passt(['body' => 'klar'], ['body' => ContentRules::comment()]))->toBeTrue();
});

it('rendert eine URL im Beitragstext nicht als Link', function () {
    $post = Post::factory()->for(User::factory())->create([
        'body' => 'Nachzulesen bei https://example.com/studie und unter www.example.org',
    ]);

    $html = $this->get(route('posts.show', $post))->getContent();

    expect($html)
        ->not->toContain('<a href="https://example.com')
        ->not->toContain('<a href="http://www.example.org')
        ->not->toContain('<a href="www.example.org')
        // Sichtbar und kopierbar muss die Adresse trotzdem sein.
        ->toContain('https://example.com/studie');
});
