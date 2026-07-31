<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Comment;
use App\Models\Thread;
use App\Models\User;
use App\Support\ThreadPath;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CommentService
{
    /**
     * Legt einen Kommentar an und vergibt seine Thread-Position.
     *
     * Die Vergabe laeuft in einer Transaktion mit Sperre auf dem Thread:
     * zwei gleichzeitige Antworten auf denselben Beitrag wuerden sonst
     * dieselbe Nummer erhalten.
     */
    public function create(Thread $thread, User $author, string $body, ?Comment $parent = null): Comment
    {
        if ($parent !== null && $parent->thread_id !== $thread->id) {
            throw new InvalidArgumentException(
                'Der uebergeordnete Kommentar gehoert zu einem anderen Thread.'
            );
        }

        return DB::transaction(function () use ($thread, $author, $body, $parent): Comment {
            // Serialisiert alle Positionsvergaben innerhalb dieses Threads.
            $lockedThread = Thread::whereKey($thread->id)->lockForUpdate()->firstOrFail();

            $siblings = Comment::query()
                ->where('thread_id', $lockedThread->id)
                ->where('parent_id', $parent?->id)
                ->count();

            $path = ThreadPath::append($parent?->path, $siblings + 1);

            $comment = Comment::create([
                'thread_id' => $lockedThread->id,
                'parent_id' => $parent?->id,
                'user_id' => $author->id,
                'body' => $body,
                'path' => $path,
                'depth' => ThreadPath::depth($path),
            ]);

            $lockedThread->increment('comment_count');
            $lockedThread->forceFill(['last_activity_at' => now()])->save();

            return $comment;
        });
    }

    /**
     * Alle Kommentare eines Threads in Baumreihenfolge. Der gepaddete Pfad
     * sorgt dafuer, dass 1.9 vor 1.10 steht.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Comment>
     */
    public function forThread(Thread $thread)
    {
        return Comment::query()
            ->where('thread_id', $thread->id)
            ->with('user:id,name')
            ->orderBy('path')
            ->get();
    }
}
