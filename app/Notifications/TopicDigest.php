<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Post;
use App\Models\Topic;
use App\Support\Contest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;

/**
 * Die taegliche Zusammenfassung der abonnierten Themen.
 *
 * Was in dieser Mail steht, ist der Titel und der Stand des
 * Widerspruchsbalkens - kein Anriss des Beitragstexts. Das hat einen
 * Grund, der ueber Kuerze hinausgeht: Mailprogramme verlinken URLs im Text
 * selbsttaetig, und ein Beitrag, der eine Adresse enthaelt, haette sie
 * damit als Link in der Mail. In der Oberflaeche ist genau das
 * ausgeschlossen (A1).
 *
 * Ueber die Warteschlange, wie jede Mail hier: der Versand haengt an einem
 * fremden Dienst, und der faellt irgendwann aus.
 */
class TopicDigest extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  Collection<int, array{thema: Topic, beitraege: Collection<int, Post>, weitere: int}>  $themen
     */
    public function __construct(private readonly Collection $themen) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $anzahl = $this->themen->sum(fn (array $eintrag): int => $eintrag['beitraege']->count());

        $mail = (new MailMessage)
            ->subject(__('klatxt.digest.subject', ['anzahl' => $anzahl]))
            ->greeting(__('klatxt.digest.greeting'))
            ->line(__('klatxt.digest.intro'));

        foreach ($this->themen as $eintrag) {
            $mail->line('**'.$this->markdownSicher($eintrag['thema']->name).'**');

            foreach ($eintrag['beitraege'] as $beitrag) {
                /*
                 * Titel und Stand in einem Absatz, der Titel als Link.
                 *
                 * Drei Absaetze je Beitrag - Titel, Stand, nackte Adresse -
                 * waren bei zehn Beitraegen eine Mail, durch die man
                 * scrollt statt sie zu lesen. Die Adresse steckt jetzt im
                 * Titel; das ist zugleich der Unterschied zwischen einer
                 * Zeile, die ein Mailprogramm selbst verlinkt, und einer,
                 * die wir selbst gesetzt haben.
                 */
                $mail->line(sprintf(
                    '[%s](%s)',
                    $this->markdownSicher($beitrag->title),
                    $beitrag->canonicalUrl(),
                ));

                /*
                 * Eigene Zeile und kein harter Umbruch im selben Absatz:
                 * die zwei Leerzeichen, die CommonMark dafuer verlangt,
                 * ueberleben den Weg durch MailMessage nicht - im
                 * gerenderten HTML stand danach kein einziges <br>, und
                 * Titel und Stand liefen ineinander.
                 */
                $mail->line($this->stand($beitrag));
            }

            if ($eintrag['weitere'] > 0) {
                $mail->line(__('klatxt.digest.more', ['anzahl' => $eintrag['weitere']]));
            }
        }

        return $mail
            ->line(__('klatxt.digest.manage'))
            ->action(__('klatxt.digest.unsubscribe'), $this->abmeldelink($notifiable))
            ->salutation('klatxt');
    }

    /**
     * Genau die Zeile, die auch unter dem Balken auf der Seite steht.
     *
     * Ueber Contest::statement() und nicht nachgerechnet: Zahlen in einer
     * Mail muessen mit den sichtbaren uebereinstimmen (F8), und zwei
     * Rechenwege ueber dieselben Stimmen laufen frueher oder spaeter
     * auseinander. Die Methode traegt ausserdem die Entscheidungen mit,
     * die in diesem Satz stecken - welche Seite genannt wird und was beim
     * ausgeglichenen Stand gilt.
     *
     * Null Stimmen liefert null. Dann steht in der Mail, dass noch niemand
     * bewertet hat, statt einer erfundenen Prozentzahl.
     */
    private function stand(Post $beitrag): string
    {
        return Contest::statement($beitrag->agree_count, $beitrag->dissent_count)
            ?? __('klatxt.digest.no_votes');
    }

    /**
     * Nutzertext in einer Markdown-Mail.
     *
     * Ein Titel gehoert der schreibenden Person und kann jedes Zeichen
     * enthalten. Eine eckige Klammer darin zerlegt sonst den Link, in den
     * er gesetzt wird - im harmlosen Fall sieht die Zeile kaputt aus, im
     * unangenehmen zeigt sie auf eine fremde Adresse.
     */
    private function markdownSicher(string $text): string
    {
        return str_replace(['[', ']', '(', ')'], ['\\[', '\\]', '\\(', '\\)'], $text);
    }

    /**
     * Ein Klick, kein Login: der Link ist signiert und laeuft nicht ab.
     *
     * Ohne Ablauf, weil eine Abmeldung, die an einer abgelaufenen Frist
     * scheitert, in der Praxis als "abgemeldet" verbucht wird und
     * trotzdem weiter Mails schickt. Die Signatur haengt am Konto - mehr
     * als die eigenen Abos laesst sich damit nicht beenden.
     */
    private function abmeldelink(object $notifiable): string
    {
        /*
         * getRouteKey() und nicht getKey(): Konten laufen ueber ihr
         * Pseudonym, nicht ueber die ID. Der Grund steht in
         * User::getRouteKeyName() - eine fortlaufende ID verraet, wie
         * viele Konten es gibt und in welcher Reihenfolge sie entstanden
         * sind. Das gilt auch fuer einen Link, den nur ein Konto sieht.
         */
        return URL::signedRoute('subscriptions.unsubscribe', ['user' => $notifiable->getRouteKey()]);
    }
}
