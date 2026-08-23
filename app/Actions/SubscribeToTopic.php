<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Themen abonnieren und abbestellen.
 *
 * Der Unterschied zu FollowUser ist nicht technisch, sondern der Grund,
 * warum es hier eine Mail geben darf: ein Thema gehoert niemandem. Jeder
 * Beitrag darin loest dieselbe Zusammenfassung aus, unabhaengig von Autor,
 * Reichweite und Stimmenlage. Ein Abo auf gefolgte Personen waere das
 * Gegenteil - es machte Reichweite zum Verteilkanal - und bleibt
 * ausgeschlossen, solange A3 steht.
 *
 * Was hier nicht passiert: kein Zaehler je Thema, keine Sortierung nach
 * Abonnentenzahl, keine Empfehlung "das abonnieren andere auch".
 */
class SubscribeToTopic
{
    public function subscribe(User $user, Topic $topic): void
    {
        /*
         * insertOrIgnore und kein updateOrInsert: bestand das Abo schon,
         * bleibt der alte created_at stehen. Der Zeitstempel ist der
         * Einwilligungsnachweis nach Art. 7 Abs. 1 DSGVO - ein zweiter
         * Klick auf ein gesetztes Haekchen darf ihn nicht nach vorne
         * schieben.
         */
        DB::table('topic_subscriptions')->insertOrIgnore([
            'user_id' => $user->id,
            'topic_id' => $topic->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function unsubscribe(User $user, Topic $topic): void
    {
        DB::table('topic_subscriptions')
            ->where('user_id', $user->id)
            ->where('topic_id', $topic->id)
            ->delete();
    }

    /**
     * Setzt den Stand auf genau diese Themen.
     *
     * Bewusst als Differenz und nicht als "alles loeschen, alles neu
     * schreiben": Letzteres waere zwei Zeilen kuerzer und wuerde bei jedem
     * Speichern den Einwilligungszeitpunkt jedes bestehenden Abos auf
     * heute setzen. Der Nachweis waere damit wertlos - er sagte nur noch,
     * wann jemand zuletzt das Formular abgeschickt hat.
     *
     * @param  list<int>  $topicIds
     */
    public function sync(User $user, array $topicIds): void
    {
        $gewuenscht = array_values(array_unique(array_map('intval', $topicIds)));

        // Nur Themen, die es wirklich gibt. Eine erfundene ID im Formular
        // liefe sonst in den Fremdschluessel und damit in einen 500er.
        $gueltig = Topic::query()->whereIn('id', $gewuenscht)->pluck('id')->all();

        $bestehend = $this->subscribedTopicIds($user);

        $neu = array_diff($gueltig, $bestehend);
        $entfallen = array_diff($bestehend, $gueltig);

        if ($neu !== []) {
            DB::table('topic_subscriptions')->insertOrIgnore(
                array_map(fn (int $id): array => [
                    'user_id' => $user->id,
                    'topic_id' => $id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ], array_values($neu))
            );
        }

        if ($entfallen !== []) {
            DB::table('topic_subscriptions')
                ->where('user_id', $user->id)
                ->whereIn('topic_id', $entfallen)
                ->delete();
        }
    }

    /**
     * Beendet alle Abos eines Kontos - der Weg hinter dem Abmeldelink.
     */
    public function unsubscribeAll(User $user): void
    {
        DB::table('topic_subscriptions')->where('user_id', $user->id)->delete();
    }

    /**
     * @return list<int>
     */
    public function subscribedTopicIds(User $user): array
    {
        return DB::table('topic_subscriptions')
            ->where('user_id', $user->id)
            ->pluck('topic_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
