<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Invitation;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Stellt Einladungslinks aus.
 *
 * Als Kommando und nicht als Oberflaeche: Einladungen verschickt bis auf
 * Weiteres nur der Betrieb, und dafuer lohnt keine Ansicht, die dann
 * dauerhaft abgesichert und gepflegt werden muss.
 *
 * Auf dem Mittwald-Hosting laufen Cronjobs ohne Argumente - dieses Kommando
 * gehoert deshalb in keinen Cronjob, sondern wird ueber SSH aufgerufen.
 */
class CreateInvitation extends Command
{
    protected $signature = 'klatxt:einladung
        {--notiz= : Interne Notiz, an wen der Link geht}
        {--tage=14 : Gueltigkeit in Tagen}
        {--anzahl=1 : Wie viele Links erzeugt werden}';

    protected $description = 'Erzeugt Einladungslinks fuer neue Konten';

    public function handle(): int
    {
        $tage = (int) $this->option('tage');
        $anzahl = (int) $this->option('anzahl');

        if ($tage < 1 || $anzahl < 1) {
            $this->error('tage und anzahl muessen mindestens 1 sein.');

            return self::FAILURE;
        }

        $gueltigBis = Carbon::now()->addDays($tage);

        $this->newLine();

        for ($i = 0; $i < $anzahl; $i++) {
            $einladung = Invitation::create([
                'code' => Invitation::newCode(),
                'label' => $this->option('notiz'),
                'expires_at' => $gueltigBis,
            ]);

            $this->line($einladung->url());
        }

        $this->newLine();
        $this->comment("Gueltig bis {$gueltigBis->format('d.m.Y H:i')}, je Link eine Anmeldung.");

        return self::SUCCESS;
    }
}
