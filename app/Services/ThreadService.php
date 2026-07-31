<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Thread;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ThreadService
{
    public function create(User $author, string $title, string $body): Thread
    {
        return Thread::create([
            'user_id' => $author->id,
            'title' => $title,
            'body' => $body,
            'last_activity_at' => now(),
        ]);
    }

    /**
     * Thread-Liste in der gewuenschten Sortierung. Unbekannte Werte fallen
     * auf den Standard zurueck, statt einen Fehler zu werfen.
     */
    public function list(?string $sort = null, int $perPage = 20): LengthAwarePaginator
    {
        return Thread::query()
            ->with('user:id,name')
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
