<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiProblem;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePostVoteRequest;
use App\Http\Requests\Api\V1\StoreVoteRequest;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Models\Vote;
use App\Services\VoteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Zustimmung und Widerspruch (A10).
 *
 * Polymorph: dieselbe Adresse fuer Beitrag und Antwort, unterschieden ueber
 * "votable_type". Ein Vote pro Konto und Objekt - erzwungen ueber den
 * Unique-Index votes_one_per_user, nicht erst in der Anwendungsschicht.
 *
 * Bewertungen sind stumm: keine Benachrichtigung an die bewertete Person,
 * kein Punktestand am Konto. Die Zahlen haengen am Beitrag, nicht am
 * Menschen.
 */
class VoteController extends Controller
{
    public function __construct(private readonly VoteService $votes) {}

    /**
     * Stimme setzen oder wechseln.
     *
     * Dieselbe Richtung noch einmal nimmt die Stimme zurueck - das ist die
     * Umschalt-Semantik aus dem Web. Was gilt, steht in der Antwort
     * ("value": "like" | "dislike" | null), damit der Client nicht raten
     * muss, was sein Aufruf bewirkt hat.
     */
    public function store(StoreVoteRequest $request): JsonResponse
    {
        return $this->abstimmen(
            $request->votable(),
            $request->user(),
            $request->string('value')->value(),
        );
    }

    /**
     * Dieselbe Stimme, am Beitrag statt am Koerper.
     *
     * Der Grund ist kein Geschmack, sondern eine Luecke: "votable_id" ist
     * eine Zahl, und PostResource liefert bewusst keine id - ein Beitrag
     * wird ueber seinen Slug adressiert. Ueber /votes konnte eine App am
     * Beitrag also gar nicht abstimmen; sie hatte den Schluessel nie in der
     * Hand. Am Kommentar ging es, dort steht die id in der Antwort.
     *
     * Die id nachtraeglich in PostResource aufzunehmen waere der andere Weg
     * gewesen. Dagegen sprach die Begruendung, die dort schon steht: der
     * Slug ist die Adresse des Beitrags, und eine zweite Kennung neben ihm
     * wird frueher oder spaeter als zweite Adresse benutzt.
     *
     * Diese Bauart ist auch nicht neu - POST /posts/{slug}/comments haengt
     * genauso am Slug. Eine Stimme daneben zu haengen, ist dasselbe Muster
     * und keine Ausnahme.
     */
    public function storeForPost(StorePostVoteRequest $request, Post $post): JsonResponse
    {
        /*
         * Dieselbe Sichtbarkeitsregel wie bei StoreVoteRequest::votable():
         * ein Entwurf, ein entferntes oder zurueckgezogenes Objekt nimmt
         * keine Stimmen an. Der Balken stuende sonst unter einem Text, den
         * niemand mehr lesen kann.
         *
         * 404 und nicht 403 - auch beim fremden Entwurf. Ein 403 waere die
         * Auskunft, dass es diesen Beitrag gibt.
         */
        if ($post->isDraft() || $post->isRemoved() || $post->isWithdrawn()) {
            throw new NotFoundHttpException;
        }

        return $this->abstimmen(
            $post,
            $request->user(),
            $request->string('value')->value(),
        );
    }

    /**
     * Der gemeinsame Teil beider Wege.
     *
     * Beide Adressen fuehren durch denselben Dienst und bauen dieselbe
     * Antwort - sonst haette der Beitrag am Ende ein anderes Verhalten als
     * die Antwort darunter, und das waere die zweite Wahrheit, die A9
     * ausschliesst.
     */
    private function abstimmen(Post|Comment $votable, User $user, string $wert): JsonResponse
    {
        $ergebnis = $this->votes->cast($user, $votable, $wert);

        /*
         * Frisch aus der Datenbank: cast() hat die Zaehler gerade neu
         * geschrieben, und der Client soll den Stand nach seiner eigenen
         * Stimme sehen, nicht den davor.
         */
        $votable->refresh();

        $vote = $ergebnis === null ? null : Vote::query()
            ->where('user_id', $user->id)
            ->where('votable_type', $votable->getMorphClass())
            ->where('votable_id', $votable->getKey())
            ->first();

        return response()->json([
            'data' => [
                'id' => $vote?->id,
                'value' => $ergebnis,
                'agree_count' => $votable->agree_count,
                'dissent_count' => $votable->dissent_count,
                'controversy' => $votable->controversy,
            ],
        ], $ergebnis === null ? 200 : 201);
    }

    /**
     * Stimme zuruecknehmen.
     *
     * Ueber die id der Stimme, nicht ueber das bewertete Objekt: ein DELETE
     * adressiert die Sache, die verschwindet.
     */
    public function destroy(Request $request, Vote $vote): JsonResponse
    {
        /*
         * Eine fremde Stimme gibt es fuer dieses Konto nicht - 404 und
         * nicht 403. Ein 403 waere die Auskunft, dass diese id existiert,
         * und damit liesse sich durch Abzaehlen ermitteln, wie viel
         * insgesamt abgestimmt wurde.
         */
        if ($vote->user_id !== $request->user()?->id) {
            throw new NotFoundHttpException;
        }

        $votable = $vote->votable;

        $this->votes->withdraw($request->user(), $vote);

        if ($votable instanceof Post || $votable instanceof Comment) {
            $votable->refresh();

            return response()->json([
                'data' => [
                    'value' => null,
                    'agree_count' => $votable->agree_count,
                    'dissent_count' => $votable->dissent_count,
                    'controversy' => $votable->controversy,
                ],
            ]);
        }

        /*
         * Das bewertete Objekt ist weg, die Stimme stand noch da. Kein
         * stiller Abbruch (E2): die Stimme ist entfernt, gemeldet wird der
         * Zustand, den der Client vorfindet.
         */
        throw ApiProblem::conflict('votable_missing', __('klatxt.api.not_votable'));
    }
}
