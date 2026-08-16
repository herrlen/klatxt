<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Erzeugt einen IndexNow-Schluessel.
 *
 * Kein Konto, keine Anmeldung: der Schluessel ist selbst gewaehlt und wird
 * dadurch gueltig, dass er zugleich unter /{key}.txt auf dieser Domain
 * liegt. Wer dort ablegen kann, darf Adressen dieser Domain melden - das ist
 * der ganze Nachweis.
 *
 * Dasselbe Muster wie klatxt:pepper: der Wert wird ausgegeben, nicht
 * geschrieben. Eine .env, die ein Befehl anfasst, ist eine .env, die beim
 * naechsten Deployment anders aussieht als gedacht.
 */
class GenerateIndexNowKey extends Command
{
    protected $signature = 'klatxt:indexnow-schluessel';

    protected $description = 'Erzeugt einen Schluessel fuer KLATXT_INDEXNOW_KEY';

    public function handle(): int
    {
        // 32 Byte als Hex: 64 Zeichen aus [a-f0-9] und damit innerhalb der
        // von der Spezifikation erlaubten 8 bis 128 Zeichen.
        $schluessel = bin2hex(random_bytes(32));

        $this->line('KLATXT_INDEXNOW_KEY='.$schluessel);
        $this->newLine();
        $this->line('in die .env des servers eintragen. die schluesseldatei entsteht daraus von selbst:');
        $this->line(rtrim((string) config('app.url'), '/').'/'.$schluessel.'.txt');

        return self::SUCCESS;
    }
}
