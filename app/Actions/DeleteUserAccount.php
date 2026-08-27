<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Comment;
use App\Models\DeletionLogEntry;
use App\Models\Post;
use App\Models\User;
use App\Models\Vote;
use App\Services\VoteService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Kontoloeschung nach Art. 17 DSGVO.
 *
 * Die eine Entscheidung, die hier steckt: Beitraege und Kommentare werden
 * anonymisiert, nicht geloescht. Wuerden sie mitgehen, zerfiele jeder
 * Strang, an dem das Konto beteiligt war - Antworten anderer Leute wuerden
 * sinnlos, obwohl die ihre Beitraege behalten wollen. Das stuetzt sich auf
 * das berechtigte Interesse an der Integritaet oeffentlicher Diskussionen
 * (Art. 6 Abs. 1 lit. f) und muss in der Datenschutzerklaerung stehen und
 * vor dem Loeschen sichtbar sein - beides ist der Preis dafuer.
 *
 * Anonymisierung heisst hier wirklich Anonymisierung: user_id wird null und
 * das Pseudonym wird nirgends aufgehoben. Ein Feld "author_label" mit dem
 * alten Namen waere eine Loeschung, die den Namen behaelt - also keine.
 *
 * Stimmen gehen dagegen mit. Eine Stimme ist reine Meinungsaeusserung ohne
 * eigenen Textwert; sie anonymisiert stehen zu lassen hiesse, die Wirkung
 * der Person auf fremde Beitraege dauerhaft zu konservieren. Die Zaehler
 * der betroffenen Beitraege werden danach neu ausgezaehlt, damit sie nicht
 * auseinanderlaufen.
 */
class DeleteUserAccount
{
    public function __construct(private readonly VoteService $votes) {}

    /**
     * Gibt die anonyme Vorgangsnummer zurueck, mit der die betroffene
     * Person auf den Vorgang verweisen kann, ohne dass wir sie
     * identifizieren koennen.
     */
    public function __invoke(User $user): string
    {
        return DB::transaction(function () use ($user): string {
            // Vor dem Loeschen merken, welche Objekte ihre Zaehler neu
            // brauchen - danach sind die Stimmen weg.
            $affected = $user->votes()
                ->get(['votable_type', 'votable_id'])
                ->map(fn (Vote $vote): array => [$vote->votable_type, $vote->votable_id])
                ->unique(fn (array $pair): string => $pair[0].':'.$pair[1]);

            $counts = [
                'posts_anonymised' => $user->posts()->count(),
                'comments_anonymised' => $user->comments()->count(),
                'votes_deleted' => $user->votes()->count(),
                'consents_deleted' => $user->consents()->count(),

                /*
                 * Die Zugriffstoken der App.
                 *
                 * Sie haengen polymorph am Konto und haben deshalb keinen
                 * Fremdschluessel, der sie mitnehmen koennte - sie muessen
                 * ausdruecklich geloescht werden, und das geschieht ein
                 * paar Zeilen weiter unten.
                 *
                 * Gezaehlt gehoeren sie, weil ein Token den Geraetenamen
                 * traegt, den jemand selbst vergeben hat ("iPhone von
                 * Len"). Das ist ein personenbezogenes Datum, und der
                 * Nachweis nach Art. 17 soll sagen, was geloescht wurde.
                 */
                'tokens_deleted' => $user->tokens()->count(),

                // Beide Richtungen: die eigenen Abos und die Beziehungen,
                // in denen dieses Konto das gefolgte ist. Sie verschwinden
                // ueber cascadeOnDelete mit der Zeile, gezaehlt werden sie
                // vorher - ein Loeschprotokoll, das eine Datenart
                // verschweigt, ist als Nachweis unvollstaendig.
                'follows_deleted' => DB::table('follows')
                    ->where('follower_id', $user->id)
                    ->orWhere('followed_id', $user->id)
                    ->count(),

                // Aus demselben Grund wie die Zeile darueber: die Abos
                // gehen ueber cascadeOnDelete mit, und was verschwindet,
                // gehoert gezaehlt.
                'topic_subscriptions_deleted' => DB::table('topic_subscriptions')
                    ->where('user_id', $user->id)
                    ->count(),

                // Beide Richtungen, wie bei den Folgen: die eigenen
                // Blockaden und die, in denen dieses Konto das blockierte
                // ist. Sie gehen ueber cascadeOnDelete mit - ein
                // Loeschprotokoll, das eine Datenart verschweigt, ist als
                // Nachweis unvollstaendig.
                'blocks_deleted' => DB::table('blocks')
                    ->where('blocker_id', $user->id)
                    ->orWhere('blocked_id', $user->id)
                    ->count(),
            ];

            $user->votes()->delete();

            /*
             * Die Token hier und nicht im API-Controller.
             *
             * Dort standen sie bis zum 27. August 2026, und damit galten
             * sie nur fuer den einen Weg: wer sein Konto ueber die Website
             * loeschte, liess seine App-Token stehen. tokenable ist
             * polymorph und hat keinen Fremdschluessel, es raeumt also
             * auch niemand hinterher auf - die Zeilen samt Geraetenamen
             * blieben liegen.
             *
             * Eine Loeschung, die davon abhaengt, welchen Knopf jemand
             * gedrueckt hat, ist keine. Sie steht deshalb an der Stelle,
             * die beide Wege gemeinsam haben.
             */
            $user->tokens()->delete();

            // Nicht ueber die Beziehung, sondern direkt: ein Massenupdate
            // ohne Model-Events. Die Texte sollen unveraendert bleiben,
            // nur der Personenbezug faellt weg.
            Post::query()->where('user_id', $user->id)->update(['user_id' => null]);
            Comment::query()->where('user_id', $user->id)->update(['user_id' => null]);

            // Einwilligungen, Folge- und Blockade-Beziehungen, Themen-Abos
            // und Sitzungen haengen am Konto und gehen mit ihm (consents,
            // follows, blocks und topic_subscriptions ueber
            // cascadeOnDelete).
            DB::table('sessions')->where('user_id', $user->id)->delete();

            $user->delete();

            $reference = (string) Str::uuid();

            DeletionLogEntry::create([
                'reference' => $reference,
                ...$counts,
                'deleted_at' => now(),
            ]);

            // Erst nach dem Loeschen neu auszaehlen, sonst zaehlen wir die
            // gerade entfernten Stimmen noch mit.
            $affected->each(function (array $pair): void {
                $votable = $pair[0]::find($pair[1]);

                if ($votable !== null) {
                    $this->votes->refreshCounts($votable);
                }
            });

            return $reference;
        });
    }
}
