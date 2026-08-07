<?php

declare(strict_types=1);

use App\Models\Report;
use App\Notifications\AccountSuspended;
use App\Notifications\ContentRemoved;
use App\Notifications\ReportDecided;
use App\Notifications\ReportReceived;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;

/**
 * Die Mails des Meldeverfahrens, einmal wirklich gerendert.
 *
 * Der Rest der Tests prueft nur, DASS eine Benachrichtigung rausgeht. Das
 * Rendern laeuft aber durch league/commonmark - eine Abhaengigkeit, die
 * mit Laravel mitkommt und sich mit jedem Update aendern kann. Faellt sie
 * um, geht keine Mail mehr raus, und die Pflichten aus Art. 17 DSA haengen
 * genau daran.
 *
 * Geprueft wird der Inhalt, der rechtlich tragen muss: Vorgangsnummer,
 * Begruendung im Wortlaut, Hinweis auf den Rechtsbehelf.
 */
function probeMeldung(): Report
{
    return Report::create([
        'reference' => 'M-PROBE12',
        'reportable_type' => 'App\Models\Post',
        'reportable_id' => 1,
        'category' => Report::CATEGORY_HARASSMENT,
        'reason' => 'begruendung der meldung, lang genug fuer die validierung.',
        'status' => Report::STATUS_UPHELD,
        'decision_reason' => 'die aussage ist eine strafbare drohung nach § 241 stgb.',
    ]);
}

it('nennt in der eingangsbestaetigung die vorgangsnummer', function (): void {
    $html = (string) (new ReportReceived(probeMeldung()))
        ->toMail(new AnonymousNotifiable)->render();

    expect($html)->toContain('M-PROBE12')
        // Kein Hinweis darauf, wie die Entscheidung ausfallen wird.
        ->toContain('keine entscheidung');
});

it('nennt in der entscheidung begruendung und rechtsbehelf', function (): void {
    $html = (string) (new ReportDecided(probeMeldung(), true))
        ->toMail(new AnonymousNotifiable)->render();

    expect($html)->toContain('M-PROBE12')
        ->toContain('§ 241')
        ->toContain('art. 17');
});

it('nennt dem betroffenen konto die begruendung, nicht die meldende person', function (): void {
    $html = (string) (new ContentRemoved(probeMeldung(), true))
        ->toMail(new AnonymousNotifiable)->render();

    expect($html)->toContain('§ 241')
        ->toContain('art. 17')
        // Eine Meldung ist kein Anlass, die meldende Person bekannt zu machen.
        ->not->toContain('M-PROBE12');
});

it('nennt bei der sperre dauer, grund und den weg zu den eigenen daten', function (): void {
    $bis = Carbon::parse('2026-09-01 12:00:00');

    $html = (string) (new AccountSuspended('wiederholte beleidigungen trotz verwarnung.', $bis))
        ->toMail(new AnonymousNotifiable)->render();

    expect($html)->toContain('01.09.2026')
        ->toContain('wiederholte beleidigungen')
        // Eine Sperre nimmt das Schreibrecht, nicht die Betroffenenrechte.
        ->toContain('löschen')
        ->toContain('art. 17');
});

it('sagt bei der unbefristeten sperre, dass sie unbefristet ist', function (): void {
    $html = (string) (new AccountSuspended('wiederholte beleidigungen trotz verwarnung.', null))
        ->toMail(new AnonymousNotifiable)->render();

    expect($html)->toContain('unbestimmte zeit');
});
