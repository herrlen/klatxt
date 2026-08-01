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
     * Die Sortierungen der Beitragsliste.
     *
     * Welche davon angeboten werden, steht in config/klatxt.php -
     * "umstritten" und "aktiv" sind dort vorerst nicht eingetragen. Sie
     * bleiben hier stehen, weil der Umstritten-Wert weiter berechnet wird
     * und ein Eintrag in der Konfiguration genuegt, um sie zurueckzuholen.
     *
     * "positiv" und "negativ" sortieren nach absoluter Menge, nicht nach
     * Anteil: ein Beitrag mit 80 zu 20 hat mehr Zustimmung erfahren als
     * einer mit 3 zu 0, auch wenn der zweite anteilig besser dasteht. Der
     * Anteil steht ohnehin am Widerspruchsbalken.
     */
    public function scopeSorted(Builder $query, string $sort): Builder
    {
        return match ($sort) {
            'positiv' => $query->orderByDesc('agree_count')->orderByDesc('created_at'),
            'negativ' => $query->orderByDesc('dissent_count')->orderByDesc('created_at'),
            'umstritten' => $query->orderByDesc('controversy')->orderByDesc('created_at'),
            'aktiv' => $query->orderByDesc('last_activity_at')->orderByDesc('created_at'),
            default => $query->orderByDesc('created_at'),
        };
    }
}
