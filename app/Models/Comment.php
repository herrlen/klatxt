<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\ThreadPath;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Comment extends Model
{
    /** @use HasFactory<\Database\Factories\CommentFactory> */
    use HasFactory;

    protected $fillable = ['thread_id', 'parent_id', 'user_id', 'body', 'path', 'depth'];

    protected function casts(): array
    {
        return [
            'controversy' => 'float',
        ];
    }

    /**
     * Die sichtbare Thread-Position im Format 1.1.2.1, abgeleitet aus dem
     * gespeicherten, nullgefuellten Pfad.
     */
    protected function position(): Attribute
    {
        return Attribute::get(
            fn (): string => ThreadPath::toPosition($this->path)
        );
    }

    /**
     * Ab dieser Tiefe wird optisch nicht weiter eingerueckt, damit auf
     * schmalen Viewports Text uebrig bleibt.
     */
    protected function isVisuallyNested(): Attribute
    {
        return Attribute::get(
            fn (): bool => $this->depth <= (int) config('klatxt.max_visual_depth')
        );
    }

    public function thread(): BelongsTo
    {
        return $this->belongsTo(Thread::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ratings(): MorphMany
    {
        return $this->morphMany(Rating::class, 'rateable');
    }
}
