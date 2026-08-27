<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePostRequest;
use App\Http\Requests\Api\V1\UpdatePostRequest;
use App\Http\Resources\Api\V1\PostResource;
use App\Models\Post;
use App\Models\Topic;
use App\Services\PostService;
use App\Services\VoteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\CursorPaginator;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PostController extends Controller
{
    public function __construct(
        private readonly PostService $posts,
        private readonly VoteService $votes,
    ) {}

    /**
     * Die Beitragsliste, cursorbasiert (A9).
     *
     * Die Sortierungen kommen ausschliesslich aus config/klatxt.php, und
     * ein unbekannter Wert faellt auf den Standard zurueck statt eine
     * Fehlermeldung zu erzeugen - dieselbe Regel wie im Web
     * (PostService::resolveSort).
     *
     * Keine Personalisierung: alle Konten sehen bei gleicher Sortierung
     * dieselbe Liste, und es wird nicht mitgeschrieben, wer was gelesen
     * hat. Das ist eine Datenschutzentscheidung (A11), keine fehlende
     * Funktion.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $topic = $this->topicAusParameter($request->query('topic'));

        $seite = $this->posts->feedCursor(
            is_string($request->query('sort')) ? $request->query('sort') : null,
            $topic,
        );

        return PostResource::collection(
            $this->mitEigenenStimmen($request, $seite)
        );
    }

    public function show(Request $request, Post $post): JsonResponse
    {
        $this->pruefeSichtbarkeit($request, $post);

        $post->load(['user:id,pseudonym', 'topic:id,name,slug']);

        $post->setAttribute('my_vote', $request->user() === null ? null : $this->votes->valueOf(
            $request->user(),
            $post,
        ));

        return response()->json([
            'data' => (new PostResource($post))->resolve($request),
        ]);
    }

    /**
     * Einen Beitrag anlegen.
     *
     * Ein Entwurf ("status": "draft") bekommt keinen Slug und keine
     * oeffentliche Adresse - er hat keine, die man teilen koennte. Erst das
     * Veroeffentlichen vergibt beides und startet das Bewertungsfenster.
     */
    public function store(StorePostRequest $request): JsonResponse
    {
        $topic = $request->filled('topic')
            ? Topic::firstWhere('slug', $request->string('topic')->value())
            : null;

        $post = $this->posts->saveDraft(
            $request->user(),
            (string) $request->input('title', ''),
            (string) $request->input('body', ''),
            $topic,
            null,
            $request->input('digital_source_type'),
        );

        if ($request->wantsToPublish()) {
            $this->posts->publish($post);
        }

        return $this->einzeln($request, $post, 201);
    }

    /**
     * Einen veroeffentlichten Beitrag korrigieren.
     *
     * Nur den eigenen - geprueft ueber dieselbe Policy wie im Web, nicht
     * ueber eine zweite Regel hier (A12: Autorisierung serverseitig bei
     * jedem Endpoint).
     *
     * PATCH und nicht PUT: der Beitrag wird korrigiert, nicht ersetzt.
     * Slug, published_at und die Stimmen bleiben unangetastet - eine
     * Korrektur setzt keine Bewertung zurueck.
     */
    public function update(UpdatePostRequest $request, Post $post): JsonResponse
    {
        $this->authorize('update', $post);

        $topic = Topic::firstWhere('slug', $request->string('topic')->value());

        if ($post->isDraft() || $topic === null) {
            /*
             * Ein Entwurf wird ueber diesen Weg nicht bearbeitet: er hat
             * keinen Slug, ueber den er hier adressierbar waere. Der Fall
             * kann also nur eintreten, wenn jemand einen fremden Slug
             * raet - und dann ist 404 die richtige Antwort.
             */
            throw new NotFoundHttpException;
        }

        $this->posts->updatePublished(
            $post,
            $request->string('title')->value(),
            $request->string('body')->value(),
            $topic,
            /*
             * Fehlt das Feld, bleibt die bestehende Angabe stehen - ein
             * PATCH korrigiert, er ersetzt nicht. Steht es mit null drin,
             * wird die Auskunft zurueckgenommen.
             */
            $request->has('digital_source_type')
                ? $request->input('digital_source_type')
                : $post->digital_source_type,
        );

        return $this->einzeln($request, $post, 200);
    }

    /**
     * Ein einzelner Beitrag als Antwort - fuer store() und update().
     */
    private function einzeln(Request $request, Post $post, int $status): JsonResponse
    {
        $post->load(['user:id,pseudonym', 'topic:id,name,slug']);
        $post->setAttribute('my_vote', null);

        return response()->json([
            'data' => (new PostResource($post))->resolve($request),
        ], $status);
    }

    /**
     * Ein Beitrag ist ueber die API genau so sichtbar wie im Web.
     *
     * Entwuerfe sieht nur das eigene Konto - und zwar als 404, nicht als
     * 403: ein 403 waere die Auskunft, dass es diesen Slug gibt. Entfernte
     * und zurueckgezogene Beitraege sind ebenfalls weg; sie stehen auch in
     * keiner Liste.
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

    private function topicAusParameter(mixed $slug): ?Topic
    {
        if (! is_string($slug) || $slug === '') {
            return null;
        }

        /*
         * Ein unbekanntes Thema fuehrt zu 404 und nicht zu einer stillen
         * Gesamtliste: sonst bekaeme ein Client auf "?topic=tippfehler"
         * ungefiltert alles und haelte das fuer das Thema.
         */
        $topic = Topic::firstWhere('slug', $slug);

        if ($topic === null) {
            throw new NotFoundHttpException;
        }

        return $topic;
    }

    /**
     * Haengt die eigene Stimme an jeden Beitrag der Seite.
     *
     * Eine Abfrage fuer die ganze Liste (VoteService::valuesFor), nicht
     * eine je Beitrag - sonst kostet das Einfaerben der Pfeile mehr als
     * das Laden der Liste selbst.
     *
     * @param  CursorPaginator<int, Post>  $seite
     * @return CursorPaginator<int, Post>
     */
    private function mitEigenenStimmen(Request $request, CursorPaginator $seite): CursorPaginator
    {
        $eigene = $this->votes->valuesFor(
            $request->user(),
            Post::class,
            $seite->getCollection()->pluck('id')->all(),
        );

        $seite->getCollection()->each(
            fn (Post $post) => $post->setAttribute('my_vote', $eigene[$post->id] ?? null)
        );

        return $seite;
    }
}
