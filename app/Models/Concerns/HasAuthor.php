<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Beitraege und Kommentare koennen ihren Autor verlieren.
 *
 * Wird ein Konto geloescht, bleibt der Text stehen und user_id wird null -
 * sonst zerfaellt jeder Strang, an dem das Konto beteiligt war. Es gibt
 * bewusst kein Feld, in dem das alte Pseudonym aufgehoben wird: ein
 * Loeschvorgang, der den Namen behaelt, ist keine Loeschung.
 *
 * @property int|null $user_id
 * @property-read User|null $user
 * @property-read string $author_name
 *
 * @mixin Model
 */
trait HasAuthor
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isAnonymised(): bool
    {
        return $this->user_id === null;
    }

    /**
     * Der anzuzeigende Autorname. Nie direkt $post->user->pseudonym in
     * einer View aufrufen - das faellt bei anonymisierten Inhalten auf die
     * Nase, und zwar erst in Produktion.
     */
    protected function authorName(): Attribute
    {
        return Attribute::get(
            fn (): string => $this->user?->pseudonym ?? __('klatxt.deleted_author')
        );
    }

    /** Nur Inhalte, die noch einem Konto zugeordnet sind. */
    public function scopeAuthored(Builder $query): Builder
    {
        return $query->whereNotNull('user_id');
    }
}
