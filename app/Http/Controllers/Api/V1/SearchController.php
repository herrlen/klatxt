<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiProblem;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CommentResource;
use App\Http\Resources\Api\V1\PostResource;
use App\Http\Resources\Api\V1\TopicResource;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use App\Services\SearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Die Suche (Teil F).
 *
 * Dieselben vier Gruppen wie im Web - Beitraege, Antworten, Themen,
 * Konten - und dieselbe Untergrenze von drei Zeichen. Unter drei Zeichen
 * trifft jede Suche fast alles, und der Volltextindex nimmt kurze Woerter
 * ohnehin nicht auf.
 *
 * Keine Personalisierung und keine Mitschrift: was jemand sucht, wird nicht
 * gespeichert und nicht an die Reichweitenmessung weitergegeben (A11).
 */
class SearchController extends Controller
{
    public function __construct(private readonly SearchService $suche) {}

    public function __invoke(Request $request): JsonResponse
    {
        $begriff = trim((string) $request->query('q', ''));

        /*
         * Zu kurz ist ein eigener Fall und keine leere Trefferliste: der
         * Client soll den Unterschied zwischen "nichts gefunden" und "so
         * kann ich nicht suchen" anzeigen koennen (E2).
         */
        if ($begriff !== '' && mb_strlen($begriff) < SearchService::MIN_LENGTH) {
            throw ApiProblem::unprocessable(
                'query_too_short',
                __('klatxt.api.query_too_short', ['min' => SearchService::MIN_LENGTH]),
            );
        }

        if ($begriff === '') {
            return response()->json([
                'data' => ['posts' => [], 'comments' => [], 'topics' => [], 'people' => []],
                'meta' => ['query' => '', 'total' => 0, 'min_length' => SearchService::MIN_LENGTH],
            ]);
        }

        $treffer = $this->suche->search($begriff);

        /** @var Collection<int, Post> $posts */
        $posts = $treffer['posts'];
        /** @var Collection<int, Comment> $comments */
        $comments = $treffer['comments'];
        /** @var Collection<int, Topic> $topics */
        $topics = $treffer['topics'];
        /** @var Collection<int, User> $people */
        $people = $treffer['people'];

        return response()->json([
            'data' => [
                'posts' => PostResource::collection($posts)->resolve($request),
                'comments' => CommentResource::collection($comments)->resolve($request),
                'topics' => TopicResource::collection($topics)->resolve($request),

                /*
                 * Zu Konten nur das Pseudonym und der Weg zum Profil -
                 * genau wie im Web. Eine Trefferliste ist kein Ort fuer
                 * Kennzahlen an einer Person.
                 */
                'people' => $people->map(fn (User $user): array => [
                    'pseudonym' => $user->pseudonym,
                ])->all(),
            ],
            'meta' => [
                'query' => $begriff,
                'total' => $treffer['total'],
                'min_length' => SearchService::MIN_LENGTH,
            ],
        ]);
    }
}
