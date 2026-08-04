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
     *               ratings_received: int, drafts: int, topics: list<string>,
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

            /*
             * Erhaltene Bewertungen - Beitraege und Kommentare zusammen.
             *
             * Eine Menge, kein Punktestand: gezaehlt wird, wie oft jemand
             * Stellung bezogen hat, nicht ob zustimmend oder ablehnend.
             * Zustimmung minus Widerspruch waere Karma und ist verboten
             * (A3); dieselbe Zahl mit umgekehrtem Vorzeichen liesse sich
             * dann naemlich zu einer Rangliste addieren.
             */
            'ratings_received' => (int) (clone $posts)->sum('agree_count')
                + (int) (clone $posts)->sum('dissent_count')
                + (int) $user->comments()->sum('agree_count')
                + (int) $user->comments()->sum('dissent_count'),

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
     * Die Antworten, die auf den Beitraegen dieses Kontos gelandet sind.
     *
     * Das Gegenstueck zur Zahl "antworten" im Kopf, und deshalb dieselbe
     * Menge: gezaehlt wie gelistet werden alle Antworten im eigenen Thread,
     * auch die eigenen. Eine Liste, die weniger zeigt, als die Zahl darueber
     * behauptet, ist schlechter als beide Varianten.
     *
     * @return LengthAwarePaginator<int, Comment>
     */
    public function repliesReceived(User $user, int $perPage = 20): LengthAwarePaginator
    {
        return Comment::query()
            ->whereIn('post_id', Post::query()->published()->where('user_id', $user->id)->select('id'))
            ->with(['post:id,title,slug', 'user:id,pseudonym'])
            ->orderByDesc('created_at')
            ->paginate($perPage, ['*'], 'seite');
    }

    /**
     * Was von diesem Konto bewertet wurde - Beitraege und Kommentare in
     * einer Liste.
     *
     * Sortiert nach Umstrittenheit, nicht nach der Menge der Stimmen. Nach
     * Menge sortiert waere das eine persoenliche Bestenliste, und die ist
     * verboten (A3). Nach Umstrittenheit sortiert steht oben, worueber
     * gestritten wurde - dieselbe Ordnung wie im Feed.
     *
     * Als UNION und nicht als zwei Listen: die Zahl im Kopf zaehlt beides
     * zusammen, also muss die Liste darunter auch beides zeigen. Die
     * Seitenaufteilung macht die Datenbank, damit ein Konto mit tausend
     * Antworten nicht tausend Zeilen in den Speicher holt.
     *
     * @return LengthAwarePaginator<int, object>
     */
    public function rated(User $user, int $perPage = 20): LengthAwarePaginator
    {
        $posts = Post::query()
            ->published()
            ->where('user_id', $user->id)
            ->whereRaw('agree_count + dissent_count > 0')
            ->selectRaw(
                "'post' as art, posts.id as id, posts.title as titel, posts.body as text, ".
                'posts.slug as slug, null as beitrag_titel, null as pfad, '.
                'posts.agree_count as agree_count, posts.dissent_count as dissent_count, '.
                'posts.controversy as controversy, posts.created_at as created_at'
            );

        $comments = Comment::query()
            ->join('posts', 'posts.id', '=', 'comments.post_id')
            ->where('comments.user_id', $user->id)
            ->whereNotNull('posts.published_at')
            ->whereRaw('comments.agree_count + comments.dissent_count > 0')
            ->selectRaw(
                "'comment' as art, comments.id as id, null as titel, comments.body as text, ".
                'posts.slug as slug, posts.title as beitrag_titel, comments.path as pfad, '.
                'comments.agree_count as agree_count, comments.dissent_count as dissent_count, '.
                'comments.controversy as controversy, comments.created_at as created_at'
            );

        return $posts->toBase()
            ->unionAll($comments->toBase())
            ->orderByDesc('controversy')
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
