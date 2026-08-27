<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Blockieren und Blockade aufheben (A3, seit dem 26. August 2026).
 *
 * Was das Blockieren tut: die Beitraege und Antworten des blockierten
 * Kontos werden dem blockierenden nicht mehr angezeigt, und das blockierte
 * Konto kann nicht mehr auf dessen Beitraege antworten.
 *
 * Was es ausdruecklich NICHT tut - jede dieser Zeilen ist eine Grenze aus
 * A3, keine fehlende Funktion:
 *
 *   - Es aendert keine Zahl. Die Stimme eines blockierten Kontos zaehlt
 *     weiter, in jedem Zaehler und in jedem Balken. Waere es anders, liesse
 *     sich der Widerspruchsbalken durch Blockieren verschieben - und ein
 *     manipulierbarer Balken entwertet das Signaturelement.
 *   - Es benachrichtigt niemanden. Das blockierte Konto erfaehrt nichts.
 *   - Es loescht nichts. Fuer alle anderen bleibt alles stehen.
 *   - Es ersetzt keine Meldung. Wer rechtswidrige Inhalte sieht, meldet sie
 *     weiterhin (Art. 16 DSA); Blockieren richtet sich an das eigene
 *     Erleben, Melden an uns.
 */
class BlockUser
{
    public function block(User $blocker, User $blocked): void
    {
        if ($blocker->is($blocked)) {
            // Kein stiller No-Op: sich selbst zu blockieren ist kein
            // Sonderfall, den man wegdrueckt, sondern ein Aufruf, der so
            // nie gemeint war. Dieselbe Haltung wie in FollowUser.
            throw new InvalidArgumentException('Ein Konto kann sich nicht selbst blockieren.');
        }

        /*
         * insertOrIgnore statt firstOrCreate: zwei gleichzeitige Klicks auf
         * denselben Knopf liefen sonst in den Unique-Index. Das Ergebnis
         * ist in beiden Faellen dasselbe - eine Blockade -, und genau das
         * soll der zweite Klick auch bekommen.
         */
        DB::table('blocks')->insertOrIgnore([
            'blocker_id' => $blocker->id,
            'blocked_id' => $blocked->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function unblock(User $blocker, User $blocked): void
    {
        DB::table('blocks')
            ->where('blocker_id', $blocker->id)
            ->where('blocked_id', $blocked->id)
            ->delete();
    }

    /** Hat dieses Konto jenes blockiert? */
    public function blocks(?User $blocker, User $blocked): bool
    {
        if ($blocker === null) {
            return false;
        }

        return DB::table('blocks')
            ->where('blocker_id', $blocker->id)
            ->where('blocked_id', $blocked->id)
            ->exists();
    }

    /**
     * Die Konten, die dieses Konto blockiert hat - als Liste von ids.
     *
     * Fuer das Ausblenden in einem Thread: eine Abfrage statt einer je
     * Antwort. Ohne das kostet das Anzeigen eines Threads mit hundert
     * Antworten hundert zusaetzliche Abfragen.
     *
     * @return list<int>
     */
    public function blockedIds(?User $blocker): array
    {
        if ($blocker === null) {
            return [];
        }

        return DB::table('blocks')
            ->where('blocker_id', $blocker->id)
            ->pluck('blocked_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * Darf dieses Konto auf den Beitrag jenes Kontos antworten?
     *
     * Die Frage ist die Gegenrichtung: nicht "habe ich blockiert", sondern
     * "hat mich jemand blockiert". Ohne diese Sperre waere das Blockieren
     * halb - man saehe die Person nicht mehr, sie schriebe aber weiter
     * unter die eigenen Beitraege.
     *
     * Null bei $autor deckt den anonymisierten Beitrag ab: nach einer
     * Kontoloeschung gibt es niemanden, der blockiert haben koennte.
     */
    public function mayReplyTo(User $schreiber, ?User $autor): bool
    {
        if ($autor === null) {
            return true;
        }

        return ! $this->blocks($autor, $schreiber);
    }
}
