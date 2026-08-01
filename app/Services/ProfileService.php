<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Die Zahlen und Listen eines Profils.
 *
 * Was hier bewusst fehlt: ein Punktestand, eine Rangliste, eine Zahl der
 * Folgenden. klatxt kennt keine Kennzahl, die ein Konto ueber ein anderes
 * stellt - nur Mengen und, falls freigeschaltet, wie strittig die eigenen
 * Beitraege ausfallen.
 */
class ProfileService
{
    /**
     * @return array{posts: int, comments: int, replies_received: int,
     *               drafts: int, topics: list<string>,
     *               agree: int, dissent: int}
     */
    public function statistics(User $user): array
    {
        $posts = $user->posts()->published();

        return [
            'posts' => (clone $posts)->count(),
            'comments' => $user->comments()->count(),

            // Antworten, die auf den eigenen Beitraegen gelandet sind.
            'replies_received' => (int) (clone $posts)->sum('comment_count'),

            'drafts' => $user->posts()->drafts()->count(),

            'topics' => Post::query()
                ->where('user_id', $user->id)
                ->published()
                ->whereNotNull('topic_id')
                ->join('topics', 'topics.id', '=', 'posts.topic_id')
                ->distinct()
                ->orderBy('topics.name')
                ->pluck('topics.name')
                ->all(),

            // Rohwerte fuer den Widerspruchsschnitt. Sie werden nur
            // angezeigt, wenn das Merkmal eingeschaltet ist - berechnet
            // werden sie trotzdem, damit der Schalter nichts kostet.
            'agree' => (int) (clone $posts)->sum('agree_count'),
            'dissent' => (int) (clone $posts)->sum('dissent_count'),
        ];
    }

    /** @return LengthAwarePaginator<int, Post> */
    public function posts(User $user, int $perPage = 20): LengthAwarePaginator
    {
        return $user->posts()
            ->published()
            ->with('topic:id,name,slug')
            ->orderByDesc('published_at')
            ->paginate($perPage, ['*'], 'seite');
    }

    /** @return LengthAwarePaginator<int, Comment> */
    public function comments(User $user, int $perPage = 20): LengthAwarePaginator
    {
        return $user->comments()
            // Der Slug muss mit: die Beitragsadresse wird daraus gebildet.
            ->with('post:id,title,slug')
            ->orderByDesc('created_at')
            ->paginate($perPage, ['*'], 'seite');
    }

    /**
     * Entwuerfe sortiert nach letzter Bearbeitung - was zuletzt offen war,
     * steht oben.
     *
     * @return LengthAwarePaginator<int, Post>
     */
    public function drafts(User $user, int $perPage = 20): LengthAwarePaginator
    {
        return $user->posts()
            ->drafts()
            ->with('topic:id,name,slug')
            ->orderByDesc('updated_at')
            ->paginate($perPage, ['*'], 'seite');
    }
}
