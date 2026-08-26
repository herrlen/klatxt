<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\BlockUser;
use App\Exceptions\ApiProblem;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCommentRequest;
use App\Http\Resources\Api\V1\CommentResource;
use App\Models\Comment;
use App\Models\Post;
use App\Services\CommentService;
use App\Services\VoteService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class CommentController extends Controller
{
    public function __construct(
        private readonly CommentService $comments,
        private readonly VoteService $votes,
        private readonly BlockUser $blocks,
    ) {}

    /**
     * Der Thread eines Beitrags, als Baum (A10).
     *
     * Seitenweise und nicht cursorbasiert - die einzige Ausnahme von A9 in
     * dieser API, und sie ist begruendet: eine Seite ist hier keine Menge
     * von Zeilen, sondern eine Menge vollstaendiger Straenge. Ein Cursor
     * ueber einen Baum muesste entweder mitten in einem Strang schneiden -
     * dann steht eine Antwort ohne die Frage da, auf die sie antwortet -
     * oder er muesste die Wurzeln zaehlen, und dann ist er eine Seitenzahl
     * mit anderem Namen.
     *
     * Die Grenze ist dieselbe wie im Web (klatxt.comments_per_page), damit
     * /{slug}/seite/2 und ?seite=2 dieselben Straenge zeigen.
     */
    public function index(Request $request, Post $post): JsonResponse
    {
        $this->pruefeSichtbarkeit($request, $post);

        $seiten = $this->comments->pages($post);
        $seite = max(1, (int) $request->query('seite', '1'));

        // Eine Seite hinter der letzten hat nie existiert.
        if ($seite > $seiten) {
            throw new NotFoundHttpException;
        }

        $flach = $this->comments->forPost($post, $seite);

        $this->eigeneStimmenAnhaengen($request, $flach);

        /*
         * Blockierte Konten (A3): der Client bekommt zu jeder Antwort die
         * Angabe, ob ihr Autor blockiert ist, und blendet sie aus - so wie
         * das Web es tut. Der Text kommt nicht mit.
         *
         * Ausblenden statt Weglassen, aus demselben Grund wie im Web: ein
         * Baum, aus dem einzelne Glieder spurlos verschwinden, behauptet
         * eine Kette, die es so nie gab.
         */
        $blockiert = $this->blocks->blockedIds($request->user());

        $flach->each(function (Comment $comment) use ($blockiert): void {
            $comment->setAttribute(
                'blocked',
                $comment->user_id !== null && in_array($comment->user_id, $blockiert, true),
            );
        });

        return response()->json([
            'data' => CommentResource::collection($this->comments->nest($flach))
                ->resolve($request),

            /*
             * Die Blaetterangaben stehen neben den Daten und nicht in
             * ihnen: "meta" ist die uebliche Stelle, und der Client
             * unterscheidet so zwischen Inhalt und Navigation.
             */
            'meta' => [
                'page' => $seite,
                'pages' => $seiten,
                'per_page' => (int) config('klatxt.comments_per_page'),
            ],
        ]);
    }

    /**
     * Eine Antwort schreiben.
     *
     * Auf den Beitrag oder auf eine Antwort - der Unterschied ist das Feld
     * "parent_id". Die Position im Strang vergibt der Service unter Sperre,
     * damit zwei gleichzeitige Antworten nicht dieselbe Nummer bekommen.
     */
    public function store(StoreCommentRequest $request, Post $post): JsonResponse
    {
        $this->pruefeSichtbarkeit($request, $post);

        /*
         * Auf einen Entwurf wird nicht geantwortet - auch nicht vom
         * eigenen Konto. Er ist nicht oeffentlich, und eine Antwort auf
         * einen Text, den sonst niemand sehen kann, waere ein Selbstgespraech
         * mit oeffentlicher Wirkung, sobald der Entwurf erscheint.
         */
        if ($post->isDraft()) {
            throw new NotFoundHttpException;
        }

        /*
         * Wer blockiert wurde, antwortet nicht mehr auf die Beitraege der
         * blockierenden Person (A3). Ohne diese Sperre waere das Blockieren
         * halb - man saehe die Person nicht mehr, sie schriebe aber weiter
         * unter die eigenen Beitraege.
         *
         * 403 und nicht 404: der Beitrag ist oeffentlich und weiterhin zu
         * lesen, nur das Antworten ist zu.
         */
        if (! $this->blocks->mayReplyTo($request->user(), $post->user)) {
            throw ApiProblem::forbidden('blocked_by_author', __('klatxt.blocked.blocked_you'));
        }

        $parent = $request->parent($post);

        $comment = $this->comments->create(
            $post,
            $request->user(),
            $request->string('body')->value(),
            $parent,
            $request->input('stance'),
        );

        $comment->load('user:id,pseudonym');
        $comment->setAttribute('my_vote', null);
        $comment->setRelation('children', new Collection);

        return response()->json([
            'data' => (new CommentResource($comment))->resolve($request),
        ], 201);
    }

    /**
     * Dieselbe Regel wie beim Beitrag: ein Entwurf gehoert nur seinem
     * Konto, Entferntes und Zurueckgezogenes ist weg.
     */
    private function pruefeSichtbarkeit(Request $request, Post $post): void
    {
        if ($post->isDraft() && $request->user()?->id !== $post->user_id) {
            throw new NotFoundHttpException;
        }

        if ($post->isRemoved() || $post->isWithdrawn()) {
            throw new NotFoundHttpException;
        }
    }

    /**
     * @param  Collection<int, Comment>  $flach
     */
    private function eigeneStimmenAnhaengen(Request $request, Collection $flach): void
    {
        $eigene = $this->votes->valuesFor(
            $request->user(),
            Comment::class,
            $flach->pluck('id')->all(),
        );

        $flach->each(
            fn (Comment $comment) => $comment->setAttribute('my_vote', $eigene[$comment->id] ?? null)
        );
    }
}
