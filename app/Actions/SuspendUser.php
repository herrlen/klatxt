<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\ModerationLogEntry;
use App\Models\User;
use App\Notifications\AccountSuspended;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Sperrt ein Konto und hebt Sperren wieder auf.
 *
 * Die Sperre nimmt das Schreibrecht, nicht den Zugang: lesen, exportieren
 * und loeschen bleiben moeglich. Eine Sperre, die jemanden von seinen
 * Betroffenenrechten abschneidet, waere keine Moderationsmassnahme mehr,
 * sondern eine Geiselnahme der eigenen Daten.
 */
class SuspendUser
{
    public const ACTION_SUSPENDED = 'user_suspended';

    public const ACTION_LIFTED = 'user_suspension_lifted';

    /**
     * @param  ?int  $tage  Null sperrt unbefristet.
     */
    public function suspend(User $user, User $moderator, string $reason, ?int $tage = null): void
    {
        if ($tage !== null && $tage < 1) {
            throw new InvalidArgumentException('Eine befristete Sperre dauert mindestens einen Tag.');
        }

        if ($user->isModerator()) {
            // Sonst sperrt sich die Moderation im Zweifel selbst aus dem
            // einzigen Backend aus, das es gibt.
            throw new InvalidArgumentException('Ein moderierendes Konto laesst sich nicht sperren.');
        }

        $bis = $tage === null ? null : Carbon::now()->addDays($tage);

        DB::transaction(function () use ($user, $moderator, $reason, $bis): void {
            $user->forceFill([
                'suspended_at' => Carbon::now(),
                'suspended_until' => $bis,
                'suspension_reason' => $reason,
                'suspended_by' => $moderator->id,
            ])->save();

            ModerationLogEntry::record(self::ACTION_SUSPENDED, $user, $moderator->id, [
                'pseudonym' => $user->pseudonym,
                'reason' => $reason,
                'until' => $bis?->toAtomString(),
            ]);
        });

        // Art. 17 DSA: die Aussetzung des Dienstes ist eine Beschraenkung
        // und wird begruendet mitgeteilt.
        $user->notify(new AccountSuspended($reason, $bis));
    }

    /**
     * Hebt eine laufende Sperre auf.
     *
     * suspended_at bleibt stehen. Die Spalten zu leeren waere ein Weg, eine
     * Massnahme unbemerkt verschwinden zu lassen - und das Protokoll haelt
     * ohnehin beides fest.
     */
    public function lift(User $user, User $moderator): void
    {
        if (! $user->isSuspended()) {
            throw new InvalidArgumentException('Dieses Konto ist nicht gesperrt.');
        }

        DB::transaction(function () use ($user, $moderator): void {
            $user->forceFill(['suspended_until' => Carbon::now()])->save();

            ModerationLogEntry::record(self::ACTION_LIFTED, $user, $moderator->id, [
                'pseudonym' => $user->pseudonym,
            ]);
        });
    }
}
