<?php

declare(strict_types=1);

use App\Http\Controllers\ThemeController;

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
