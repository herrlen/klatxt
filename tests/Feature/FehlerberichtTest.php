<?php

declare(strict_types=1);

use App\Notifications\ErrorReport;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/*
 * Der Fehlerbericht.
 *
 * Sprint 6 fuehrt Error-Monitoring als P1, und der Incident-Response-Plan
 * nennt sein Fehlen die schwaechste Stelle des ganzen Plans: "niemand sieht
 * hinein, solange niemand hineinsieht". Die 72-Stunden-Frist nach Art. 33
 * DSGVO laeuft ab Kenntnis - ein Vorfall, der nur im Log steht, erzeugt keine.
 *
 * Geprueft wird beides, wie bei der IP-Frist: dass der Befehl das Richtige
 * tut, und dass ihn ueberhaupt jemand aufruft.
 */

beforeEach(function (): void {
    $verzeichnis = sys_get_temp_dir().'/klatxt-fehlerbericht-'.Str::random(8);
    mkdir($verzeichnis, 0755, true);

    config([
        'klatxt.monitoring.error_report.log_directory' => $verzeichnis,
        'klatxt.monitoring.error_report.state_file' => $verzeichnis.'/stand.json',
        'klatxt.monitoring.error_report.to' => 'betrieb@example.test',
        'klatxt.monitoring.error_report.max_groups' => 20,
    ]);

    Notification::fake();
});

afterEach(function (): void {
    $verzeichnis = logVerzeichnis();

    foreach (glob($verzeichnis.'/*') ?: [] as $datei) {
        unlink($datei);
    }

    @rmdir($verzeichnis);
});

/**
 * Das Logverzeichnis dieses Laufs. Ueber die Konfiguration und nicht ueber
 * eine Eigenschaft am Testfall: die Konfiguration ist ohnehin die Quelle, aus
 * der auch der Befehl liest.
 */
function logVerzeichnis(): string
{
    return (string) config('klatxt.monitoring.error_report.log_directory');
}

function standDatei(): string
{
    return (string) config('klatxt.monitoring.error_report.state_file');
}

function fehlerzeile(string $stufe, string $text, string $zeit = '2026-08-16 10:00:00'): string
{
    return "[{$zeit}] production.{$stufe}: {$text}\n";
}

/**
 * Haengt Zeilen an eine Logdatei an, so wie es der Betrieb tut.
 */
function insLog(string $inhalt, string $datei = 'laravel.log'): void
{
    file_put_contents(logVerzeichnis().'/'.$datei, $inhalt, FILE_APPEND);
}

it('meldet beim ersten lauf nichts, sondern setzt nur den startpunkt', function (): void {
    // Sonst ginge der allererste Bericht ueber vierzehn Tage aufbewahrte
    // Historie hinaus und saegte nichts darueber, was gerade los ist.
    insLog(fehlerzeile('ERROR', 'etwas von gestern'));

    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    Notification::assertNothingSent();
    expect(standDatei())->toBeFile();
});

it('meldet, was nach dem startpunkt dazukommt', function (): void {
    insLog(fehlerzeile('ERROR', 'etwas von gestern'));
    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    insLog(fehlerzeile('ERROR', 'die datenbank ist weg'));

    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    Notification::assertSentOnDemand(
        ErrorReport::class,
        function (ErrorReport $bericht, array $kanaele, object $empfaenger): bool {
            $text = implode(' ', $bericht->toMail($empfaenger)->introLines);

            return str_contains($text, 'die datenbank ist weg')
                && ! str_contains($text, 'etwas von gestern');
        }
    );
});

it('meldet denselben eintrag kein zweites mal', function (): void {
    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    insLog(fehlerzeile('ERROR', 'einmal ist genug'));
    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    Notification::fake();

    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    Notification::assertNothingSent();
});

it('schweigt, wenn nichts passiert ist', function (): void {
    // Ein Bericht, der auch dann kommt, wenn alles in Ordnung ist, wird nach
    // zwei Wochen weggefiltert - und mit ihm der eine, auf den es ankommt.
    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    Notification::assertNothingSent();
});

it('laesst warnungen und hinweise liegen', function (): void {
    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    insLog(fehlerzeile('WARNING', 'ein abgewiesener anmeldeversuch'));
    insLog(fehlerzeile('INFO', 'ip-hashes geleert'));
    insLog(fehlerzeile('DEBUG', 'irgendwas'));

    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    Notification::assertNothingSent();
});

it('nimmt auch die stufen ueber error mit', function (): void {
    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    insLog(fehlerzeile('CRITICAL', 'kein speicher mehr'));
    insLog(fehlerzeile('EMERGENCY', 'alles steht'));

    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    Notification::assertSentOnDemand(
        ErrorReport::class,
        function (ErrorReport $bericht, array $kanaele, object $empfaenger): bool {
            $text = implode(' ', $bericht->toMail($empfaenger)->introLines);

            return str_contains($text, 'kein speicher mehr')
                && str_contains($text, 'alles steht');
        }
    );
});

it('fasst dieselbe meldung zusammen, statt sie hundertmal aufzuzaehlen', function (): void {
    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    for ($i = 0; $i < 12; $i++) {
        insLog(fehlerzeile('ERROR', 'immer dieselbe sache'));
    }

    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    Notification::assertSentOnDemand(
        ErrorReport::class,
        function (ErrorReport $bericht, array $kanaele, object $empfaenger): bool {
            $mail = $bericht->toMail($empfaenger);
            $text = implode(' ', $mail->introLines);

            return str_contains($mail->subject, '12 fehler')
                && str_contains($text, '12x ERROR')
                && str_contains($text, '1 verschiedenen meldungen');
        }
    );
});

it('haengt den stacktrace nicht an die mail', function (): void {
    // Je weniger das Haus verlaesst, desto weniger kann darin stehen, was
    // dort nicht hingehoert. Der Bericht sagt, dass etwas los ist; wo, sagt
    // das Log.
    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    insLog(fehlerzeile(
        'ERROR',
        'etwas ging schief {"exception":"[object] (RuntimeException(code: 0): etwas ging schief at /var/www/app/Support/IpHash.php:39)'
    ));
    insLog("[stacktrace]\n#0 /var/www/vendor/laravel/framework/src/Foo.php(1): bar()\n");

    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    Notification::assertSentOnDemand(
        ErrorReport::class,
        function (ErrorReport $bericht, array $kanaele, object $empfaenger): bool {
            $text = implode(' ', $bericht->toMail($empfaenger)->introLines);

            return str_contains($text, 'etwas ging schief')
                && ! str_contains($text, 'stacktrace')
                && ! str_contains($text, 'IpHash.php');
        }
    );
});

it('liest weiter, wenn das log auf eine neue datei rotiert', function (): void {
    insLog(fehlerzeile('ERROR', 'von vorgestern'), 'laravel-2026-08-14.log');
    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    insLog(fehlerzeile('ERROR', 'aus der neuen datei'), 'laravel-2026-08-16.log');

    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    Notification::assertSentOnDemand(
        ErrorReport::class,
        function (ErrorReport $bericht, array $kanaele, object $empfaenger): bool {
            return str_contains(implode(' ', $bericht->toMail($empfaenger)->introLines), 'aus der neuen datei');
        }
    );
});

it('faengt von vorn an, wenn die datei gekuerzt wurde', function (): void {
    insLog(fehlerzeile('ERROR', str_repeat('alter inhalt ', 20)));
    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    // Von Hand geleert und neu beschrieben - kuerzer als die gemerkte
    // Position. Ohne Ruecksetzung wuerde ab hier nie wieder etwas gelesen.
    file_put_contents(logVerzeichnis().'/laravel.log', fehlerzeile('ERROR', 'nach dem leeren'));

    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    Notification::assertSentOnDemand(
        ErrorReport::class,
        function (ErrorReport $bericht, array $kanaele, object $empfaenger): bool {
            return str_contains(implode(' ', $bericht->toMail($empfaenger)->introLines), 'nach dem leeren');
        }
    );
});

it('verschickt im trockenlauf nichts und merkt sich nichts', function (): void {
    insLog(fehlerzeile('ERROR', 'nur zum ansehen'));

    $this->artisan('klatxt:fehlerbericht', ['--trocken' => true])->assertSuccessful();

    Notification::assertNothingSent();
    expect(standDatei())->not->toBeFile();
});

it('zeigt im trockenlauf, was gemeldet wuerde', function (): void {
    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();
    insLog(fehlerzeile('ERROR', 'sichtbar im trockenlauf'));

    $this->artisan('klatxt:fehlerbericht', ['--trocken' => true])
        ->expectsOutputToContain('sichtbar im trockenlauf')
        ->assertSuccessful();

    Notification::assertNothingSent();
});

it('behaelt die eintraege, wenn die mail nicht rausgeht', function (): void {
    // Was nicht angekommen ist, gilt nicht als gemeldet. Sonst verschwindet
    // ein Vorfall genau dann, wenn auch der Mailweg gestoert ist - also im
    // unguenstigsten Fall.
    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();
    insLog(fehlerzeile('ERROR', 'muss erhalten bleiben'));

    $vorher = file_get_contents(standDatei());

    // Erwartet auf send() und nicht auf route(): route() ist eine echte
    // statische Methode der Fassade und laeuft am Mock vorbei, verschickt
    // wird ueber den Dispatcher.
    Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('smtp antwortet nicht'));

    $this->artisan('klatxt:fehlerbericht')->assertFailed();

    expect(file_get_contents(standDatei()))->toBe($vorher);
});

it('bricht ab, statt denselben bericht endlos zu wiederholen', function (): void {
    // Liesse sich der Stand nicht schreiben, kaeme alle fuenfzehn Minuten
    // dieselbe Mail. Das ist schlimmer als keine.
    config(['klatxt.monitoring.error_report.state_file' => logVerzeichnis().'/gibt-es-nicht/stand.json']);

    $this->artisan('klatxt:fehlerbericht')->assertFailed();

    Notification::assertNothingSent();
});

it('bricht ab, wenn kein empfaenger feststeht', function (): void {
    config([
        'klatxt.monitoring.error_report.to' => null,
        'klatxt.legal.operator.email' => '',
    ]);

    $this->artisan('klatxt:fehlerbericht')->assertFailed();

    Notification::assertNothingSent();
});

it('nimmt den betreiber, wenn keine eigene adresse gesetzt ist', function (): void {
    // Die Betreiberadresse hier setzen und nicht aus der Umgebung nehmen:
    // in der CI ist KLATXT_OPERATOR_EMAIL leer, und dann pruefte der Test
    // die Umgebung statt der Regel.
    config([
        'klatxt.monitoring.error_report.to' => null,
        'klatxt.legal.operator.email' => 'betreiber@example.test',
    ]);

    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();
    insLog(fehlerzeile('ERROR', 'geht an den betreiber'));

    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    Notification::assertSentOnDemand(
        ErrorReport::class,
        fn (ErrorReport $bericht, array $kanaele, object $empfaenger): bool => $empfaenger->routes['mail'] === 'betreiber@example.test'
    );
});

it('nennt die uebrigen meldungen, statt sie zu verschweigen', function (): void {
    // Eine Mail, die stillschweigend nur die ersten zeigt, laesst den
    // Betreiber glauben, er kenne den Umfang.
    config(['klatxt.monitoring.error_report.max_groups' => 2]);

    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    foreach (['erste', 'zweite', 'dritte', 'vierte'] as $sache) {
        insLog(fehlerzeile('ERROR', "die {$sache} sache"));
    }

    $this->artisan('klatxt:fehlerbericht')->assertSuccessful();

    Notification::assertSentOnDemand(
        ErrorReport::class,
        function (ErrorReport $bericht, array $kanaele, object $empfaenger): bool {
            return str_contains(implode(' ', $bericht->toMail($empfaenger)->introLines), '2 weitere meldung(en)');
        }
    );
});

it('geht nicht ueber die warteschlange', function (): void {
    // Ein ausgefallener Queue-Worker ist einer der Faelle, von denen der
    // Bericht erzaehlen soll. Ueber die Warteschlange verschickt, waere er
    // dann selbst das erste, was liegen bleibt.
    expect(new ErrorReport(1, 1, []))->not->toBeInstanceOf(ShouldQueue::class);
});

it('plant den auftrag auch tatsaechlich ein', function (): void {
    $eingeplant = collect(app(Schedule::class)->events())
        ->contains(fn ($event): bool => str_contains((string) $event->command, 'klatxt:fehlerbericht'));

    expect($eingeplant)->toBeTrue();
});
