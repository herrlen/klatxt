<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Report;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Die Unterrichtung des betroffenen Kontos nach Art. 17 DSA.
 *
 * Geht nur raus, wenn tatsaechlich etwas entfernt wurde. Sie nennt die
 * Begruendung im Wortlaut - ohne die waere sie eine blosse Mitteilung, und
 * Art. 17 verlangt ausdruecklich eine Begruendung.
 *
 * Wer gemeldet hat, steht nicht darin. Das ist keine Auslassung: eine
 * Meldung ist kein Anlass, die meldende Person der gemeldeten bekannt zu
 * machen.
 */
class ContentRemoved extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly Report $report,
        private readonly bool $istBeitrag,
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
        $was = $this->istBeitrag ? 'ein beitrag von dir' : 'eine antwort von dir';

        return (new MailMessage)
            ->subject('klatxt: ein inhalt von dir wurde entfernt')
            ->greeting('hallo,')
            ->line($was.' wurde nach einer meldung geprüft und entfernt.')
            ->line('begründung: '.$this->report->decision_reason)
            ->line($this->istBeitrag
                ? 'der strang bleibt erreichbar, damit die antworten darunter nachvollziehbar bleiben. dein text ist dort nicht mehr sichtbar.'
                : 'an der stelle steht jetzt ein hinweis, damit die antworten darunter nachvollziehbar bleiben.')
            ->line('diese unterrichtung ergeht nach art. 17 der verordnung (eu) 2022/2065. hältst du die entscheidung für falsch, wende dich an die im impressum genannte kontaktstelle. der weg zu den gerichten steht unabhängig davon offen.')
            ->salutation('klatxt');
    }
}
