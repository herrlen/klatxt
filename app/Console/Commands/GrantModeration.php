<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ModerationLogEntry;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Vergibt und entzieht das Moderationsrecht.
 *
 * Als Kommando und nicht als Oberflaeche: eine Ansicht, in der sich Rechte
 * vergeben lassen, muesste selbst abgesichert werden - und die erste
 * Berechtigung liesse sich darueber ohnehin nicht vergeben.
 *
 * Beide Richtungen landen im Moderationsprotokoll. Wer entschieden hat,
 * laesst sich sonst spaeter nicht gegen den Zeitraum pruefen, in dem die
 * Person das Recht hatte.
 */
class GrantModeration extends Command
{
    protected $signature = 'klatxt:moderator
        {pseudonym : Das Konto, um das es geht}
        {--entziehen : Recht entziehen statt vergeben}';

    protected $description = 'Vergibt oder entzieht das Moderationsrecht';

    public function handle(): int
    {
        $pseudonym = (string) $this->argument('pseudonym');
        $konto = User::firstWhere('pseudonym', $pseudonym);

        if ($konto === null) {
            $this->error("Kein Konto mit dem Pseudonym \"{$pseudonym}\".");

            return self::FAILURE;
        }

        $entziehen = (bool) $this->option('entziehen');

        if ($entziehen && ! $konto->isModerator()) {
            $this->error("\"{$pseudonym}\" moderiert gar nicht.");

            return self::FAILURE;
        }

        if (! $entziehen && $konto->isModerator()) {
            $this->comment("\"{$pseudonym}\" moderiert bereits seit {$konto->moderator_since->format('d.m.Y')}.");

            return self::SUCCESS;
        }

        $konto->forceFill(['moderator_since' => $entziehen ? null : Carbon::now()])->save();

        ModerationLogEntry::record(
            $entziehen ? 'moderation_revoked' : 'moderation_granted',
            $konto,
            null,
            ['pseudonym' => $pseudonym],
        );

        $this->newLine();
        $this->line($entziehen
            ? "\"{$pseudonym}\" moderiert nicht mehr."
            : "\"{$pseudonym}\" kann jetzt moderieren: ".route('moderation.index'));
        $this->newLine();

        return self::SUCCESS;
    }
}
