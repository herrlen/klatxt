<?php

declare(strict_types=1);

use App\Models\Consent;
use App\Models\User;

/**
 * Erneute Zustimmung nach einer Aenderung der Rechtstexte.
 *
 * Die Nutzungsbedingungen sagen zu, dass bei einer neuen Fassung erneut um
 * Zustimmung gebeten wird. Bis zum 6. August 2026 war das eine Zusicherung
 * ohne Umsetzung - diese Tests halten fest, dass sie jetzt stimmt.
 */
it('fuehrt ein konto mit alter fassung auf die zustimmung', function (): void {
    $konto = User::factory()->mitAlterFassung()->create();

    $this->actingAs($konto)
        ->get(route('posts.index'))
        ->assertRedirect(route('consent.show'));
});

it('laesst ein konto mit geltender fassung in ruhe', function (): void {
    $konto = User::factory()->create();

    $this->actingAs($konto)->get(route('posts.index'))->assertOk();

    // Wer nichts offen hat, soll auf der Zustimmungsseite auch nichts tun
    // muessen - sie waere sonst eine Sackgasse.
    $this->actingAs($konto)
        ->get(route('consent.show'))
        ->assertRedirect(route('posts.index'));
});

it('fragt auch den altbestand ohne jeden nachweis', function (): void {
    $konto = User::factory()->ohneEinwilligung()->create();

    $this->actingAs($konto)
        ->get(route('posts.index'))
        ->assertRedirect(route('consent.show'));
});

it('haelt die neue zustimmung als eigenen eintrag fest', function (): void {
    $konto = User::factory()->mitAlterFassung()->create();

    $this->actingAs($konto)
        ->post(route('consent.store'), ['accepted' => '1'])
        ->assertRedirect(route('posts.index'));

    $fassungen = $konto->consents()
        ->where('document_type', Consent::TYPE_TERMS)
        ->orderBy('id')
        ->pluck('document_version')
        ->all();

    // Die alte Zustimmung bleibt stehen: die Nachweiskette nach Art. 7
    // Abs. 1 DSGVO ist erst dann eine, wenn sie lueckenlos ist.
    expect($fassungen)->toBe(['0.9', (string) config('klatxt.legal.terms.version')]);

    $this->actingAs($konto)->get(route('posts.index'))->assertOk();
});

it('nimmt keine zustimmung ohne haekchen an', function (): void {
    $konto = User::factory()->mitAlterFassung()->create();

    $this->actingAs($konto)
        ->from(route('consent.show'))
        ->post(route('consent.store'), [])
        ->assertSessionHasErrors('accepted');

    $this->actingAs($konto)->get(route('posts.index'))->assertRedirect(route('consent.show'));
});

it('sperrt niemanden ein: abmelden, export und loeschen bleiben offen', function (): void {
    $konto = User::factory()->mitAlterFassung()->create();

    // Art. 7 Abs. 3 DSGVO: eine Einwilligung, deren Verweigerung den
    // Ausgang versperrt, ist keine freiwillige.
    foreach (['account.show', 'account.export', 'account.delete'] as $weg) {
        $this->actingAs($konto)->get(route($weg))->assertOk();
    }

    $this->actingAs($konto)->post(route('logout'))->assertRedirect();
});

it('laesst die rechtstexte lesen, bevor man ihnen zustimmt', function (): void {
    $konto = User::factory()->mitAlterFassung()->create();

    foreach (['legal.terms', 'legal.datenschutz', 'legal.guidelines', 'legal.impressum', 'legal.kontakt'] as $weg) {
        $this->actingAs($konto)->get(route($weg))->assertOk();
    }
});

it('geht gaeste nichts an', function (): void {
    $this->get(route('posts.index'))->assertOk();
    $this->get(route('consent.show'))->assertRedirect(route('login'));
});

it('sagt, welche fassung offen ist, statt nur zu sperren', function (): void {
    $konto = User::factory()->mitAlterFassung()->create();

    $this->actingAs($konto)
        ->get(route('consent.show'))
        ->assertOk()
        ->assertSee(__('klatxt.consent.documents.terms'))
        ->assertSee(__('klatxt.consent.documents.privacy'))
        // Kein hinterlegter Änderungstext: dann steht das da und nicht ein
        // erfundener Satz darüber, was sich geändert habe.
        ->assertSee(__('klatxt.consent.unspecified'));
});
