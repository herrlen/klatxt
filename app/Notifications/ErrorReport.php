<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Fehlerbericht an den Betreiber.
 *
 * Ausdruecklich NICHT ueber die Warteschlange, anders als jede andere Mail im
 * Projekt: ein ausgefallener Queue-Worker ist genau einer der Faelle, von
 * denen dieser Bericht erzaehlen soll. Ueber die Warteschlange verschickt,
 * waere er dann selbst das erste, was liegen bleibt - und der Ausfall bliebe
 * unbemerkt, weil die Nachricht ueber den Ausfall im Ausfall steckt.
 *
 * Der Bericht nennt Meldung, Anzahl und Zeitraum, aber keinen Stacktrace und
 * keine Kennung. Er soll sagen, dass etwas los ist, nicht die Untersuchung
 * ersetzen; die findet im Log statt.
 */
class ErrorReport extends Notification
{
    /**
     * @param  int  $total  Anzahl der Eintraege insgesamt
     * @param  int  $distinct  Anzahl verschiedener Meldungen
     * @param  list<array{level:string,message:string,count:int,first:string,last:string}>  $groups
     */
    public function __construct(
        private readonly int $total,
        private readonly int $distinct,
        private readonly array $groups,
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
            ->subject("klatxt: {$this->total} fehler im log")
            ->greeting('hallo,')
            ->line("seit dem letzten bericht stehen {$this->total} fehler im log, in {$this->distinct} verschiedenen meldungen.");

        foreach ($this->groups as $gruppe) {
            $zeitraum = $gruppe['first'] === $gruppe['last']
                ? $gruppe['last']
                : $gruppe['first'].' bis '.$gruppe['last'];

            $mail->line("{$gruppe['count']}x {$gruppe['level']} — {$gruppe['message']} ({$zeitraum})");
        }

        // Gekuerzt wird gezaehlt, nicht verschwiegen: eine Mail, die
        // stillschweigend nur die ersten zwanzig zeigt, laesst den Betreiber
        // glauben, er kenne den Umfang.
        $rest = $this->distinct - count($this->groups);

        if ($rest > 0) {
            $mail->line("{$rest} weitere meldung(en) stehen nur im log.");
        }

        return $mail
            ->line('das vollständige log liegt in storage/logs auf dem produktionsserver.')
            ->salutation('klatxt');
    }
}
