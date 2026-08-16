<?php

declare(strict_types=1);

use App\Notifications\CrawlerReportMail;
use App\Support\CrawlerLog;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/*
 * Erreichbarkeitssonde und Crawler-Audit.
 *
 * Beide sind Ueberwachung, und bei Ueberwachung ist die wichtigste
 * Eigenschaft nicht, dass sie im Normalfall schweigt, sondern dass sie im
 * Ernstfall etwas sagt. Genau darauf zielen diese Tests.
 */

beforeEach(function (): void {
    config([
        'app.url' => 'https://klatxt.test',

        // Die CI legt ihre .env aus .env.example an, und dort sind die
        // KLATXT_-Schluessel zwar vorhanden, aber leer - dann greift der
        // Default hinter env() nicht und es gaebe keinen Empfaenger.
        'klatxt.legal.operator.email' => 'betrieb@example.test',
    ]);
});

it('schlaegt an, wenn die eigene adresse nicht antwortet', function (): void {
    $log = Log::spy();
    Http::fake(['*' => Http::response('', 503)]);

    $this->artisan('klatxt:erreichbarkeit')->assertFailed();

    // Der Alarmweg ist der Fehlerbericht, und der liest genau diese Stufe.
    $log->shouldHaveReceived('error')
        ->withArgs(fn (string $meldung): bool => str_contains($meldung, 'nicht erreichbar'));
});

it('schweigt, wenn die seite antwortet', function (): void {
    Http::fake(['*' => Http::response('ok', 200)]);

    $this->artisan('klatxt:erreichbarkeit')->assertSuccessful();
});

it('gibt sich der eigenen messung als monitor zu erkennen', function (): void {
    // Ohne das zaehlte die Sonde alle fuenf Minuten als Leserin - 288
    // erfundene Aufrufe am Tag, und erfundene Zahlen gibt es hier nicht.
    Http::fake(['*' => Http::response('ok', 200)]);

    $this->artisan('klatxt:erreichbarkeit')->assertSuccessful();

    Http::assertSent(fn ($anfrage): bool => str_contains(
        (string) $anfrage->header('User-Agent')[0],
        'monitor',
    ));
});

it('sondiert keine adresse, die nicht oeffentlich ist', function (): void {
    // Lokal zeigt APP_URL auf http://localhost. Eine Sonde darauf beweist
    // nichts und schlaegt nur Laerm.
    Http::fake();
    config(['app.url' => 'http://localhost']);

    $this->artisan('klatxt:erreichbarkeit')->assertSuccessful();

    Http::assertNothingSent();
});

it('plant sonde und crawler-bericht ein', function (): void {
    $geplant = collect(app(Schedule::class)->events())
        ->map(fn ($event): string => (string) $event->command);

    expect($geplant->contains(fn (string $b): bool => str_contains($b, 'klatxt:erreichbarkeit')))->toBeTrue()
        ->and($geplant->contains(fn (string $b): bool => str_contains($b, 'klatxt:crawler-bericht')))->toBeTrue();
});

it('zaehlt bestaetigte und unbestaetigte besuche getrennt', function (): void {
    $verzeichnis = sys_get_temp_dir().'/klatxt-bots-'.Str::random(8);
    mkdir($verzeichnis, 0755, true);

    $heute = now()->toDateString();
    file_put_contents($verzeichnis.'/bots-'.$heute.'.log', implode('', [
        "[{$heute} 10:00:00] production.INFO: crawler {\"crawler\":\"googlebot\",\"bestaetigt\":true,\"pfad\":\"/\",\"status\":200}\n",
        "[{$heute} 10:01:00] production.INFO: crawler {\"crawler\":\"googlebot\",\"bestaetigt\":true,\"pfad\":\"/x\",\"status\":410}\n",
        "[{$heute} 10:02:00] production.INFO: crawler {\"crawler\":\"googlebot\",\"bestaetigt\":false,\"pfad\":\"/\",\"status\":200}\n",
        "[{$heute} 10:03:00] production.INFO: crawler {\"crawler\":\"openai\",\"bestaetigt\":true,\"pfad\":\"/\",\"status\":200}\n",
    ]));

    $bericht = CrawlerLog::summary($verzeichnis, 90);

    expect($bericht['gesamt'])->toBe(4)
        ->and($bericht['crawler']['googlebot']['gesamt'])->toBe(3)
        ->and($bericht['crawler']['googlebot']['bestaetigt'])->toBe(2)
        ->and($bericht['crawler']['googlebot']['unbestaetigt'])->toBe(1)
        // 410 zaehlt als Fehlseite: ein Crawler, der sie reihenweise
        // bekommt, arbeitet eine veraltete Liste ab.
        ->and($bericht['crawler']['googlebot']['fehlseiten'])->toBe(1)
        // Haeufigstes zuerst.
        ->and(array_key_first($bericht['crawler']))->toBe('googlebot');

    array_map('unlink', glob($verzeichnis.'/*') ?: []);
    @rmdir($verzeichnis);
});

it('behandelt ausbleibende crawler als befund, nicht als leeres ergebnis', function (): void {
    // Eine Plattform ohne klickbare Links lebt von genau diesen Besuchen.
    Notification::fake();

    $this->artisan('klatxt:crawler-bericht', ['--tage' => 1, '--mail' => true])
        ->expectsOutputToContain('kein gutes zeichen')
        ->assertSuccessful();

    Notification::assertSentOnDemand(
        CrawlerReportMail::class,
        function (CrawlerReportMail $bericht, array $kanaele, object $empfaenger): bool {
            $text = implode(' ', $bericht->toMail($empfaenger)->introLines);

            return str_contains($text, 'kein crawler');
        }
    );
});
