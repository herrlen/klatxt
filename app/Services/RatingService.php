<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Rating;
use App\Models\User;
use App\Support\Controversy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Zustimmung und Widerspruch.
 *
 * Es gibt keine Benachrichtigung an die bewertete Person - Bewertungen sind
 * stumm. Und es gibt keinen Punktestand pro Person: die Zahlen haengen am
 * Beitrag, nicht am Konto.
 */
class RatingService
{
    /**
     * Setzt, wechselt oder entfernt eine Stimme.
     *
     * Dieselbe Richtung erneut zu waehlen nimmt die Stimme zurueck.
     * Rueckgabe ist die gueltige Richtung oder null, wenn keine Stimme bleibt.
     */
    public function rate(User $user, Model $rateable, string $stance): ?string
    {
        if (! in_array($stance, [Rating::AGREE, Rating::DISSENT], true)) {
            throw new InvalidArgumentException("Unbekannte Richtung: {$stance}");
        }

        return DB::transaction(function () use ($user, $rateable, $stance): ?string {
            $existing = Rating::query()
                ->where('user_id', $user->id)
                ->where('rateable_type', $rateable->getMorphClass())
                ->where('rateable_id', $rateable->getKey())
                ->lockForUpdate()
                ->first();

            $result = $stance;

            if ($existing === null) {
                Rating::create([
                    'user_id' => $user->id,
                    'rateable_type' => $rateable->getMorphClass(),
                    'rateable_id' => $rateable->getKey(),
                    'stance' => $stance,
                ]);
            } elseif ($existing->stance === $stance) {
                $existing->delete();
                $result = null;
            } else {
                $existing->update(['stance' => $stance]);
            }

            $this->refreshCounts($rateable);

            return $result;
        });
    }

    /**
     * Zaehlt die Stimmen neu aus und schreibt sie samt Umstritten-Wert
     * zurueck. Bewusst neu gezaehlt statt hoch- und runtergezaehlt: beim
     * Richtungswechsel muessten sonst zwei Zaehler gleichzeitig stimmen.
     */
    public function refreshCounts(Model $rateable): void
    {
        $counts = Rating::query()
            ->where('rateable_type', $rateable->getMorphClass())
            ->where('rateable_id', $rateable->getKey())
            ->selectRaw("
                SUM(CASE WHEN stance = ? THEN 1 ELSE 0 END) AS agree,
                SUM(CASE WHEN stance = ? THEN 1 ELSE 0 END) AS dissent
            ", [Rating::AGREE, Rating::DISSENT])
            ->first();

        $agree = (int) ($counts->agree ?? 0);
        $dissent = (int) ($counts->dissent ?? 0);

        $rateable->forceFill([
            'agree_count' => $agree,
            'dissent_count' => $dissent,
            'controversy' => Controversy::score($agree, $dissent),
        ])->save();
    }

    /**
     * Die Richtung, die diese Person gewaehlt hat - oder null.
     */
    public function stanceOf(User $user, Model $rateable): ?string
    {
        return Rating::query()
            ->where('user_id', $user->id)
            ->where('rateable_type', $rateable->getMorphClass())
            ->where('rateable_id', $rateable->getKey())
            ->value('stance');
    }
}
