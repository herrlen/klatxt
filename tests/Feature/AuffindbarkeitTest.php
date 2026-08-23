<?php

declare(strict_types=1);

use App\Http\Middleware\CanonicalUrl;
use App\Models\Post;
use App\Models\PostSlug;
use App\Models\Topic;
use App\Models\User;
use App\Services\CommentService;
use App\Services\PostService;
use Database\Seeders\TopicSeeder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/*
 * Auffindbarkeit in Suchmaschinen und Antwortmaschinen.
 *
 * klatxt hat kaum interne Wachstumsmechanik: kein Folgen, keine Hashtags,
 * keine klickbaren Links. Suche und KI-Assistenten sind damit der wichtigste
 * dauerhafte Zulaufkanal - und alles, was diesen Kanal traegt, ist hier
 * abgesichert statt nur dokumentiert.
 */

beforeEach(function (): void {
    $this->seed(TopicSeeder::class);

    $this->autor = User::factory()->create(['pseudonym' => 'hallenbad']);
    $this->thema = Topic::firstWhere('name', 'Politik');

    $this->post = app(PostService::class)->createPublished(
        $this->autor,
        'Anwohnerparken zu subventionieren ist Umverteilung nach oben',
        str_repeat('Wer zwoelf Quadratmeter oeffentliche Flaeche mietet, zahlt weniger als ein Kellerabteil. ', 3),
        $this->thema,
    );
});

/*
 * URL-Struktur
 */

it('legt einen beitrag direkt hinter die domain, mit transliteriertem slug', function (): void {
    $post = app(PostService::class)->createPublished(
        $this->autor,
        'Warum Grüße aus München die Straßenbahn nicht retten',
        str_repeat('Ein hinreichend langer Text, damit die Mindestlaenge erreicht ist. ', 5),
        $this->thema,
    );

    // Reines ASCII, keine Prozentkodierung: eine URL mit %C3%BC laesst sich
    // nicht vorlesen und nicht abtippen.
    expect($post->slug)->toBe('warum-gruesse-aus-muenchen-die-strassenbahn-nicht-retten');

    $this->get('/'.$post->slug)->assertOk();
});

it('kuerzt lange slugs an der wortgrenze', function (): void {
    $post = app(PostService::class)->createPublished(
        $this->autor,
        'Die kommunale Verkehrswende scheitert nicht am Geld sondern an der Verteilung des vorhandenen Strassenraums',
        str_repeat('Ein hinreichend langer Text, damit die Mindestlaenge erreicht ist. ', 5),
        $this->thema,
    );

    expect(mb_strlen($post->slug))->toBeLessThanOrEqual(80)
        // Kein Wortfragment am Ende: gekuerzt wird am Trennstrich.
        ->and($post->slug)->not->toEndWith('-')
        ->and(str_contains($post->slug, 'die-kommunale-verkehrswende'))->toBeTrue();
});

it('haelt einen beitragsslug von den systemrouten fern', function (): void {
    // Weil Beitraege auf der Wurzelebene liegen, konkurriert jeder Titel mit
    // jeder Systemroute. Ohne Sperrliste verdeckte dieser Beitrag das
    // Impressum - oder waere selbst nie erreichbar.
    $slug = app(PostService::class)->uniqueSlug('Impressum');

    expect($slug)->not->toBe('impressum')
        ->and($slug)->toBe('impressum-2');
});

it('haengt bei einer kollision ein suffix an, statt zu ueberschreiben', function (): void {
    $zweiter = app(PostService::class)->createPublished(
        $this->autor,
        'Anwohnerparken zu subventionieren ist Umverteilung nach oben',
        str_repeat('Ein zweiter Text mit demselben Titel, aber eigener Position. ', 5),
        $this->thema,
    );

    expect($zweiter->slug)->toBe($this->post->slug.'-2');

    $this->get('/'.$this->post->slug)->assertOk();
    $this->get('/'.$zweiter->slug)->assertOk();
});

it('leitet die alte beitragsadresse dauerhaft weiter', function (): void {
    // Bei einer Plattform ohne klickbare Links ist eine kopierte URL das
    // einzige Verbreitungsmittel, das es gibt.
    $this->get('/beitrag/'.$this->post->id)
        ->assertStatus(301)
        ->assertRedirect($this->post->canonicalUrl());
});

it('leitet einen frueher vergebenen slug dauerhaft auf die aktuelle adresse', function (): void {
    PostSlug::create([
        'post_id' => $this->post->id,
        'slug' => 'ein-alter-titel',
        'created_at' => now(),
    ]);

    $this->get('/ein-alter-titel')
        ->assertStatus(301)
        ->assertRedirect($this->post->canonicalUrl());
});

it('fuehrt abweichende schreibweisen derselben adresse zusammen', function (): void {
    // Ein Canonical ist ein Hinweis, eine Weiterleitung ist eine Tatsache.
    $this->get('/'.mb_strtoupper($this->post->slug))
        ->assertStatus(301)
        ->assertRedirect($this->post->canonicalUrl());
});

it('fuehrt einen abschliessenden schraegstrich und www zusammen', function (): void {
    // Nicht ueber den Testclient: der schneidet abschliessende Schraegstriche
    // ab, bevor die Anfrage ueberhaupt entsteht. Also direkt gegen die
    // Middleware.
    $middleware = new CanonicalUrl;
    $weiter = fn () => new Response('durchgelassen');

    $antwort = $middleware->handle(
        Request::create('http://klatxt.test/eine-these/'),
        $weiter,
    );

    expect($antwort->getStatusCode())->toBe(301)
        ->and($antwort->headers->get('Location'))->toBe('http://klatxt.test/eine-these');

    $antwort = $middleware->handle(
        Request::create('http://www.klatxt.test/eine-these'),
        $weiter,
    );

    expect($antwort->getStatusCode())->toBe(301)
        ->and($antwort->headers->get('Location'))->toBe('http://klatxt.test/eine-these');

    // Ein Token mit Grossbuchstaben darf nicht kleingeschrieben werden - der
    // Link aus der Passwortmail waere danach ungueltig.
    $antwort = $middleware->handle(
        Request::create('http://klatxt.test/passwort-neu/AbCdEf'),
        $weiter,
    );

    expect($antwort->getContent())->toBe('durchgelassen');
});

it('gibt einem entwurf keine oeffentliche adresse', function (): void {
    $entwurf = Post::factory()->draft()->create(['user_id' => $this->autor->id]);

    expect($entwurf->slug)->toBeNull();

    $this->get('/beitrag/'.$entwurf->id)->assertNotFound();
});

/*
 * robots.txt
 */

it('erzeugt robots.txt aus der konfiguration', function (): void {
    $antwort = $this->get('/robots.txt')->assertOk();

    expect($antwort->headers->get('Content-Type'))->toContain('text/plain');

    $inhalt = $antwort->getContent();

    expect($inhalt)->toContain('Sitemap: '.url('/sitemap.xml'))
        ->and($inhalt)->toContain('Disallow: /konto')
        ->and($inhalt)->toContain('Disallow: /*?sort=');
});

it('sperrt trainings-crawler, aber niemals die antwort-bots', function (): void {
    $inhalt = $this->get('/robots.txt')->getContent();

    // Der haeufigste Konfigurationsfehler auf diesem Feld: wer den Suchbot
    // statt des Trainingsbots sperrt, verschwindet aus den KI-Antworten und
    // verhindert das Training trotzdem nicht.
    foreach (['OAI-SearchBot', 'Claude-SearchBot', 'PerplexityBot', 'Googlebot'] as $antwortbot) {
        expect($inhalt)->not->toMatch('/User-agent: '.preg_quote($antwortbot, '/').'\s*\nDisallow: \//');
    }

    foreach (['GPTBot', 'ClaudeBot', 'Google-Extended'] as $trainingsbot) {
        expect($inhalt)->toMatch('/User-agent: '.preg_quote($trainingsbot, '/').'\s*\nDisallow: \//');
    }
});

it('nennt keine veralteten crawler-tokens', function (): void {
    $inhalt = $this->get('/robots.txt')->getContent();

    // Claude-Web und anthropic-ai gibt es nicht mehr. Sie stehen nur noch in
    // kopierten robots.txt-Dateien aus 2023.
    expect($inhalt)->not->toContain('Claude-Web')
        ->and($inhalt)->not->toContain('anthropic-ai');
});

/*
 * Sitemap
 */

it('liefert einen sitemap-index mit teilsitemaps', function (): void {
    $inhalt = $this->get('/sitemap.xml')->assertOk()->getContent();

    expect($inhalt)->toContain('<sitemapindex')
        ->and($inhalt)->toContain(url('/sitemap-themen.xml'))
        ->and($inhalt)->toContain(url('/sitemap-beitraege-1.xml'));
});

it('nimmt nur indexierbare beitraege in die sitemap auf', function (): void {
    /*
     * Die Regel ist unveraendert: eine Sitemap, die noindex-Seiten
     * enthaelt, ist kein Angebot, sondern ein Widerspruchssignal. Was als
     * noindex gilt, ist seit dem 23. August 2026 enger - eine fehlende
     * Antwort gehoert nicht mehr dazu, der Zustand des Beitrags schon.
     */
    $ohneAntwort = app(PostService::class)->createPublished(
        $this->autor,
        'Eine These, der bislang niemand widersprochen hat',
        str_repeat('Ein hinreichend langer Text, damit die Mindestlaenge erreicht ist. ', 5),
        $this->thema,
    );

    $zurueckgezogen = app(PostService::class)->createPublished(
        $this->autor,
        'Eine These, die ihr Konto wieder eingesammelt hat',
        str_repeat('Ein hinreichend langer Text, damit die Mindestlaenge erreicht ist. ', 5),
        $this->thema,
    );
    $zurueckgezogen->forceFill(['withdrawn_at' => now()])->save();

    $entfernt = app(PostService::class)->createPublished(
        $this->autor,
        'Eine These, die die Moderation genommen hat',
        str_repeat('Ein hinreichend langer Text, damit die Mindestlaenge erreicht ist. ', 5),
        $this->thema,
    );
    $entfernt->forceFill(['removed_at' => now()])->save();

    $entwurf = Post::factory()->draft()->create(['user_id' => $this->autor->id]);

    app(CommentService::class)->create($this->post, $this->autor, 'Sehe ich anders.');

    $inhalt = $this->get('/sitemap-beitraege-1.xml')->assertOk()->getContent();

    expect($inhalt)->toContain($this->post->canonicalUrl())
        // Ohne Antwort, aber veroeffentlicht: gehoert hinein.
        ->and($inhalt)->toContain($ohneAntwort->canonicalUrl())
        ->and($inhalt)->not->toContain($zurueckgezogen->canonicalUrl())
        ->and($inhalt)->not->toContain($entfernt->canonicalUrl());

    expect($entwurf->slug)->toBeNull();
});

it('setzt lastmod auf den letzten kommentar und nicht auf die letzte stimme', function (): void {
    $this->travelTo(now()->addDays(3));
    app(CommentService::class)->create($this->post, $this->autor, 'Sehe ich anders.');
    $this->travelBack();

    $inhalt = $this->get('/sitemap-beitraege-1.xml')->getContent();

    expect($inhalt)->toContain('<lastmod>'.$this->post->fresh()->last_activity_at->toAtomString().'</lastmod>');
});

it('weist eine erfundene teilsitemap ab', function (): void {
    $this->get('/sitemap-gibtesnicht.xml')->assertNotFound();
});

/*
 * Metadaten
 */

it('setzt titel, beschreibung und canonical auf der beitragsseite', function (): void {
    $html = $this->get($this->post->canonicalUrl())->assertOk()->getContent();

    expect($html)->toContain('<link rel="canonical" href="'.$this->post->canonicalUrl().'">')
        ->and($html)->toContain('<meta name="description"')
        ->and($html)->toContain('<title>Anwohnerparken zu subventionieren ist Umverteilung nach oben</title>');
});

it('zeigt bei der startseite immer auf die parameterlose adresse', function (): void {
    // Eine andere Sortierung ist dieselbe Liste in anderer Reihenfolge, keine
    // eigene Seite.
    $html = $this->get('/?sort=like')->assertOk()->getContent();

    expect($html)->toContain('<link rel="canonical" href="'.url('/').'">');
});

it('bietet die sortierung als bedienbares pulldown an', function (): void {
    $html = $this->get('/')->getContent();

    // Ein natives select: Tastatur, Fokusring und Systemrad ohne eine Zeile
    // JavaScript.
    expect($html)->toContain('<select name="sort" id="sort"')
        // Aus der Konfiguration, nicht hartkodiert: die Voreinstellung
        // hat sich am 8. August 2026 geaendert, die Aussage des Tests nicht.
        ->and($html)->toContain('value="'.config('klatxt.sorts.default').'" selected')

        // Die Beschriftung ist nur optisch weg. Ein Auswahlfeld ohne Namen
        // kuendigt eine Sprachausgabe als "Auswahl" an, und mehr erfaehrt
        // man nicht.
        ->and($html)->toContain('<label class="visually-hidden" for="sort">sortierung</label>')
        ->and($html)->not->toContain('sortbar__label');

    // Und ein Absendeknopf, der im Markup steht statt per Skript zu
    // erscheinen - sonst fehlt er genau dann, wenn er gebraucht wird.
    expect($html)->toContain('data-sortbar-submit');
});

it('waehlt das thema als zweites pulldown, ohne eine zweite adresse dafuer zu schaffen', function (): void {
    $html = $this->get('/')->getContent();

    // Auch der Themenwaehler ist ein natives <select> in einem GET-Formular.
    expect($html)->toContain('<select name="thema" id="thema"')
        ->and($html)->toContain('<label class="visually-hidden" for="thema">thema</label>')

        // "alle themen" ist der Ausgangszustand und traegt deshalb keinen
        // Parameter.
        ->and($html)->toContain('<option value="">alle themen</option>');

    $topic = Topic::firstWhere('name', 'Politik');

    // Die Liste eines Themas gibt es genau einmal, unter /thema/{slug}.
    // Dieselbe Liste zusaetzlich unter /?thema= auszuliefern waere eine
    // Dublette (F6) - deshalb ein 302 auf die kanonische Adresse.
    $this->get('/?thema='.$topic->slug)
        ->assertRedirect(route('topics.show', $topic));

    /*
     * Die gewaehlte Sortierung faehrt mit, der Ausgangszustand nicht.
     *
     * Welcher das ist, steht in der Konfiguration und hat sich am
     * 8. August 2026 geaendert - die Aussage des Tests nicht. Frueher
     * standen hier "neu" und "umstritten" fest verdrahtet, und genau
     * dieses Paar hat beim Wechsel getauscht.
     */
    $standard = (string) config('klatxt.sorts.default');
    $gewaehlt = (string) collect((array) config('klatxt.sorts.available'))
        ->first(fn (mixed $wahl): bool => $wahl !== $standard);

    $this->get('/?thema='.$topic->slug.'&sort='.$gewaehlt)
        ->assertRedirect(route('topics.show', ['topic' => $topic, 'sort' => $gewaehlt]));

    $this->get('/?thema='.$topic->slug.'&sort='.$standard)
        ->assertRedirect(route('topics.show', $topic));

    // Ein Tippfehler im Parameter fuehrt nicht auf eine Fehlerseite, sondern
    // auf die volle Liste - dieselbe Nachsicht wie bei ?sort=.
    $this->get('/?thema=gibtsnicht')->assertOk();

    // Und Crawler sollen den Umweg gar nicht erst gehen.
    expect($this->get('/robots.txt')->getContent())->toContain('Disallow: /*?thema=');
});

it('verzichtet auf nosnippet', function (): void {
    // Eine Seite muss indexiert UND snippet-faehig sein, um in generativen
    // Suchfunktionen ueberhaupt auftauchen zu koennen.
    app(CommentService::class)->create($this->post, $this->autor, 'Sehe ich anders.');

    $html = $this->get($this->post->canonicalUrl())->getContent();

    expect($html)->toContain('<meta name="robots" content="index, follow">')
        ->and($html)->not->toContain('nosnippet');
});

/*
 * Indexierungshygiene
 */

it('indexiert einen thread von der veroeffentlichung an', function (): void {
    /*
     * Bis zum 23. August 2026 stand ein Thread ohne Antwort auf
     * "noindex, follow" - Thin-Content-Schutz fuer eine junge Domain. Die
     * Entscheidung ist gefallen: ein Beitrag ist ab seiner
     * Veroeffentlichung auffindbar, mit und ohne Antwort. Die Begruendung
     * steht ueber 'min_comments_for_post' in config/seo.php.
     */
    $html = $this->get($this->post->canonicalUrl())->assertOk()->getContent();

    expect($html)->toContain('<meta name="robots" content="index, follow">');

    app(CommentService::class)->create($this->post, $this->autor, 'Sehe ich anders.');

    $html = $this->get($this->post->canonicalUrl())->getContent();

    expect($html)->toContain('<meta name="robots" content="index, follow">');
});

it('haelt einen zurueckgezogenen und einen entfernten thread aus dem index', function (): void {
    // Die Schwelle ist gefallen, der Zustand entscheidet weiter: was
    // niemand mehr lesen soll, gehoert auch nicht in den Index (F6).
    $this->post->forceFill(['withdrawn_at' => now()])->save();

    expect($this->post->fresh()->isIndexable())->toBeFalse();

    $this->post->forceFill(['withdrawn_at' => null, 'removed_at' => now()])->save();

    expect($this->post->fresh()->isIndexable())->toBeFalse();
});

it('indexiert ein profil erst ab der schwelle', function (): void {
    $frisch = User::factory()->create(['pseudonym' => 'neuhier']);

    $html = $this->get(route('profiles.show', $frisch))->assertOk()->getContent();

    expect($html)->toContain('<meta name="robots" content="noindex, follow">');

    // Drei Beitraege, dann geht das Profil in den Index - die
    // Autorenverknuepfung aus dem Beitrags-Markup bleibt vorher wie nachher
    // intakt.
    Post::factory()->count(3)->create(['user_id' => $frisch->id]);

    $html = $this->get(route('profiles.show', $frisch))->getContent();

    expect($html)->toContain('<meta name="robots" content="index, follow">');
});

it('haelt eine leere themenseite aus dem index', function (): void {
    $leer = Topic::firstWhere('name', 'Klima');

    $html = $this->get(route('topics.show', $leer))->assertOk()->getContent();

    expect($html)->toContain('<meta name="robots" content="noindex, follow">');

    $html = $this->get(route('topics.show', $this->thema))->getContent();

    expect($html)->toContain('<meta name="robots" content="index, follow">');
});

/*
 * Strukturierte Daten
 */

it('zeichnet den thread als forumsbeitrag mit verschachtelten kommentaren aus', function (): void {
    $eltern = app(CommentService::class)->create($this->post, $this->autor, 'Sehe ich anders.');
    app(CommentService::class)->create($this->post, $this->autor, 'Und ich wiederum so.', $eltern);

    $html = $this->get($this->post->canonicalUrl())->getContent();

    expect($html)->toContain('itemtype="https://schema.org/DiscussionForumPosting"')
        ->and($html)->toContain('itemtype="https://schema.org/Comment"')
        ->and($html)->toContain('itemprop="text"')
        ->and($html)->toContain('itemprop="datePublished"');

    // Die Antwort auf die Antwort steht im Markup innerhalb ihres
    // Elternteils - die Materialized Path aus der Datenbank wird 1:1 in
    // verschachtelte Elemente uebersetzt, nicht flach ausgegeben.
    $ersterKommentar = strpos($html, 'id="k'.$eltern->id.'"');
    $verschachtelt = substr_count(substr($html, $ersterKommentar), 'itemtype="https://schema.org/Comment"');

    expect($verschachtelt)->toBeGreaterThan(0);
});

it('zaehlt zustimmung und widerspruch als interactioncounter, nicht als bewertung', function (): void {
    $html = $this->get($this->post->canonicalUrl())->getContent();

    expect($html)->toContain('https://schema.org/LikeAction')
        ->and($html)->toContain('https://schema.org/DislikeAction')
        ->and($html)->toContain('itemtype="https://schema.org/InteractionCounter"');

    // Ein Widerspruchsbalken ist keine Bewertung einer Sache: es gibt kein
    // bewertetes Objekt und keine Skala. Als Rating ausgezeichnet waeren das
    // Sterne unter einer Meinungsaeusserung.
    expect($html)->not->toContain('AggregateRating')
        ->and($html)->not->toContain('schema.org/Review');
});

it('zeichnet den beitrag nicht zusaetzlich als artikel aus', function (): void {
    // DiscussionForumPosting ist bereits ein Untertyp von Article. Die
    // doppelte Auszeichnung bringt nichts und gilt als ungueltiger Fall.
    $html = $this->get($this->post->canonicalUrl())->getContent();

    expect($html)->not->toContain('schema.org/BlogPosting')
        ->and($html)->not->toContain('"@type":"Article"');
});

it('dupliziert den beitragstext nicht als json-ld', function (): void {
    // Der Grund ist das Dokumentbudget: 5.000 Zeichen Beitrag und 2.000 je
    // Kommentar, zweimal ausgeliefert, reissen die 60 KB im Alleingang.
    $html = $this->get($this->post->canonicalUrl())->getContent();

    // Das Muster darf nicht am Attribut kleben: seit die CSP eine Nonce
    // verlangt, steht zwischen type und der schliessenden Klammer noch
    // etwas. Mit dem alten Muster lief die Schleife ins Leere, und der Test
    // meldete gruen, ohne etwas geprueft zu haben.
    preg_match_all('#<script[^>]*type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $treffer);

    expect($treffer[1])->not->toBeEmpty('Kein JSON-LD im Dokument gefunden.');

    foreach ($treffer[1] as $jsonLd) {
        expect($jsonLd)->not->toContain('Kellerabteil');
    }
});

it('nennt organisation und website auf jeder seite', function (): void {
    // "klatxt" ist ein kleingeschriebenes Kunstwort dicht an einem
    // gebraeuchlichen deutschen Wort - ohne wiederholtes Entitaetssignal
    // ordnen Suchsysteme Aussagen der falschen Sache zu.
    foreach (['/', $this->post->canonicalUrl(), route('topics.index')] as $url) {
        $html = $this->get($url)->getContent();

        expect($html)->toContain('"@type":"Organization"')
            ->and($html)->toContain('"@type":"WebSite"');
    }
});

it('haengt der profilseite ein profilepage-markup an', function (): void {
    $html = $this->get(route('profiles.show', $this->autor))->getContent();

    expect($html)->toContain('"@type":"ProfilePage"')
        ->and($html)->toContain('"@type":"Person"');
});

/*
 * Sichtbarkeit fuer Antwortmaschinen
 */

it('stellt die zitierfaehige aussage weit oben ins dokument', function (): void {
    app(CommentService::class)->create($this->post, $this->autor, 'Sehe ich anders.');
    $this->post->forceFill(['agree_count' => 38, 'dissent_count' => 62])->save();

    $html = $this->get($this->post->canonicalUrl())->getContent();

    // Ein reiner CSS-Balken ist fuer eine Suchmaschine wie fuer eine
    // Sprachausgabe ein leeres Kaestchen.
    expect($html)->toContain('62% widerspruch bei 100 bewertungen')

        // Die Einordnung steht seit dem 3. August 2026 nicht mehr sichtbar
        // im Satz, aber weiterhin im Dokument: sie ist die einzige Angabe,
        // die sich zwischen zwei Beitraegen vergleichen laesst.
        ->and($html)->toContain('<span class="visually-hidden"> &mdash; umstritten</span>');

    // Vor dem Fliesstext, nicht irgendwo auf der Seite: was zitiert werden
    // soll, muss weit oben im Dokument stehen.
    $satz = strpos($html, '62 % widerspruch');
    $fliesstext = strpos($html, 'class="body-text prose"');

    expect($satz)->toBeLessThan($fliesstext);
});

it('liefert die kommentare im ersten html, nicht per nachladen', function (): void {
    for ($i = 1; $i <= 20; $i++) {
        app(CommentService::class)->create($this->post, $this->autor, 'Antwort Nummer '.$i.'.');
    }

    $html = $this->get($this->post->canonicalUrl())->getContent();

    // Alles, was erst per Nachladen erscheint, ist fuer viele Crawler nicht
    // vorhanden - und verletzt zugleich die Vollstaendigkeitsregel des
    // Foren-Markups.
    expect($html)->toContain('Antwort Nummer 1.')
        ->and($html)->toContain('Antwort Nummer 20.');
});

it('laesst gaeste den thread ohne anmeldung lesen', function (): void {
    // Registrierungszwang zum Lesen beendet Suche und KI-Sichtbarkeit
    // gleichzeitig.
    $this->get($this->post->canonicalUrl())->assertOk();
    $this->get('/')->assertOk();
    $this->get(route('topics.index'))->assertOk();
});

it('gibt datumsangaben maschinenlesbar aus', function (): void {
    $html = $this->get($this->post->canonicalUrl())->getContent();

    expect($html)->toContain('itemprop="datePublished"')
        ->and($html)->toContain('datetime="'.$this->post->published_at->toAtomString().'"');
});

/*
 * Interne Verlinkung
 */

it('zeigt den navigationspfad sichtbar und maschinenlesbar gleich an', function (): void {
    $this->post->forceFill(['topic_id' => $this->thema->id])->save();

    $html = $this->get($this->post->canonicalUrl())->getContent();

    // Sichtbar: klatxt / Stadt. Der Beitragstitel steht als Ueberschrift
    // unmittelbar darunter und wird eine Zeile vorher nicht wiederholt.
    expect($html)->toContain('aria-label="navigationspfad"')
        ->and($html)->toContain('<a href="'.route('topics.show', $this->thema).'" class="plain">'.$this->thema->name.'</a>')
        ->and($html)->not->toContain('<span aria-current="page">'.$this->post->title.'</span>');

    // Und dieselbe Kette im Markup. Eine sichtbare Krume, die etwas anderes
    // sagt als die maschinenlesbare, ist schlimmer als gar keine.
    expect($html)->toContain('"@type":"BreadcrumbList"')
        ->and($html)->toContain('"name":"'.$this->thema->name.'"')
        ->and($html)->not->toContain('"name":"'.$this->post->title.'"');
});

it('laesst die krume auch im markup weg, wo kein thema haengt', function (): void {
    // Ohne Thema bliebe eine einstufige Kette uebrig. Sichtbar zeigt die
    // Komponente sie nicht - dann darf auch kein BreadcrumbList im Kopf
    // stehen, der einen Weg behauptet, den es nicht gibt.
    $this->post->forceFill(['topic_id' => null])->save();

    $html = $this->get($this->post->canonicalUrl())->getContent();

    expect($html)->not->toContain('aria-label="navigationspfad"')
        ->and($html)->not->toContain('"@type":"BreadcrumbList"');
});

it('laesst die krume weg, wo es keinen weg zu zeigen gibt', function (): void {
    // Auf der Startseite waere eine einstufige Krume nur eine Zeile, die
    // "klatxt" sagt - das steht schon in der Kopfzeile.
    expect($this->get('/')->getContent())->not->toContain('aria-label="navigationspfad"');
});

it('verlinkt jeden beitrag ueber themenseite und verwandte thesen', function (): void {
    $verwandt = app(PostService::class)->createPublished(
        $this->autor,
        'Ein zweiter strittiger Satz aus demselben Themenbereich',
        str_repeat('Ein hinreichend langer Text, damit die Mindestlaenge erreicht ist. ', 5),
        $this->thema,
    );

    // Weil Nutzer-URLs nicht klickbar sind, entstehen interne Links
    // ausschliesslich durch die Plattform selbst. Ohne diese Struktur bleiben
    // Threads fuer Crawler verwaist.
    $html = $this->get($this->post->canonicalUrl())->getContent();

    expect($html)->toContain(route('topics.show', $this->thema))
        ->and($html)->toContain($verwandt->canonicalUrl());

    $html = $this->get(route('topics.show', $this->thema))->getContent();

    expect($html)->toContain($this->post->canonicalUrl());
});
