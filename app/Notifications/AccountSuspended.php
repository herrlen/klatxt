<?php

declare(strict_types=1);

namespace App\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Die Unterrichtung ueber eine Kontosperre, Art. 17 DSA.
 *
 * Die Aussetzung des Dienstes ist eine Beschraenkung im Sinne der
 * Verordnung - sie braucht dieselbe Begruendung wie das Entfernen eines
 * Inhalts, und denselben Hinweis auf den Weg dagegen.
 */
class AccountSuspended extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $reason,
        private readonly ?CarbonInterface $bis,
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
        return (new MailMessage)
            ->subject('klatxt: dein konto kann vorerst nicht schreiben')
            ->greeting('hallo,')
            ->line($this->bis === null
                ? 'dein konto ist auf unbestimmte zeit vom schreiben ausgeschlossen.'
                : 'dein konto ist bis zum '.$this->bis->format('d.m.Y').' vom schreiben ausgeschlossen.')
            ->line('begründung: '.$this->reason)
            ->line('lesen kannst du weiterhin. auch der export deiner daten und das löschen deines kontos bleiben offen - beides findest du unter „mein konto".')
            ->line('diese unterrichtung ergeht nach art. 17 der verordnung (eu) 2022/2065. hältst du die maßnahme für falsch, wende dich an die im impressum genannte kontaktstelle. der weg zu den gerichten steht unabhängig davon offen.')
            ->salutation('klatxt');
    }
}
