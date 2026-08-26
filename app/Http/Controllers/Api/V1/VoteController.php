<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiProblem;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreVoteRequest;
use App\Models\Comment;
use App\Models\Post;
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
        $votable = $request->votable();

        $ergebnis = $this->votes->cast(
            $request->user(),
            $votable,
            $request->string('value')->value(),
        );

        /*
         * Frisch aus der Datenbank: cast() hat die Zaehler gerade neu
         * geschrieben, und der Client soll den Stand nach seiner eigenen
         * Stimme sehen, nicht den davor.
         */
        $votable->refresh();

        $vote = $ergebnis === null ? null : Vote::query()
            ->where('user_id', $request->user()->id)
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
