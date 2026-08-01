<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ein frueher vergebener Slug eines Beitrags.
 *
 * Existiert nur, damit eine bereits geteilte URL dauerhaft 301 liefert statt
 * 404. Kein Zeitstempel ausser dem Anlegen - es gibt nichts zu aktualisieren.
 */
class PostSlug extends Model
{
    public $timestamps = false;

    protected $fillable = ['post_id', 'slug', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
