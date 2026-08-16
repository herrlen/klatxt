<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Notifications\ErrorReport;
use App\Support\ErrorLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Throwable;

/**
 * Schickt neue Fehler aus dem Log an den Betreiber.
 *
 * Sprint 6 fuehrt Error-Monitoring als P1, und der Incident-Response-Plan
 * nennt sein Fehlen die schwaechste Stelle des ganzen Plans: die 72-Stunden-
 * Frist nach Art. 33 DSGVO laeuft ab Kenntnis, und Kenntnis entstand bis
 * hierher nur, wenn jemand von sich aus ins Log sah oder ein Dritter schrieb.
 *
 * Bewusst kein Dienst eines Dritten. Die Begruendung steht ueber dem
 * Konfigurationsblock in config/klatxt.php.
 */
class MailErrorReport extends Command
{
    protected $signature = 'klatxt:fehlerbericht {--trocken : Nur anzeigen, nichts verschicken und nichts merken}';

    protected $description = 'Meldet neue Fehler aus dem Log an den Betreiber';

    public function handle(): int
    {
        $verzeichnis = (string) config('klatxt.monitoring.error_report.log_directory');
        $standDatei = (string) config('klatxt.monitoring.error_report.state_file');
        $empfaenger = (string) (config('klatxt.monitoring.error_report.to')
            ?: config('klatxt.legal.operator.email'));

        if ($empfaenger === '') {
            $this->error('Abbruch: kein Empfaenger fuer den Fehlerbericht konfiguriert.');

            return self::FAILURE;
        }

        if (! is_dir($verzeichnis)) {
            $this->error("Abbruch: {$verzeichnis} ist kein Verzeichnis.");

            return self::FAILURE;
        }

        $trocken = (bool) $this->option('trocken');

        // Vor dem Verschicken geprueft, nicht danach: liesse sich der Stand
        // nicht schreiben, kaeme derselbe Bericht bei jedem Lauf erneut. Eine
        // Mail alle fuenfzehn Minuten mit demselben Inhalt ist schlimmer als
        // gar keine - nach dem dritten Mal liest sie niemand mehr.
        if (! $trocken && ! $this->standIstSchreibbar($standDatei)) {
            $this->error("Abbruch: {$standDatei} ist nicht beschreibbar.");

            return self::FAILURE;
        }

        $stand = $this->stand($standDatei);

        // Erster Lauf: nur den Startpunkt setzen. Sonst ginge der allererste
        // Bericht ueber die gesamte aufbewahrte Historie hinaus, und vierzehn
        // Tage Vergangenheit sagen nichts darueber, was gerade los ist.
        if ($stand === null) {
            $positionen = ErrorLog::positions($verzeichnis);

            if (! $trocken) {
                $this->merken($standDatei, $positionen);
            }

            $this->line('startpunkt gesetzt, '.count($positionen).' logdatei(en) im blick. ab dem naechsten lauf wird berichtet.');

            return self::SUCCESS;
        }

        $ergebnis = ErrorLog::scan(
            $verzeichnis,
            $stand,
            (int) config('klatxt.monitoring.error_report.max_groups'),
        );

        if ($ergebnis['total'] === 0) {
            if (! $trocken) {
                $this->merken($standDatei, $ergebnis['offsets']);
            }

            $this->line('keine neuen fehler.');

            return self::SUCCESS;
        }

        foreach ($ergebnis['groups'] as $gruppe) {
            $this->line("{$gruppe['count']}x {$gruppe['level']}: {$gruppe['message']}");
        }

        if ($trocken) {
            $this->line("{$ergebnis['total']} eintrag/eintraege, nichts verschickt.");

            return self::SUCCESS;
        }

        try {
            Notification::route('mail', $empfaenger)->notify(new ErrorReport(
                $ergebnis['total'],
                $ergebnis['distinct'],
                $ergebnis['groups'],
            ));
        } catch (Throwable $fehler) {
            // Der Stand bleibt, wie er war: was nicht angekommen ist, gilt
            // nicht als gemeldet. Der naechste Lauf nimmt diese Eintraege
            // wieder mit, zusammen mit dem Fehlschlag selbst.
            Log::error('Fehlerbericht konnte nicht verschickt werden.', [
                'grund' => $fehler->getMessage(),
            ]);

            $this->error('Der Bericht konnte nicht verschickt werden: '.$fehler->getMessage());

            return self::FAILURE;
        }

        $this->merken($standDatei, $ergebnis['offsets']);

        // Protokolliert wird die Anzahl, nie der Empfaenger: eine Mailadresse
        // gehoert nach A10 nicht ins Log.
        Log::info('Fehlerbericht verschickt', [
            'eintraege' => $ergebnis['total'],
            'meldungen' => $ergebnis['distinct'],
        ]);

        $this->line("bericht verschickt: {$ergebnis['total']} eintrag/eintraege.");

        return self::SUCCESS;
    }

    /**
     * Die zuletzt gelesenen Byte-Positionen, oder null beim ersten Lauf.
     *
     * @return array<string,int>|null
     */
    private function stand(string $datei): ?array
    {
        if (! is_file($datei)) {
            return null;
        }

        $inhalt = @file_get_contents($datei);

        if ($inhalt === false) {
            return null;
        }

        $stand = json_decode($inhalt, true);

        // Eine unlesbare Standdatei ist kein Grund zum Abbruch, aber auch
        // keiner, die Historie nachzumelden: behandelt wie der erste Lauf.
        if (! is_array($stand)) {
            return null;
        }

        return array_map(intval(...), $stand);
    }

    private function standIstSchreibbar(string $datei): bool
    {
        if (is_file($datei)) {
            return is_writable($datei);
        }

        $verzeichnis = dirname($datei);

        return is_dir($verzeichnis) && is_writable($verzeichnis);
    }

    /**
     * @param  array<string,int>  $positionen
     */
    private function merken(string $datei, array $positionen): void
    {
        $inhalt = json_encode($positionen, JSON_PRETTY_PRINT);

        if ($inhalt === false || file_put_contents($datei, $inhalt) === false) {
            throw new RuntimeException("Stand konnte nicht nach {$datei} geschrieben werden.");
        }
    }
}
