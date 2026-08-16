<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eine Adresse, unter der einmal ein Beitrag stand.
 *
 * Das Gegenstueck zu PostSlug: der eine fuehrt per 301 zum Beitrag, dieser
 * sagt per 410, dass es ihn nicht mehr gibt. Kein Fremdschluessel und keine
 * Beziehung zu Post - die Zeile ueberlebt den Beitrag, das ist ihr Zweck.
 */
class GoneSlug extends Model
{
    public $timestamps = false;

    protected $fillable = ['slug', 'post_id', 'gone_at'];

    protected function casts(): array
    {
        return ['gone_at' => 'datetime'];
    }
}
