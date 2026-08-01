<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\VoteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Vote extends Model
{
    /** @use HasFactory<VoteFactory> */
    use HasFactory;

    /**
     * Die beiden Werte, die jemand abgeben kann.
     *
     * Englisch im Code, deutsch in der Oberflaeche: "zustimmung" und
     * "widerspruch" kommen aus lang/de/klatxt.php. A2 legt Deutsch fuer alles
     * Sichtbare fest, A13 Englisch fuer den Code - beides gilt gleichzeitig.
     */
    public const LIKE = 'like';

    public const DISLIKE = 'dislike';

    /**
     * Der ausgeglichene Stand zwischen beiden.
     *
     * Bewusst KEIN Wert in der Datenbank: equal wird aus dem Verhaeltnis
     * berechnet (App\Support\Contest::state), nicht abgegeben. Wer
     * "unentschieden" waehlen koennte, gaebe eine Stimme ab, die keine
     * Richtung hat - der Balken misst aber Richtungen, nicht Teilnahme.
     */
    public const EQUAL = 'equal';

    /** @return list<string> Was sich abgeben laesst. */
    public static function castable(): array
    {
        return [self::LIKE, self::DISLIKE];
    }

    protected $fillable = ['user_id', 'votable_type', 'votable_id', 'value'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function votable(): MorphTo
    {
        return $this->morphTo();
    }
}
