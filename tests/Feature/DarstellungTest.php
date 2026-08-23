<?php

declare(strict_types=1);

use App\Http\Controllers\ThemeController;
use App\Models\Post;

/*
 * Helle und dunkle Darstellung.
 *
 * Der Kern dieser Tests ist nicht die Farbe - die prueft
 * "php artisan klatxt:contrast" -, sondern der Weg dorthin: dass die Wahl den
 * Server erreicht, bevor die erste Zeile HTML gerendert wird, und dass der
 * Schalter ohne JavaScript funktioniert.
 */

it('richtet sich ohne wahl nach der systemeinstellung', function (): void {
    // Kein data-theme im html-Element: dann entscheidet
    // prefers-color-scheme in tokens.css. Eine Voreinstellung im Markup
    // wuerde die Systemwahl ueberschreiben, bevor jemand etwas gewaehlt hat.
    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('<html lang="de" >')
        ->and($html)->not->toContain('data-theme=');
});

it('schreibt eine getroffene wahl ins html-element', function (): void {
    // Genau hier entsteht die Freiheit von Aufblitzen: der Server kennt die
    // Wahl, bevor das Dokument das Haus verlaesst. Es braucht kein
    // Inline-Skript und damit auch keine Nonce.
    $html = $this->withCookie(ThemeController::COOKIE, ThemeController::DUNKEL)
        ->get('/')
        ->assertOk()
        ->getContent();

    expect($html)->toContain('data-theme="dark"');
});

it('schaltet ohne javascript um', function (): void {
    $this->post(route('theme'), ['darstellung' => ThemeController::DUNKEL])
        ->assertRedirect();

    // Ein Formular, kein Skript - der Schalter ist ein <button type="submit">
    // in einem POST-Formular.
    $html = $this->get('/')->getContent();

    expect($html)->toContain('action="'.route('theme').'"')
        ->and($html)->toContain('aria-pressed=');
});

it('meldet den zustand ueber aria-pressed', function (): void {
    expect($this->get('/')->getContent())->toContain('aria-pressed="false"');

    $html = $this->withCookie(ThemeController::COOKIE, ThemeController::DUNKEL)
        ->get('/')
        ->getContent();

    expect($html)->toContain('aria-pressed="true"');
});

it('nimmt eine getroffene wahl wieder zurueck', function (): void {
    // "system" speichert keine dritte Wahl, sondern nimmt die getroffene
    // zurueck. Danach entscheidet wieder die Systemeinstellung.
    //
    // Geprueft wird die Antwort und nicht der naechste Aufruf: der Testclient
    // behaelt einmal gesetzte Cookies bei und wuerde das abgelaufene weiter
    // mitschicken - ein Browser tut das nicht.
    $this->withCookie(ThemeController::COOKIE, ThemeController::DUNKEL)
        ->post(route('theme'), ['darstellung' => 'system'])
        ->assertRedirect()
        ->assertCookieExpired(ThemeController::COOKIE);
});

it('weist eine erfundene darstellung ab', function (): void {
    $this->post(route('theme'), ['darstellung' => 'neongruen'])
        ->assertSessionHasErrors('darstellung');
});

it('haelt beide darstellungen ueber der kontrastgrenze', function (): void {
    // Derselbe Befehl, der in der CI laeuft. Er liest tokens.css und rechnet
    // jedes Textpaar in jedem Theme durch - eine Farbaenderung ohne
    // Neuberechnung faellt hier auf und nicht erst beim Lesen.
    $this->artisan('klatxt:contrast')->assertSuccessful();
});

/*
 * Bloecke auf grauem Grund, seit dem 23. August 2026.
 *
 * Die Farben prueft "php artisan klatxt:contrast", die Regel im Stylesheet
 * der DesignSystemTest. Hier steht der Weg dorthin: dass jede Seite die
 * richtige der beiden Fassungen bekommt. Eine Textseite ohne Block stuende
 * mit ihrem Text auf dem Grund, und der Grund ist kein Papier.
 */
it('gibt einer liste den grund und einer textseite einen block', function (): void {
    expect($this->get('/')->assertOk()->getContent())
        ->toContain('class="shell shell--listing"');

    expect($this->get(route('legal.impressum'))->assertOk()->getContent())
        ->toContain('class="shell shell--card"');
});

it('liest den beitrag an, statt nur seinen titel zu zeigen', function (): void {
    /*
     * Der Anriss im Feed ist auf drei Zeilen ausgelegt. Testen laesst sich
     * die Zeilenzahl nicht - sie haengt an Breite und Schrift -, wohl aber
     * das, was sie traegt: dass ueberhaupt Text aus dem Beitrag kommt, dass
     * er gekuerzt ist und dass er nicht mitten im Wort abbricht.
     */
    $lang = 'Der erste Satz steht vollstaendig da und wird gebraucht. '
        .str_repeat('Danach folgt weiterer Text, der in der Liste nichts mehr zu suchen hat. ', 8);

    Post::factory()->create(['body' => $lang]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('Der erste Satz steht vollstaendig da')
        ->and($html)->not->toContain(trim($lang))
        ->and($html)->toContain('...');

    // An der Wortgrenze geschnitten: der Anriss ist ein Anfang des
    // Beitrags, und was im Beitrag darauf folgt, ist kein Buchstabe -
    // sonst waere mitten im Wort abgebrochen worden.
    preg_match('/feed-item__excerpt">(.*?)\.\.\./s', $html, $anriss);
    $geschnitten = trim($anriss[1] ?? '');

    expect($geschnitten)->not->toBeEmpty()
        ->and(str_starts_with($lang, $geschnitten))->toBeTrue()
        ->and(preg_match('/^\p{L}/u', substr($lang, strlen($geschnitten))))->toBe(0);
});

it('legt an das ende eines blocks einen weg in den beitrag', function (): void {
    /*
     * Der Titel darueber fuehrt zum selben Ziel. Das aria-label ist der
     * Grund, warum das keine Dopplung ohne Zweck ist: sichtbar steht ein
     * Wort, angesagt wird der Titel. Zwanzig Links, die alle "mehr"
     * heissen, sind fuer eine Sprachausgabe zwanzig Links ohne Ziel.
     */
    $beitrag = Post::factory()->create(['title' => 'die these steht hier']);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('aria-label="mehr zu: die these steht hier"')
        ->and($html)->toContain('>mehr</a>');
});
