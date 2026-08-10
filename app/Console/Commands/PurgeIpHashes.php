<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Consent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Leert abgelaufene IP-Hashes aus den Einwilligungsnachweisen.
 *
 * Die Frist stand von Anfang an an drei Stellen - in der Migration, in
 * config/klatxt.php und woertlich in der Datenschutzerklaerung ("der hash im
 * einwilligungsnachweis wird nach 7 tagen geleert"). Nur ausgefuehrt hat sie
 * niemand: bis zum 10. August 2026 gab es keinen einzigen geplanten Auftrag,
 * obwohl der Scheduler minuetlich lief. Eine zugesagte Loeschfrist, die kein
 * Code einloest, ist keine Frist, sondern eine Behauptung.
 *
 * Geleert wird nur der Hash. Der Nachweis selbst bleibt bestehen - Art. 7
 * Abs. 1 DSGVO verlangt, dass die Einwilligung nachweisbar ist, und dafuer
 * genuegt, welche Fassung wann akzeptiert wurde. Die Herkunft gehoert nicht
 * dauerhaft dazu.
 */
class PurgeIpHashes extends Command
{
    protected $signature = 'klatxt:ip-hashes-leeren {--trocken : Nur zaehlen, nichts aendern}';

    protected $description = 'Leert IP-Hashes in Einwilligungsnachweisen nach Ablauf der Frist';

    public function handle(): int
    {
        $tage = (int) config('klatxt.privacy.ip_retention_days');

        // Eine Frist von 0 wuerde jeden Hash sofort loeschen, eine negative
        // in die Zukunft rechnen. Beides ist mit Sicherheit ein Vertippen in
        // der Konfiguration und nicht der Wunsch, hier alles zu leeren.
        if ($tage < 1) {
            $this->error("Abbruch: ip_retention_days ist {$tage}, erwartet wird mindestens 1.");

            return self::FAILURE;
        }

        $grenze = now()->subDays($tage);

        $faellig = Consent::query()
            ->whereNotNull('ip_hash')
            ->where('accepted_at', '<', $grenze);

        $anzahl = (clone $faellig)->count();

        if ($this->option('trocken')) {
            $this->line("{$anzahl} hash(es) waeren faellig (aelter als {$tage} tage).");

            return self::SUCCESS;
        }

        if ($anzahl === 0) {
            $this->line('nichts zu leeren.');

            return self::SUCCESS;
        }

        // update() statt einer Schleife ueber Modelle: es geht um eine
        // Spalte, und die Zeitstempel der Nachweise sollen sich davon nicht
        // bewegen - ein geaendertes updated_at saehe aus, als waere am
        // Nachweis etwas geaendert worden.
        $geleert = $faellig->toBase()->update(['ip_hash' => null]);

        // Protokolliert wird die Anzahl, nie ein Hash und nie eine Kennung.
        // Der Eintrag ist der Nachweis, dass die Frist eingehalten wurde.
        Log::info('IP-Hashes nach Fristablauf geleert', [
            'anzahl' => $geleert,
            'frist_tage' => $tage,
        ]);

        $this->line("{$geleert} hash(es) geleert.");

        return self::SUCCESS;
    }
}
