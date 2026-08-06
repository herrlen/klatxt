<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Report;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Eingangsbestaetigung einer Meldung nach Art. 16 Abs. 4 DSA.
 *
 * Nennt die Vorgangsnummer und den Weg, aber nicht den gemeldeten Inhalt:
 * die Mail geht an eine Adresse, die nicht bestaetigt ist, und darf deshalb
 * nichts enthalten, was ueber die Meldung selbst hinausgeht.
 *
 * Ueber die Warteschlange, wie die uebrigen Mails: ein ausgefallener
 * Mailserver darf die Meldung nicht verhindern - der Vorgang liegt zu
 * diesem Zeitpunkt bereits protokolliert in der Datenbank.
 */
class ReportReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly Report $report) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('klatxt: deine meldung ist eingegangen')
            ->greeting('hallo,')
            ->line('deine meldung ist bei uns eingegangen und wird geprüft.')
            ->line('vorgangsnummer: '.$this->report->reference)
            ->line('sobald darüber entschieden ist, bekommst du die entscheidung mit begründung an diese adresse.')
            ->line('diese mail ist keine entscheidung und kein hinweis darauf, wie sie ausfallen wird.')
            ->salutation('klatxt');
    }
}
