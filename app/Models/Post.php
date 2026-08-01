<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAuthor;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasAuthor, HasFactory;

    protected $fillable = ['user_id', 'topic_id', 'title', 'body', 'published_at'];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'controversy' => 'float',
        ];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function votes(): MorphMany
    {
        return $this->morphMany(Vote::class, 'votable');
    }

    public function isDraft(): bool
    {
        return $this->published_at === null;
    }

    /** Nur veroeffentlichte Beitraege - Entwuerfe sieht nur ihr Konto. */
    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at');
    }

    public function scopeDrafts(Builder $query): Builder
    {
        return $query->whereNull('published_at');
    }

    /**
     * Die drei zugelassenen Sortierungen. "umstritten" ist der Standard:
     * was strittig ist, steht oben.
     */
    public function scopeSorted(Builder $query, string $sort): Builder
    {
        return match ($sort) {
            'neu' => $query->orderByDesc('created_at'),
            'aktiv' => $query->orderByDesc('last_activity_at')->orderByDesc('created_at'),
            default => $query->orderByDesc('controversy')->orderByDesc('created_at'),
        };
    }
}
