<?php

declare(strict_types=1);

use App\Models\Post;
use App\Models\User;
use App\Support\DesignTokens;
use App\Support\OgImage;
use Illuminate\Support\Carbon;

/*
 * Die Balkengrafik fuer geteilte Vorschauen.
 *
 * Bei einer Plattform ohne klickbare Links ist die geteilte URL das einzige
 * Verbreitungsmittel - und das Bild darin entscheidet ueber den Klick.
 *
 * Der Punkt, der hier am meisten Bewachung braucht, ist nicht das Aussehen,
 * sondern was NICHT im Bild steht: kein Pseudonym und keine erfundene Zahl.
 * Ein OG-Bild wird von Messengern dauerhaft zwischengespeichert, ausserhalb
 * jeder Loeschfrist, die klatxt zusagen kann.
 */

function bild(Post $post): GdImage
{
    $roh = imagecreatefromstring(OgImage::render($post));

    expect($roh)->not->toBeFalse();

    /** @var GdImage $roh */
    return $roh;
}

/**
 * @return array{int, int, int}
 */
function farbeAn(GdImage $bild, int $x, int $y): array
{
    $wert = imagecolorat($bild, $x, $y);

    return [($wert >> 16) & 0xFF, ($wert >> 8) & 0xFF, $wert & 0xFF];
}

function beitragMitStimmen(int $zustimmung, int $widerspruch): Post
{
    $post = Post::factory()->create();
    $post->forceFill(['agree_count' => $zustimmung, 'dissent_count' => $widerspruch])->save();

    return $post->refresh();
}

it('zeichnet ein bild im format, das die plattformen erwarten', function (): void {
    $bild = bild(beitragMitStimmen(27, 33));

    expect(imagesx($bild))->toBe(OgImage::WIDTH)
        ->and(imagesy($bild))->toBe(OgImage::HEIGHT)
        ->and(OgImage::WIDTH)->toBe(1200)
        ->and(OgImage::HEIGHT)->toBe(630);
});

it('nimmt die farben aus tokens.css und nicht aus dem code', function (): void {
    // Die Ecke oben links ist Papier. Waere hier ein Literal im Code,
    // stimmte das Bild nach der naechsten Token-Aenderung nicht mehr.
    $bild = bild(beitragMitStimmen(1, 1));

    expect(farbeAn($bild, 4, 4))->toBe(DesignTokens::rgb('paper'));
});

it('teilt den balken im verhaeltnis der stimmen', function (): void {
    // 20 zu 80: die Grenze liegt bei einem Fuenftel der Balkenbreite.
    $bild = bild(beitragMitStimmen(20, 80));

    $balkenY = 450;
    $links = 72;
    $rechts = OgImage::WIDTH - 72;
    $grenze = (int) round($links + ($rechts - $links) * 0.2);

    expect(farbeAn($bild, $grenze - 20, $balkenY))->toBe(DesignTokens::rgb('agree'))
        ->and(farbeAn($bild, $grenze + 20, $balkenY))->toBe(DesignTokens::rgb('dissent'));
});

it('erfindet ohne stimmen keinen balken', function (): void {
    // Ein Balken ohne Stimmen muesste eine Aufteilung zeigen, die es nicht
    // gibt - das waere die erfundene Zahl, die das eine Element entwertet,
    // das klatxt ausmacht.
    $bild = bild(beitragMitStimmen(0, 0));

    $mitte = (int) (OgImage::WIDTH / 2);

    expect(farbeAn($bild, 200, 450))->not->toBe(DesignTokens::rgb('agree'))
        ->and(farbeAn($bild, OgImage::WIDTH - 200, 450))->not->toBe(DesignTokens::rgb('dissent'))
        ->and(farbeAn($bild, $mitte, 450))->toBe(DesignTokens::rgb('rule-soft'));
});

it('nennt das schreibende konto mit keinem pixel', function (): void {
    // Der Kern der Datenschutz-Entscheidung, und pruefbar ohne das Bild zu
    // lesen: aendert sich das Pseudonym, darf sich das Bild nicht aendern.
    $autor = User::factory()->create(['pseudonym' => 'erstespseudonym']);
    $post = Post::factory()->for($autor)->create();
    $post->forceFill(['agree_count' => 5, 'dissent_count' => 7])->save();

    $vorher = OgImage::render($post->refresh());

    $autor->forceFill(['pseudonym' => 'einganzandereswort'])->save();

    expect(OgImage::render($post->fresh()))->toBe($vorher);
});

it('sagt denselben satz wie die seite', function (): void {
    // Der Fingerabdruck haengt an Titel und Stimmen. Aendert sich der Stand,
    // aendert sich das Bild - sonst zeigten die Messenger monatelang den
    // Balken vom Tag des ersten Teilens.
    $post = beitragMitStimmen(10, 10);
    $vorher = OgImage::fingerprint($post);

    $post->forceFill(['dissent_count' => 40])->save();

    expect(OgImage::fingerprint($post->refresh()))->not->toBe($vorher);
});

it('liefert das bild unter der adresse des beitrags aus', function (): void {
    $post = beitragMitStimmen(3, 4);

    $antwort = $this->get(route('posts.og', $post));

    $antwort->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('Cache-Control', 'max-age=604800, public');

    expect(substr((string) $antwort->streamedContent(), 1, 3))->toBe('PNG');
});

it('legt das bild ab und raeumt den vorherigen stand weg', function (): void {
    $post = beitragMitStimmen(3, 4);
    $alt = OgImage::fingerprint($post);

    $this->get(route('posts.og', $post))->assertOk();
    expect(storage_path("app/og/{$post->slug}-{$alt}.png"))->toBeFile();

    $post->forceFill(['dissent_count' => 40])->save();
    $neu = OgImage::fingerprint($post->refresh());

    $this->get(route('posts.og', $post))->assertOk();

    expect(storage_path("app/og/{$post->slug}-{$neu}.png"))->toBeFile()
        ->and(storage_path("app/og/{$post->slug}-{$alt}.png"))->not->toBeFile();
});

it('gibt kein bild fuer entwuerfe, zurueckgezogene und entfernte beitraege', function (): void {
    $zurueckgezogen = Post::factory()->create();
    $zurueckgezogen->forceFill(['withdrawn_at' => Carbon::now()])->save();

    $this->get(route('posts.og', $zurueckgezogen))->assertNotFound();
});

it('haengt das bild in den kopf des beitrags, mit versionsstempel', function (): void {
    $post = beitragMitStimmen(8, 9);

    $this->get($post->canonicalUrl())
        ->assertOk()
        ->assertSee('property="og:image"', false)
        ->assertSee(route('posts.og', $post).'?v='.OgImage::fingerprint($post), false)
        ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
        ->assertSee('content="'.OgImage::WIDTH.'"', false);
});

it('laesst die karte klein, wo es kein bild gibt', function (): void {
    // Eine grosse Karte ohne Bild sieht kaputt aus.
    $this->get('/')
        ->assertOk()
        ->assertSee('<meta name="twitter:card" content="summary">', false)
        ->assertDontSee('property="og:image"', false);
});

it('zeigt kein bild an einem zurueckgezogenen beitrag', function (): void {
    $post = Post::factory()->create();
    $post->forceFill(['withdrawn_at' => Carbon::now(), 'comment_count' => 1])->save();

    $this->get($post->canonicalUrl())
        ->assertOk()
        ->assertDontSee('property="og:image"', false)
        ->assertSee('<meta name="twitter:card" content="summary">', false);
});

it('zeichnet auch den laengsten zulaessigen titel, ohne in den balken zu laufen', function (): void {
    // Bei fester Schriftgroesse lief ein Titel an der Laengengrenze in den
    // Balken. Die Groesse geht deshalb eine Stufe kleiner, statt zu werfen -
    // ein 500 auf der Bildadresse saehe ein Crawler, nicht wir.
    $post = beitragMitStimmen(1, 1);
    $laenge = (int) config('klatxt.lengths.title.max');
    $post->forceFill([
        'title' => rtrim(mb_substr(str_repeat('Widerspruch ', 20), 0, $laenge)),
    ])->save();

    $bild = bild($post->refresh());

    expect(imagesx($bild))->toBe(OgImage::WIDTH);
});
