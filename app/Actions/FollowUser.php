<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Folgen und Entfolgen - und sonst nichts.
 *
 * Die Aufzaehlung dessen, was hier nicht passiert, ist der eigentliche
 * Inhalt dieser Klasse: keine Benachrichtigung an die gefolgte Person,
 * kein Eintrag in irgendeinen Feed, kein Zaehler, der irgendwo hochlaeuft.
 * A3 laesst das Folgen seit dem 8. August 2026 zu und zieht die Grenze
 * genau dort.
 *
 * Wer hier spaeter eine Benachrichtigung ergaenzt, aendert zuerst A3.
 */
class FollowUser
{
    public function follow(User $follower, User $followed): void
    {
        if ($follower->is($followed)) {
            // Kein stiller No-Op: sich selbst zu folgen ist kein
            // Sonderfall, den man wegdruecken sollte, sondern ein Aufruf,
            // der so nie gemeint war.
            throw new InvalidArgumentException('Ein Konto kann sich nicht selbst folgen.');
        }

        /*
         * insertOrIgnore statt firstOrCreate: zwei gleichzeitige Klicks auf
         * denselben Knopf laufen sonst in den Unique-Index. Das Ergebnis
         * ist in beiden Faellen dasselbe - eine Beziehung -, und genau das
         * soll der zweite Klick auch bekommen.
         */
        DB::table('follows')->insertOrIgnore([
            'follower_id' => $follower->id,
            'followed_id' => $followed->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function unfollow(User $follower, User $followed): void
    {
        DB::table('follows')
            ->where('follower_id', $follower->id)
            ->where('followed_id', $followed->id)
            ->delete();
    }

    public function follows(?User $follower, User $followed): bool
    {
        if ($follower === null) {
            return false;
        }

        return DB::table('follows')
            ->where('follower_id', $follower->id)
            ->where('followed_id', $followed->id)
            ->exists();
    }
}
