<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\VotingClosed;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Models\Vote;
use App\Support\Controversy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Zustimmung und Widerspruch.
 *
 * Bewertungen sind stumm: es geht keine Benachrichtigung an die bewertete
 * Person. Und es gibt keinen Punktestand pro Konto - die Zahlen haengen am
 * Beitrag, nicht an der Person.
 */
class VoteService
{
    /**
     * Setzt, wechselt oder entfernt eine Stimme.
     *
     * Dieselbe Richtung erneut zu waehlen nimmt die Stimme zurueck.
     * Rueckgabe ist die gueltige Richtung oder null, wenn keine bleibt.
     */
    public function cast(User $user, Post|Comment $votable, string $value): ?string
    {
        if (! in_array($value, Vote::castable(), true)) {
            throw new InvalidArgumentException("Unbekannte Richtung: {$value}");
        }

        /*
         * Das Bewertungsfenster, serverseitig durchgesetzt.
         *
         * Vor der Transaktion und ohne Ausnahme fuer die Ruecknahme: nach
         * Ablauf steht der Stand fest, und "fest" heisst auch, dass eine
         * bereits abgegebene Stimme nicht mehr verschwindet. Waere die
         * Ruecknahme offen, liesse sich ein abgeschlossenes Ergebnis
         * nachtraeglich verschieben - nur langsamer.
         */
        if ($votable->votingClosed()) {
            throw new VotingClosed;
        }

        return DB::transaction(function () use ($user, $votable, $value): ?string {
            $existing = Vote::query()
                ->where('user_id', $user->id)
                ->where('votable_type', $votable->getMorphClass())
                ->where('votable_id', $votable->getKey())
                ->lockForUpdate()
                ->first();

            $result = $value;

            if ($existing === null) {
                Vote::create([
                    'user_id' => $user->id,
                    'votable_type' => $votable->getMorphClass(),
                    'votable_id' => $votable->getKey(),
                    'value' => $value,
                ]);
            } elseif ($existing->value === $value) {
                $existing->delete();
                $result = null;
            } else {
                $existing->update(['value' => $value]);
            }

            $this->refreshCounts($votable);

            return $result;
        });
    }

    /**
     * Nimmt eine abgegebene Stimme zurueck (API: DELETE /votes/{id}).
     *
     * cast() kann das auch - dieselbe Richtung noch einmal zu waehlen
     * entfernt die Stimme. Fuer das Web ist das richtig: dort ist der Pfeil
     * ein Umschalter, und es gibt nur einen Knopf.
     *
     * Ueber die API waere es die falsche Bauart. Ein DELETE, das intern
     * "waehle dasselbe noch einmal" bedeutet, ist nicht idempotent: wer ihn
     * zweimal schickt - nach einem Verbindungsabbruch etwa - hat beim
     * zweiten Mal wieder abgestimmt. Genau das darf ein DELETE nicht.
     *
     * Deshalb hier ausdruecklich: entfernen, wenn da; sonst nichts tun.
     *
     * Das Bewertungsfenster gilt auch fuer die Ruecknahme, aus demselben
     * Grund wie in cast(): nach Ablauf steht der Stand fest, und "fest"
     * heisst auch, dass eine bereits abgegebene Stimme nicht mehr
     * verschwindet.
     */
    public function withdraw(User $user, Vote $vote): void
    {
        if ($vote->user_id !== $user->id) {
            throw new InvalidArgumentException('Diese Stimme gehoert einem anderen Konto.');
        }

        $votable = $vote->votable;

        if ($votable instanceof Post || $votable instanceof Comment) {
            if ($votable->votingClosed()) {
                throw new VotingClosed;
            }
        }

        DB::transaction(function () use ($vote, $votable): void {
            $vote->delete();

            if ($votable !== null) {
                $this->refreshCounts($votable);
            }
        });
    }

    /**
     * Zaehlt die Stimmen neu aus und schreibt sie samt Umstritten-Wert
     * zurueck. Bewusst neu gezaehlt statt hoch- und runtergezaehlt: beim
     * Richtungswechsel muessten sonst zwei Zaehler gleichzeitig stimmen.
     */
    public function refreshCounts(Model $votable): void
    {
        $counts = Vote::query()
            ->where('votable_type', $votable->getMorphClass())
            ->where('votable_id', $votable->getKey())
            ->selectRaw('
                SUM(CASE WHEN value = ? THEN 1 ELSE 0 END) AS agree,
                SUM(CASE WHEN value = ? THEN 1 ELSE 0 END) AS dissent
            ', [Vote::LIKE, Vote::DISLIKE])
            ->first();

        $agree = (int) ($counts->agree ?? 0);
        $dissent = (int) ($counts->dissent ?? 0);

        $votable->forceFill([
            'agree_count' => $agree,
            'dissent_count' => $dissent,
            'controversy' => Controversy::score($agree, $dissent),
        ])->save();
    }

    /** Die Richtung, die dieses Konto gewaehlt hat - oder null. */
    public function valueOf(User $user, Model $votable): ?string
    {
        return Vote::query()
            ->where('user_id', $user->id)
            ->where('votable_type', $votable->getMorphClass())
            ->where('votable_id', $votable->getKey())
            ->value('value');
    }

    /**
     * Die eigenen Stimmen zu vielen Objekten auf einmal, als
     * [id => richtung].
     *
     * Ein Thread mit hundert Kommentaren braucht sonst hundert Abfragen,
     * nur um hundertmal einen Pfeil einzufaerben.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public function valuesFor(?User $user, string $votableType, array $ids): array
    {
        if ($user === null || $ids === []) {
            return [];
        }

        return Vote::query()
            ->where('user_id', $user->id)
            ->where('votable_type', $votableType)
            ->whereIn('votable_id', $ids)
            ->pluck('value', 'votable_id')
            ->all();
    }
}
