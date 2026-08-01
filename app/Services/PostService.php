<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use RuntimeException;

class PostService
{
    /**
     * Legt einen Entwurf an oder aktualisiert ihn. Ein Entwurf darf
     * unvollstaendig sein - ohne Thema und unterhalb der Mindestlaenge.
     */
    public function saveDraft(User $author, string $title, string $body, ?Topic $topic = null, ?Post $draft = null): Post
    {
        if ($draft !== null) {
            $draft->update([
                'title' => $title,
                'body' => $body,
                'topic_id' => $topic?->id,
            ]);

            return $draft;
        }

        return Post::create([
            'user_id' => $author->id,
            'topic_id' => $topic?->id,
            'title' => $title,
            'body' => $body,
            'published_at' => null,
        ]);
    }

    /**
     * Veroeffentlicht einen Beitrag. Die Laengen sind bereits ueber
     * ContentRules validiert; hier faellt nur noch die Themenpflicht auf,
     * die fuer Entwuerfe absichtlich nicht gilt.
     */
    public function publish(Post $post): Post
    {
        if ($post->topic_id === null) {
            throw new RuntimeException('Ein Beitrag braucht genau ein Thema.');
        }

        $post->forceFill([
            'published_at' => now(),
            'last_activity_at' => now(),
        ])->save();

        return $post;
    }

    public function createPublished(User $author, string $title, string $body, Topic $topic): Post
    {
        return $this->publish($this->saveDraft($author, $title, $body, $topic));
    }

    /**
     * Die Beitragsliste. Eager Loading von Konto und Thema, damit der Feed
     * keine N+1-Abfragen ausloest; die Stimmen stehen denormalisiert am
     * Beitrag und werden nicht aggregiert.
     */
    public function feed(?string $sort = null, ?Topic $topic = null, int $perPage = 20): LengthAwarePaginator
    {
        return Post::query()
            ->published()
            ->with(['user:id,pseudonym', 'topic:id,name,slug'])
            ->when($topic !== null, fn ($query) => $query->where('topic_id', $topic->id))
            ->sorted($this->resolveSort($sort))
            ->paginate($perPage);
    }

    public function resolveSort(?string $sort): string
    {
        $available = (array) config('klatxt.sorts.available');

        return in_array($sort, $available, true)
            ? $sort
            : (string) config('klatxt.sorts.default');
    }
}
