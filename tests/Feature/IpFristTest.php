<?php

declare(strict_types=1);

use App\Models\Consent;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;

/*
 * Die Loeschfrist fuer IP-Hashes.
 *
 * RechtstexteTest prueft bereits, dass die Datenschutzerklaerung dieselbe
 * Zahl nennt wie die Konfiguration. Das ist die eine Haelfte. Bis zum
 * 10. August 2026 fehlte die andere, und zwar vollstaendig: es gab keinen
 * Code, der die Frist ausfuehrt, und keinen geplanten Auftrag, der ihn
 * aufgerufen haette. Die Zusage stand in der Migration, in der Konfiguration
 * und woertlich auf der Seite - eingeloest hat sie niemand.
 *
 * Deshalb prueft diese Datei beides: dass der Befehl das Richtige tut, und
 * dass er ueberhaupt laeuft. Ein Befehl, den nichts aufruft, ist so viel wert
 * wie kein Befehl.
 */

function nachweis(string $hash, int $vorTagen): Consent
{
    return Consent::create([
        'user_id' => User::factory()->create()->id,
        'document_type' => Consent::TYPE_PRIVACY,
        'document_version' => '2026-08-01',
        'accepted_at' => now()->subDays($vorTagen),
        'ip_hash' => $hash,
    ]);
}

it('leert einen hash nach ablauf der frist', function (): void {
    $tage = (int) config('klatxt.privacy.ip_retention_days');
    $alt = nachweis(str_repeat('a', 64), $tage + 1);

    $this->artisan('klatxt:ip-hashes-leeren')->assertSuccessful();

    expect($alt->fresh()->ip_hash)->toBeNull();
});

it('laesst einen hash innerhalb der frist stehen', function (): void {
    $tage = (int) config('klatxt.privacy.ip_retention_days');

    // Einen Tag vor Ablauf. Die Grenze selbst zu treffen waere ein Test auf
    // die Uhr, nicht auf die Regel.
    $frisch = nachweis(str_repeat('b', 64), max(0, $tage - 1));

    $this->artisan('klatxt:ip-hashes-leeren')->assertSuccessful();

    expect($frisch->fresh()->ip_hash)->not->toBeNull();
});

it('laesst den nachweis selbst bestehen', function (): void {
    // Der Kern der Sache: Art. 7 Abs. 1 DSGVO verlangt den Nachweis der
    // Einwilligung. Geleert wird die Herkunft, nicht der Beleg.
    $tage = (int) config('klatxt.privacy.ip_retention_days');
    $alt = nachweis(str_repeat('c', 64), $tage + 30);

    $this->artisan('klatxt:ip-hashes-leeren')->assertSuccessful();

    $nachher = $alt->fresh();

    expect($nachher)->not->toBeNull()
        ->and($nachher->document_type)->toBe(Consent::TYPE_PRIVACY)
        ->and($nachher->document_version)->toBe('2026-08-01')
        ->and($nachher->accepted_at->toDateTimeString())->toBe($alt->accepted_at->toDateTimeString());
});

it('ruehrt den zeitstempel des nachweises nicht an', function (): void {
    // Ein bewegtes updated_at saehe aus, als waere am Nachweis etwas
    // geaendert worden - bei einem Beleg, der nie geaendert werden darf.
    $tage = (int) config('klatxt.privacy.ip_retention_days');
    $alt = nachweis(str_repeat('d', 64), $tage + 1);
    $vorher = $alt->updated_at?->toDateTimeString();

    $this->artisan('klatxt:ip-hashes-leeren')->assertSuccessful();

    expect($alt->fresh()->updated_at?->toDateTimeString())->toBe($vorher);
});

it('aendert im trockenlauf nichts', function (): void {
    $tage = (int) config('klatxt.privacy.ip_retention_days');
    $alt = nachweis(str_repeat('e', 64), $tage + 1);

    $this->artisan('klatxt:ip-hashes-leeren', ['--trocken' => true])->assertSuccessful();

    expect($alt->fresh()->ip_hash)->not->toBeNull();
});

it('bricht bei einer unsinnigen frist ab, statt alles zu leeren', function (): void {
    // Eine 0 in der Konfiguration ist ein Vertippen und nicht der Wunsch,
    // saemtliche Hashes sofort zu verlieren.
    config(['klatxt.privacy.ip_retention_days' => 0]);
    $alt = nachweis(str_repeat('f', 64), 90);

    $this->artisan('klatxt:ip-hashes-leeren')->assertFailed();

    expect($alt->fresh()->ip_hash)->not->toBeNull();
});

it('plant den auftrag auch tatsaechlich ein', function (): void {
    // Der Punkt, an dem es zuletzt gescheitert ist: der Scheduler lief
    // minuetlich, aber es war nichts eingeplant.
    $eingeplant = collect(app(Schedule::class)->events())
        ->contains(fn ($event): bool => str_contains((string) $event->command, 'klatxt:ip-hashes-leeren'));

    expect($eingeplant)->toBeTrue();
});
