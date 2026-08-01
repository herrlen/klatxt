<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Erzeugt einen Pepper fuer die IP-Hashes.
 *
 * Bewusst nur Ausgabe, kein Schreiben in die .env: ein Wechsel des Peppers
 * entwertet alle bestehenden Hashes und macht sie untereinander
 * unvergleichbar. Das soll niemand aus Versehen beim Deployment ausloesen.
 */
class GenerateIpPepper extends Command
{
    protected $signature = 'klatxt:pepper';

    protected $description = 'Erzeugt einen zufaelligen Pepper fuer KLATXT_IP_PEPPER';

    public function handle(): int
    {
        $this->newLine();
        $this->line('KLATXT_IP_PEPPER='.base64_encode(random_bytes(32)));
        $this->newLine();
        $this->comment('In die .env uebernehmen. Nicht ins Repo.');
        $this->comment('Ein spaeterer Wechsel entwertet alle bestehenden IP-Hashes.');

        return self::SUCCESS;
    }
}
