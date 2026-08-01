<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail as BaseVerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Die Bestaetigungsmail des Double-Opt-in. Text auf Deutsch und in der
 * Kleinschreibung der Marke.
 */
class VerifyEmail extends BaseVerifyEmail
{
    /**
     * @param  mixed  $notifiable
     */
    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject('klatxt: adresse bestaetigen')
            ->greeting('hallo,')
            ->line('du hast dir auf klatxt ein konto angelegt. bitte bestaetige, dass dir diese adresse gehoert.')
            ->action('adresse bestaetigen', $url)
            ->line('der link gilt 60 minuten.')
            ->line('warst du das nicht, ist nichts weiter zu tun - ohne bestaetigung bleibt das konto stumm und wird nach kurzer zeit entfernt.')
            ->salutation('klatxt');
    }
}
