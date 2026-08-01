<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail as BaseVerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Die Bestaetigungsmail des Double-Opt-in. Text auf Deutsch und in der
 * Kleinschreibung der Marke.
 *
 * Ueber die Warteschlange, nicht im Request. Der Versand haengt an einem
 * fremden Dienst, und der faellt irgendwann aus - passiert das im Request,
 * bekommt jemand einen Fehler angezeigt, obwohl sein Konto laengst angelegt
 * ist. Genau so ist es in Produktion passiert: Konto und Einwilligungen
 * standen in der Datenbank, die Registrierung endete trotzdem in einem
 * 500er.
 *
 * In der Warteschlange wird der Versand stattdessen wiederholt und landet
 * im schlimmsten Fall in failed_jobs - sichtbar, aber ohne Schaden fuer
 * die Person davor.
 */
class VerifyEmail extends BaseVerifyEmail implements ShouldQueue
{
    use Queueable;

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
