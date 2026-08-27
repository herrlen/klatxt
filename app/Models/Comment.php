<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAuthor;
use App\Models\Concerns\HasVotingWindow;
use App\Support\ThreadPath;
use Carbon\CarbonInterface;
use Database\Factories\CommentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * @property string $body
 * @property string $position
 * @property ?CarbonInterface $removed_at
 * @property ?CarbonInterface $votes_close_at
 * @property ?int $removed_by
 */
class Comment extends Model
{
    /** @use HasFactory<CommentFactory> */
    use HasAuthor, HasFactory, HasVotingWindow;

    /** Haltung zur Entscheidung - nur aktiv, wenn der Umschalter an ist. */
    public const STANCE_AGREE = 'agree';

    public const STANCE_DISSENT = 'dissent';

    public const STANCE_QUESTION = 'question';

    protected $fillable = ['post_id', 'parent_id', 'user_id', 'body', 'path', 'depth', 'stance', 'votes_close_at'];

    protected function casts(): array
    {
        return [
            'controversy' => 'float',
            'removed_at' => 'datetime',
            'votes_close_at' => 'datetime',
        ];
    }

    /**
     * Von der Moderation entfernt.
     *
     * Der Kommentar bleibt als Notiz stehen: die Antworten darunter
     * gehoeren anderen und wuerden sonst im Nichts haengen.
     */
    /**
     * Ist der Wortlaut dieser Antwort oeffentlich zu lesen?
     *
     * Zwei Bedingungen: sie selbst darf nicht entfernt sein, und der
     * Beitrag, an dem sie haengt, muss lesbar sein. Der zweite Teil ist
     * der leicht zu uebersehende - eine Antwort unter einem entfernten
     * Beitrag ist mit ihm verschwunden, auch wenn an ihr selbst nichts
     * steht.
     */
    public function isPubliclyReadable(): bool
    {
        return ! $this->isRemoved() && $this->post?->isPubliclyReadable() === true;
    }

    public function isRemoved(): bool
    {
        return $this->removed_at !== null;
    }

    /**
     * @param  Builder<Comment>  $query
     * @return Builder<Comment>
     */
    public function scopeNotRemoved(Builder $query): Builder
    {
        return $query->whereNull('removed_at');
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

    /** @return BelongsTo<Post, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function votes(): MorphMany
    {
        return $this->morphMany(Vote::class, 'votable');
    }
}
