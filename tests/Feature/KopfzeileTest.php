<?php

declare(strict_types=1);

use App\Models\User;

/*
 * Der Kopfbereich: Wortmarke, Suchfeld, Menue.
 *
 * Er steht auf jeder Seite und ist damit die eine Stelle, an der ein Fehler
 * nicht eine Ansicht trifft, sondern alle. Geprueft wird deshalb nicht die
 * Gestaltung, sondern was daran nicht wegbrechen darf: dass die Suche ohne
 * Knopf abschickbar bleibt, dass das Menue ohne JavaScript aufgeht und dass
 * an der Stelle, an der andere Plattformen ein Bild setzen, keins steht.
 */

it('schickt die suche mit der eingabetaste ab, ohne sichtbaren knopf', function (): void {
    $html = $this->get('/')->assertOk()->getContent();

    // Ein natives GET-Formular - Enter genuegt.
    expect($html)->toContain('role="search"')
        ->and($html)->toContain('method="GET"')

        // Der Knopf ist nur optisch weg, nicht aus dem Markup: per
        // Schaltersteuerung oder mit einer Sprachausgabe ist die
        // Eingabetaste kein verlaesslicher Weg (E6).
        ->and($html)->toContain('<button type="submit" class="visually-hidden">suche starten</button>')

        // Der alte, sichtbare Knopf ist weg.
        ->and($html)->not->toContain('search__submit');
});

it('gibt dem suchformular genau ein class-attribut', function (): void {
    // Stand vorher zweimal im Tag - class="search" neben dem durchgereichten
    // class="masthead__search". Der Browser nimmt das erste und verwirft das
    // zweite stillschweigend: die Kopfzeilen-Breite galt nie, und niemand
    // sah einen Fehler.
    $html = $this->get('/')->getContent();

    expect($html)->toContain('class="search masthead__search"')
        ->and(substr_count($html, 'role="search"'))->toBe(1);
});

it('haelt das suchfeld antippbar und beschriftet', function (): void {
    $html = $this->get('/')->getContent();

    // Die Beschriftung steht im Markup, auch wenn nur der Platzhalter
    // sichtbar ist - ein Platzhalter allein ist keine Beschriftung.
    expect($html)->toContain('class="visually-hidden">suchen</label>')
        ->and($html)->toContain('placeholder="suchen"');

    // Mindesthoehe kommt aus dem Token, nicht aus einer Zahl im Template.
    expect(file_get_contents(resource_path('css/app.css')))
        ->toContain('min-height: var(--touch)');
});

it('oeffnet das menue ohne javascript und ohne onclick', function (): void {
    $html = $this->get('/')->getContent();

    // <details>/<summary>: Enter und Space erledigt der Browser selbst, der
    // Zustand steht im open-Attribut. Ein Knopf, der ohne Skript nichts
    // tut, waere keiner.
    expect($html)->toContain('<details class="menu" data-menu>')
        ->toContain('<summary class="menu__toggle">')
        ->and($html)->not->toContain('onclick');
});

it('zeigt gaesten im menue die anmeldung und den umschalter', function (): void {
    $html = $this->get('/')->getContent();

    expect($html)->toContain('class="menu__item">anmelden</a>')
        ->and($html)->toContain('action="'.route('theme').'"')

        // Kein Weg, der ohnehin an einer Sperre endet.
        ->and($html)->not->toContain(route('account.show'))
        ->and($html)->not->toContain(route('posts.create'));
});

it('zeigt angemeldeten abmelden, profil und schreiben in dieser reihenfolge', function (): void {
    $html = $this->actingAs(User::factory()->create())->get('/')->getContent();

    expect($html)->toContain(route('logout'))
        ->and($html)->toContain('class="menu__item">profil</a>')
        ->and($html)->toContain('class="menu__item">schreiben</a>');

    // Die Reihenfolge ist Teil der Sache: der Weg heraus steht oben, nicht
    // hinter zwei anderen Eintraegen.
    expect(strpos($html, route('logout')))
        ->toBeLessThan(strpos($html, 'class="menu__item">profil</a>'))
        ->and(strpos($html, 'class="menu__item">profil</a>'))
        ->toBeLessThan(strpos($html, 'class="menu__item">schreiben</a>'));
});

it('bietet ohne bestaetigte adresse kein schreiben an', function (): void {
    $html = $this->actingAs(User::factory()->unverified()->create())->get('/')->getContent();

    expect($html)->toContain('class="menu__item">profil</a>')
        ->and($html)->not->toContain('class="menu__item">schreiben</a>');
});

it('setzt an die stelle des menuekopfes kein bild und keine initialen', function (): void {
    // A3: kein Profilbild, kein Avatar, kein Initialenkreis - auch nicht als
    // Platzhalter. Der Knopf traegt drei Striche und sonst nichts.
    $nutzer = User::factory()->create(['pseudonym' => 'seitenblick']);

    $html = $this->actingAs($nutzer)->get('/')->getContent();

    $kopf = substr($html, (int) strpos($html, '<summary'), 200);

    expect($kopf)->not->toContain('img')
        ->and($kopf)->not->toContain('avatar')
        ->and($kopf)->not->toContain('seitenblick');
});
