<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Thread extends Model
{
    /** @use HasFactory<\Database\Factories\ThreadFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'title', 'body'];

    protected function casts(): array
    {
        return [
            'last_activity_at' => 'datetime',
            'controversy' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function ratings(): MorphMany
    {
        return $this->morphMany(Rating::class, 'rateable');
    }

    /**
     * Die drei zugelassenen Sortierungen. "umstritten" ist der Standard.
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
