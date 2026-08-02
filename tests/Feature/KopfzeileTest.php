<?php

declare(strict_types=1);

use App\Models\Post;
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
    // Stand vorher zweimal im Tag - class="search" neben der durchgereichten
    // Klasse. Der Browser nimmt das erste und verwirft das zweite
    // stillschweigend: die Breitenangabe galt nie, und niemand sah einen
    // Fehler.
    $html = $this->get('/')->getContent();

    expect($html)->toContain('class="search menu__search"')
        ->and(substr_count($html, 'role="search"'))->toBe(1);
});

it('stellt die suche als ersten eintrag ins menue', function (): void {
    $html = $this->get('/')->getContent();

    // Im Kopf steht sie nicht mehr.
    expect($html)->not->toContain('masthead__search');

    // Und im Menue vor allen anderen Eintraegen.
    expect(strpos($html, 'class="search menu__search"'))
        ->toBeLessThan(strpos($html, 'class="menu__item">anmelden</a>'));

    // Ohne autofocus: sonst faehrt beim Aufklappen die Tastatur hoch und
    // verdeckt genau die Eintraege, wegen derer geoeffnet wurde.
    $von = (int) strpos($html, '<details class="menu"');
    expect(substr($html, $von, 1200))->not->toContain('autofocus');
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

it('gruesst auf jeder seite, als ueberschrift nur auf der startseite', function (): void {
    // Der Name steht hier als gewoehnlicher Text und nicht als zweifarbige
    // Wortmarke: die hat ihren Auftritt eine Zeile darueber. Zweimal
    // gesetzt haette sie zwei Auftritte in zwei Groessen.
    expect($this->get('/')->getContent())
        ->toContain('<h1 class="hero__subline">wir reden klatxt - deine meinung zählt</h1>')
        ->not->toContain('wordmark--inherit');

    // Auf einer Beitragsseite dieselbe Zeile, aber als Absatz: dort ist die
    // erste Ueberschrift die These.
    $beitrag = Post::factory()->for(User::factory())->create(['published_at' => now()]);

    $html = $this->get(route('posts.show', $beitrag))->getContent();

    expect($html)->toContain('<p class="hero__subline">wir reden klatxt - deine meinung zählt</p>')
        ->and(substr_count($html, '<h1'))->toBe(1);
});

it('setzt die wortmarke groesser als die zeile darunter', function (): void {
    $tokens = file_get_contents(resource_path('css/tokens.css'));
    $css = file_get_contents(resource_path('css/app.css'));

    // Die Marke in --size-wordmark, die Anrede in --size-meta - dieselbe
    // Groesse wie "vor 5 tagen".
    expect($tokens)->toContain('--size-wordmark: 15px;')
        ->and($css)->toContain('font-size: var(--size-wordmark);')
        ->and($css)->toContain("\n.hero__subline {\n    font-size: var(--size-meta);");
});

it('schreibt das wort klartext nicht in die oberflaeche', function (): void {
    // A2: es kollidiert mit dem Markennamen. Ein Satz, in dem beide
    // nebeneinander stehen, macht aus der Marke einen Tippfehler.
    foreach (['/', '/themen', '/anmelden'] as $pfad) {
        expect(mb_strtolower($this->get($pfad)->getContent()))
            ->not->toContain('klartext');
    }
});

it('laesst die anrede weg, wo die seite schon eine erste ueberschrift hat', function (): void {
    // Stuende sie im Layout, traege jede Beitragsseite zwei h1 - und die
    // zweite waere die These, also die, um die es geht.
    $nutzer = User::factory()->create();
    $beitrag = Post::factory()->for($nutzer)->create(['published_at' => now()]);

    $html = $this->get(route('posts.show', $beitrag))->getContent();

    expect($html)->not->toContain('hero__headline')
        ->and(substr_count($html, '<h1'))->toBe(1);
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
