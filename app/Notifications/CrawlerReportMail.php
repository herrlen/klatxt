<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Der quartalsweise Crawler-Audit als Mail.
 *
 * Wie der Fehlerbericht nicht ueber die Warteschlange: der Bericht kommt
 * viermal im Jahr, und wenn ausgerechnet dann der Worker steht, faellt er
 * ein Vierteljahr aus, ohne dass es jemandem auffiele.
 */
class CrawlerReportMail extends Notification
{
    /**
     * @param  array{gesamt:int, seit:?string, bis:?string, crawler:array<string, array{gesamt:int, bestaetigt:int, unbestaetigt:int, fehlseiten:int}>}  $bericht
     */
    public function __construct(
        private readonly array $bericht,
        private readonly int $tage,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("klatxt: crawler-bericht über {$this->tage} tage")
            ->greeting('hallo,');

        if ($this->bericht['gesamt'] === 0) {
            return $mail
                ->line("in den letzten {$this->tage} tagen hat kein crawler die seite geholt.")
                ->line('das ist kein leeres ergebnis, sondern der auffälligste befund, den dieser bericht haben kann: suche und antwortmaschinen sind die einzigen zulaufkanäle, die klatxt hat.')
                ->line('prüfen: robots.txt, sitemap, erreichbarkeit.')
                ->salutation('klatxt');
        }

        $mail->line("{$this->bericht['gesamt']} besuche, {$this->bericht['seit']} bis {$this->bericht['bis']}.");

        foreach ($this->bericht['crawler'] as $name => $zahlen) {
            $mail->line(sprintf(
                '%s: %d besuche, davon %d bestätigt und %d nicht, %d fehlseiten',
                $name,
                $zahlen['gesamt'],
                $zahlen['bestaetigt'],
                $zahlen['unbestaetigt'],
                $zahlen['fehlseiten'],
            ));
        }

        $fehlend = array_diff(array_keys((array) config('seo.crawlers')), array_keys($this->bericht['crawler']));

        if ($fehlend !== []) {
            $mail->line('nicht vorbeigekommen: '.implode(', ', $fehlend).'.');
        }

        return $mail
            ->line('viele unbestätigte besuche heißen, dass sich jemand als suchmaschine ausgibt. viele fehlseiten heißen, dass ein crawler eine liste abarbeitet, die nicht mehr stimmt.')
            ->salutation('klatxt');
    }
}
