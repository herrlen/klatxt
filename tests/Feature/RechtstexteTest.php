<?php

declare(strict_types=1);

use App\Models\Post;
use App\Models\User;

/*
 * Impressum, Datenschutz, Nutzungsbedingungen, Kontakt.
 *
 * Geprueft wird nicht die Formulierung - die ist eine juristische Frage.
 * Geprueft wird, was technisch schiefgehen kann: dass die Seiten erreichbar
 * sind, dass ein Beitragstitel sie nicht verdecken kann, dass sie in der
 * Sitemap stehen, und vor allem, dass die Zahlen darin dieselben sind wie
 * die, die der Code durchsetzt. Eine Frist, die im Rechtstext anders steht
 * als in der Konfiguration, ist keine Formsache, sondern eine falsche
 * Zusicherung.
 */

it('liefert alle fuenf seiten aus', function (): void {
    foreach (['legal.impressum', 'legal.datenschutz', 'legal.terms', 'legal.guidelines', 'legal.kontakt'] as $name) {
        $this->get(route($name))->assertOk();
    }
});

it('verlinkt sie aus dem fuss jeder seite', function (): void {
    $nutzer = User::factory()->create();
    $beitrag = Post::factory()->for($nutzer)->create(['published_at' => now()]);

    foreach (['/', route('topics.index'), route('posts.show', $beitrag)] as $pfad) {
        $html = $this->get($pfad)->getContent();

        foreach (['richtlinien', 'datenschutz', 'nutzungsbedingungen', 'impressum', 'kontakt'] as $ziel) {
            expect($html)->toContain('/'.$ziel.'" class="plain">'.$ziel.'</a>');
        }
    }
});

it('haelt einen beitragstitel von den rechtstexten fern', function (): void {
    // Beitraege liegen auf der Wurzelebene. Ohne die Sperrliste verdeckte
    // ein Beitrag mit dem Titel "Datenschutz" genau die Seite, die ihn
    // zulaessig macht.
    foreach (['Impressum', 'Datenschutz', 'Nutzungsbedingungen', 'Richtlinien', 'Kontakt'] as $titel) {
        expect(config('seo.slug.reserved'))->toContain(mb_strtolower($titel));
    }
});

it('nennt in den bedingungen dieselben grenzen, die der server durchsetzt', function (): void {
    $html = $this->get(route('legal.terms'))->getContent();

    expect($html)->toContain((string) config('klatxt.account.min_age').' jahre')
        ->and($html)->toContain((string) config('klatxt.lengths.post.min'))
        ->and($html)->toContain((string) config('klatxt.lengths.post.max'))
        ->and($html)->toContain((string) config('klatxt.lengths.comment.max'));
});

it('nennt im datenschutz dieselbe aufbewahrungsfrist wie die konfiguration', function (): void {
    $html = $this->get(route('legal.datenschutz'))->getContent();

    expect($html)->toContain(config('klatxt.privacy.ip_retention_days').' tagen')

        // Und die Anonymisierung beim Loeschen, die DeleteUserAccount
        // ausdruecklich hier verlangt.
        ->and($html)->toContain('anonymisiert')
        ->and($html)->toContain('art. 6 abs. 1 lit. f dsgvo');
});

it('behauptet kein impressum, das es nicht gibt', function (): void {
    // Ein Impressum mit Platzhaltern ist nicht unvollstaendig, sondern
    // falsch. Solange die Angaben fehlen, sagt die Seite genau das.
    config(['klatxt.legal.operator' => ['name' => '', 'address' => '', 'email' => '', 'vat_id' => '']]);

    $this->get(route('legal.impressum'))
        ->assertOk()
        ->assertSee('angaben fehlen');

    config(['klatxt.legal.operator' => [
        'name' => 'Beispielbetreiber',
        'address' => "Beispielweg 1\n12345 Beispielstadt",
        'email' => 'post@example.org',
        'representative' => 'Beispielperson',
        'register_court' => 'Amtsgericht Beispielstadt',
        'register_number' => 'HRA 1',
        'vat_id' => '',
    ]]);

    $html = $this->get(route('legal.impressum'))->assertOk()->getContent();

    expect($html)->toContain('Beispielbetreiber')
        ->and($html)->toContain('post@example.org')
        ->and($html)->toContain('Inhaber: Beispielperson')
        ->and($html)->toContain('Beispielperson, Anschrift wie oben')
        ->and($html)->toContain('Registergericht: Amtsgericht Beispielstadt')
        ->and($html)->toContain('Registernummer: HRA 1')
        ->and($html)->toContain('nicht verpflichtet und nicht bereit')
        ->and($html)->not->toContain('angaben fehlen')

        // Die OS-Plattform ist seit dem 20.07.2025 eingestellt.
        ->and($html)->not->toContain('consumers/odr')

        // Keine leere Ueberschrift ueber einer Angabe, die es nicht gibt.
        ->and($html)->not->toContain('umsatzsteuer-identifikationsnummer');
});

it('bricht rechtstext um, statt die umbrueche des quelltexts zu zeigen', function (): void {
    // .body-text traegt white-space: pre-wrap, weil in einem Beitrag jeder
    // Umbruch vom Schreibenden kommt. Ein Rechtstext steht dagegen als
    // Absatz im Blade, umgebrochen und eingerueckt wie Quelltext eben -
    // pre-wrap machte daraus sichtbare Einzuege mitten im Satz.
    $css = file_get_contents(resource_path('css/app.css'));

    expect($css)->toContain(".legal .body-text,\n.body-text--static {\n    white-space: normal;\n    text-align: left;")

        // Die Anschrift behaelt ihre Umbrueche - und braucht dafuer die
        // hoehere Spezifitaet, weil sie beide Klassen traegt.
        ->and($css)->toContain(".legal .legal__address {\n    white-space: pre-line;");
});

it('macht aus der kontaktadresse keinen klickbaren link', function (): void {
    // A3 gilt auch hier: adressen bleiben roher text.
    config(['klatxt.legal.operator.email' => 'post@example.org']);

    $html = $this->get(route('legal.kontakt'))->getContent();

    expect($html)->toContain('post@example.org')
        ->and($html)->not->toContain('mailto:');
});

it('benennt die kontaktstelle nach art. 11 und 12 dsa mitsamt sprache', function (): void {
    /*
     * Die Oberflaeche benutzt das Wort "kontaktstelle" an zwei Stellen - auf
     * der Sperrseite und in den Bedingungen. Bis zum 11. August 2026 gab es
     * den Begriff nirgends foermlich. Der Weg war nie verstellt, beide
     * Stellen verlinken hierher; es fehlte das, worauf sie sich beziehen.
     *
     * Die Sprachangabe steht mit im Test, weil Art. 11 Abs. 3 sie
     * ausdruecklich verlangt: eine benannte Stelle ohne Sprache ist fuer
     * eine Behoerde nicht benutzbar.
     */
    $html = (string) $this->get(route('legal.kontakt'))->getContent();

    expect($html)->toContain('art. 11')
        ->and($html)->toContain('art. 12')
        ->and($html)->toContain('deutsch')
        ->and($html)->toContain(config('klatxt.legal.operator.email'));
});

it('zeichnet sie als webpage aus und nicht als forenbeitrag', function (): void {
    // F5.1: Betreibertexte sind keine nutzergenerierten Beitraege. Google
    // nennt einen vom Websitebetreiber verfassten Text ausdruecklich als
    // ungueltigen Anwendungsfall fuer Forum-Markup.
    $html = $this->get(route('legal.datenschutz'))->getContent();

    expect($html)->toContain('"@type":"WebPage"')
        ->and($html)->not->toContain('DiscussionForumPosting');
});

it('nimmt sie in die sitemap auf und laesst sie indexierbar', function (): void {
    $xml = $this->get(route('sitemap.part', ['teil' => 'themen']))->assertOk()->getContent();

    foreach (['legal.impressum', 'legal.datenschutz', 'legal.terms', 'legal.guidelines', 'legal.kontakt'] as $name) {
        expect($xml)->toContain('<loc>'.route($name).'</loc>');
    }

    // Eine Sitemap mit noindex-Seiten darin ist ein Widerspruchssignal.
    $this->get(route('legal.impressum'))
        ->assertSee('<meta name="robots" content="index, follow', false);
});

it('nennt die fassung, auf die sich die einwilligung bezieht', function (): void {
    // Beim Registrieren wird festgehalten, welche Fassung akzeptiert wurde.
    // Ohne sichtbare Nummer liesse sich der Nachweis nicht nachvollziehen.
    $this->get(route('legal.terms'))
        ->assertSee('fassung '.config('klatxt.legal.terms.version'));

    $this->get(route('legal.datenschutz'))
        ->assertSee('fassung '.config('klatxt.legal.privacy.version'));
});

it('fasst die regeln in den richtlinien zusammen, ohne einen zweiten regelsatz aufzumachen', function (): void {
    // Zwei Texte, die dasselbe regeln, laufen auseinander. Die Richtlinien
    // sagen deshalb selbst, dass im Zweifel die Bedingungen gelten - und
    // sie tragen deren Fassung, nicht eine eigene.
    $this->get(route('legal.guidelines'))
        ->assertOk()
        ->assertSee('fassung '.config('klatxt.legal.terms.version'))
        ->assertSee(route('legal.terms'));
});

it('beschreibt das meldeverfahren dort, wo art. 14 dsa es verlangt', function (): void {
    // Art. 14 Abs. 1 DSA: Angaben zur Moderation gehoeren in die
    // Nutzungsbedingungen, nicht auf eine Unterseite.
    $html = $this->get(route('legal.terms'))->assertOk()->getContent();

    expect($html)->toContain('art. 16')
        ->and($html)->toContain('art. 17')
        // Kein internes Beschwerdemanagement: Art. 19 DSA nimmt
        // Kleinunternehmen davon aus, und was es nicht gibt, wird nicht
        // versprochen.
        ->and($html)->toContain('art. 19');
});
