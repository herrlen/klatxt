<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Report;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Die begruendete Entscheidung an die meldende Person, Art. 17 DSA.
 *
 * Nennt das Ergebnis, die Begruendung im Wortlaut und den Weg dagegen.
 * Was sie nicht nennt: wer den Inhalt geschrieben hat. Die Meldung richtet
 * sich gegen einen Inhalt, nicht gegen eine Person, und die Entscheidung
 * darueber ist kein Anlass, ein Pseudonym weiterzugeben.
 */
class ReportDecided extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly Report $report,
        private readonly bool $entfernt,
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
            ->subject('klatxt: entscheidung zu deiner meldung '.$this->report->reference)
            ->greeting('hallo,')
            ->line('über deine meldung '.$this->report->reference.' ist entschieden.')
            ->line($this->entfernt
                ? 'ergebnis: der gemeldete inhalt wurde entfernt.'
                : 'ergebnis: der gemeldete inhalt bleibt stehen.')
            ->line('begründung: '.$this->report->decision_reason);

        return $mail
            ->line('diese entscheidung ergeht nach art. 17 der verordnung (eu) 2022/2065. bist du damit nicht einverstanden, antworte auf diese adresse oder wende dich an die im impressum genannte kontaktstelle. der weg zu den gerichten steht unabhängig davon offen.')
            ->salutation('klatxt');
    }
}
