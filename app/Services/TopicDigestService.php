<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use App\Notifications\TopicDigest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Die taegliche Zusammenfassung der abonnierten Themen.
 *
 * Einmal am Tag und nicht je Beitrag: eine Mail pro Veroeffentlichung ist
 * bei einem ruhigen Thema angenehm und bei einem lebhaften der Grund, das
 * Abo zu kuendigen - bevor jemand merkt, dass die Diskussion gut war.
 *
 * Sortiert wird innerhalb eines Themas nach Strittigkeit, mit derselben
 * Regel wie die Liste ("umstritten"). Nach Aktivitaet oder Zustimmung zu
 * sortieren waere hier besonders verfuehrerisch und besonders falsch: eine
 * Mail ist der eine Kanal, den niemand ueberfliegt, und was oben steht,
 * wird gelesen. Oben steht, was strittig ist.
 */
class TopicDigestService
{
    /**
     * Verschickt alle faelligen Zusammenfassungen.
     *
     * @return int Zahl der verschickten Mails
     */
    public function send(): int
    {
        /*
         * Der Schalter stand seit jeher in config/klatxt.php unter
         * 'notifications' - bis zum 23. August 2026 ohne etwas, das ihn
         * gelesen haette. Jetzt liest ihn diese Zeile.
         */
        if (config('klatxt.notifications.new_in_subscribed_topic') !== true) {
            return 0;
        }

        $verschickt = 0;
        $grenze = $this->mailGrenze();

        foreach ($this->faellig() as $konto) {
            if ($verschickt >= $grenze) {
                /*
                 * Kein stiller Abbruch: was hier liegen bleibt, kommt beim
                 * naechsten Lauf zuerst - faellig() sortiert nach dem
                 * laengsten Warten -, aber es steht im Log, damit jemand
                 * merkt, dass die Zahl der Abonnenten das Kontingent
                 * erreicht hat.
                 */
                Log::warning('Themen-Zusammenfassung an der Versandgrenze abgebrochen.', [
                    'verschickt' => $verschickt,
                    'grenze' => $grenze,
                ]);

                break;
            }

            $themen = $this->collect($konto);

            /*
             * Nichts Neues, keine Mail. Und der Zeitstempel bleibt stehen:
             * wuerde er trotzdem fortgeschrieben, fielen Beitraege aus dem
             * Zeitraum zwischen dem letzten Lauf und jetzt lautlos aus der
             * naechsten Zusammenfassung.
             */
            if ($themen->isEmpty()) {
                continue;
            }

            $konto->notify(new TopicDigest($themen));

            $konto->forceFill(['digest_sent_at' => now()])->save();

            $verschickt++;
        }

        return $verschickt;
    }

    /**
     * Was seit der letzten Zusammenfassung dazugekommen ist, nach Thema.
     *
     * @return Collection<int, array{thema: Topic, beitraege: Collection<int, Post>, weitere: int}>
     */
    public function collect(User $user): Collection
    {
        $abos = DB::table('topic_subscriptions')
            ->where('user_id', $user->id)
            ->pluck('created_at', 'topic_id');

        if ($abos->isEmpty()) {
            return collect();
        }

        $themen = Topic::query()->whereIn('id', $abos->keys())->orderBy('name')->get();

        return $themen
            ->map(function (Topic $thema) use ($abos, $user): array {
                /*
                 * Der Startpunkt je Thema ist der spaetere von beiden:
                 * der letzte Versand und der Zeitpunkt des Abos. Ohne das
                 * bekaeme ein frisch abonniertes Thema beim ersten Lauf
                 * alles, was seit dem letzten Versand entstanden ist -
                 * also Beitraege aus einer Zeit, in der niemand dieses
                 * Thema abonniert hatte.
                 */
                $ab = collect([
                    $user->digest_sent_at,
                    $abos->get($thema->id),
                ])->filter()->map(fn ($wert) => Carbon::parse($wert))->max();

                $alle = $this->neueBeitraege($thema, $ab);
                $gezeigt = $alle->take($this->grenze());

                return [
                    'thema' => $thema,
                    'beitraege' => $gezeigt,
                    // Was die Grenze abschneidet, wird gezaehlt und in der
                    // Mail genannt. Eine stille Kappung liest sich wie
                    // Vollstaendigkeit.
                    'weitere' => $alle->count() - $gezeigt->count(),
                ];
            })
            ->filter(fn (array $eintrag): bool => $eintrag['beitraege']->isNotEmpty())
            ->values();
    }

    /**
     * @return Collection<int, Post>
     */
    private function neueBeitraege(Topic $thema, ?Carbon $ab): Collection
    {
        return Post::query()
            ->published()
            ->notRemoved()->notWithdrawn()
            ->whereNotNull('slug')
            ->where('topic_id', $thema->id)
            ->when($ab !== null, fn ($query) => $query->where('published_at', '>', $ab))
            ->sorted('umstritten')
            // Eine Grenze ueber der Anzeigegrenze: so laesst sich sagen,
            // wie viele nicht in der Mail stehen, ohne einen zweiten
            // Zaehl-Durchlauf ueber dieselbe Tabelle.
            ->limit($this->grenze() * 5)
            ->get();
    }

    /**
     * Empfaenger: Konten mit mindestens einem Abo, bestaetigter Adresse
     * und ohne Sperre.
     *
     * Die Sperre nimmt das Schreiben, nicht das Lesen - eine laufende
     * Zusammenfassung waere aber eine Einladung zurueck in eine
     * Diskussion, aus der jemand gerade herausgenommen wurde. Sie ruht
     * deshalb und endet nicht: nach Ablauf der Sperre laeuft sie weiter.
     *
     * @return Collection<int, User>
     */
    public function faellig(): Collection
    {
        return User::query()
            ->whereNotNull('email_verified_at')
            ->whereIn('id', DB::table('topic_subscriptions')->distinct()->pluck('user_id'))
            /*
             * Wer am laengsten nichts bekommen hat, kommt zuerst. Ohne
             * diese Reihenfolge traefe eine erreichte Versandgrenze immer
             * dieselben Konten am Ende der Liste - sie bekaemen nie eine
             * Zusammenfassung und wuessten nicht, warum.
             */
            ->orderByRaw('digest_sent_at IS NULL DESC')
            ->orderBy('digest_sent_at')
            ->get()
            ->reject(fn (User $konto): bool => $konto->isSuspended())
            ->values();
    }

    private function grenze(): int
    {
        return (int) config('klatxt.digest.max_posts_per_topic', 10);
    }

    private function mailGrenze(): int
    {
        return (int) config('klatxt.digest.max_mails_per_run', 300);
    }
}
