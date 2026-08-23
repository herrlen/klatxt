<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\TopicDigestService;
use Illuminate\Console\Command;

/**
 * Verschickt die taegliche Zusammenfassung der abonnierten Themen.
 *
 * Einmal am Tag ueber den Scheduler, siehe routes/console.php. Der Befehl
 * ist wiederholbar: was verschickt wurde, steht in users.digest_sent_at,
 * und ein zweiter Lauf am selben Tag findet nichts mehr. Ein
 * ausgefallener Lauf holt dagegen alles nach - der Zeitraum haengt am
 * letzten Versand und nicht an "den letzten 24 Stunden".
 *
 * --trocken zeigt, was hinausginge, und verschickt nichts. Gedacht fuer
 * den Blick vor dem ersten echten Lauf: eine Mail an alle Konten ist
 * nichts, was man zurueckholen kann.
 */
class SendTopicDigest extends Command
{
    protected $signature = 'klatxt:themen-digest {--trocken : Nur anzeigen, nichts verschicken}';

    protected $description = 'Verschickt die taegliche Zusammenfassung der abonnierten Themen';

    public function handle(TopicDigestService $digest): int
    {
        if (config('klatxt.notifications.new_in_subscribed_topic') !== true) {
            $this->warn('Abgeschaltet in config/klatxt.php (notifications.new_in_subscribed_topic). Nichts verschickt.');

            return self::SUCCESS;
        }

        if ($this->option('trocken')) {
            return $this->trockenlauf($digest);
        }

        $anzahl = $digest->send();

        $this->line($anzahl === 0
            ? 'nichts zu verschicken.'
            : $anzahl.' zusammenfassung'.($anzahl === 1 ? '' : 'en').' verschickt.');

        return self::SUCCESS;
    }

    private function trockenlauf(TopicDigestService $digest): int
    {
        $zeilen = [];

        foreach ($digest->faellig() as $konto) {
            $themen = $digest->collect($konto);

            if ($themen->isEmpty()) {
                continue;
            }

            $zeilen[] = [
                $konto->pseudonym,
                $themen->count(),
                $themen->sum(fn (array $eintrag): int => $eintrag['beitraege']->count()),
            ];
        }

        if ($zeilen === []) {
            $this->line('nichts zu verschicken.');

            return self::SUCCESS;
        }

        $this->table(['Konto', 'Themen', 'Beitraege'], $zeilen);
        $this->line(count($zeilen).' mail'.(count($zeilen) === 1 ? '' : 's').' gingen hinaus. Nichts verschickt (--trocken).');

        return self::SUCCESS;
    }
}
