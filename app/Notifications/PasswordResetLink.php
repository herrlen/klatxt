<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Die Mail zum Zuruecksetzen des Passworts. Nennt bewusst kein Pseudonym
 * und keine weiteren Kontodaten: die Mail geht an eine Adresse, von der wir
 * in diesem Moment nicht wissen, wer sie gerade liest.
 *
 * Ueber die Warteschlange, aus demselben Grund wie bei VerifyEmail: ein
 * ausgefallener Mailserver darf keine Fehlerseite erzeugen. Hier kommt
 * hinzu, dass die Antwort ohnehin immer gleich lautet - ob es das Konto
 * gibt, soll das Formular nicht verraten, und ein Fehler beim Versand
 * wuerde genau das tun.
 */
class PasswordResetLink extends ResetPassword implements ShouldQueue
{
    use Queueable;

    /**
     * @param  mixed  $notifiable
     */
    protected function buildMailMessage($url): MailMessage
    {
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('klatxt: passwort zuruecksetzen')
            ->greeting('hallo,')
            ->line('fuer diese adresse wurde ein neues passwort angefordert.')
            ->action('neues passwort setzen', $url)
            ->line("der link gilt {$minutes} minuten.")
            ->line('hast du das nicht angefordert, ignoriere diese mail - dein passwort bleibt unveraendert.')
            ->salutation('klatxt');
    }
}
