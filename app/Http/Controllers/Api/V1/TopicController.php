<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\PostResource;
use App\Http\Resources\Api\V1\TopicResource;
use App\Models\Post;
use App\Models\Topic;
use App\Services\PostService;
use App\Services\VoteService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TopicController extends Controller
{
    public function __construct(
        private readonly PostService $posts,
        private readonly VoteService $votes,
    ) {}

    /**
     * Alle Themen, alphabetisch - so wie die Oberflaeche sie ausgibt.
     *
     * Ohne Paginierung: es sind zwoelf, kuratiert in config/klatxt.php.
     * Ein Cursor ueber zwoelf Zeilen waere Zeremonie.
     */
    public function index(): AnonymousResourceCollection
    {
        return TopicResource::collection(
            Topic::orderBy('name')->get(['id', 'name', 'slug'])
        );
    }

    /**
     * Die Beitraege eines Themas.
     *
     * Dieselbe Liste wie /posts?topic=..., nur unter der Adresse des
     * Themas. Beide gibt es, weil beide gebraucht werden: der Filter fuer
     * einen Wechsel in der Liste, die Adresse fuer einen Einstieg von
     * aussen.
     */
    public function posts(Request $request, Topic $topic): AnonymousResourceCollection
    {
        $seite = $this->posts->feedCursor(
            is_string($request->query('sort')) ? $request->query('sort') : null,
            $topic,
        );

        $eigene = $this->votes->valuesFor(
            $request->user(),
            Post::class,
            $seite->getCollection()->pluck('id')->all(),
        );

        $seite->getCollection()->each(
            fn (Post $post) => $post->setAttribute('my_vote', $eigene[$post->id] ?? null)
        );

        return PostResource::collection($seite);
    }
}
