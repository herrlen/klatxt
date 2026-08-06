<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Ein Einladungslink. Einmal gueltig, mit Ablaufdatum.
 *
 * Der Link nimmt niemandem einen Schritt ab, den die Registrierung sonst
 * verlangt: Pseudonym, Adresse, Bestaetigungsmail und Zustimmung zu den
 * Rechtstexten bleiben unveraendert. Er ist eine Adresse, die man
 * verschicken kann - nicht mehr.
 *
 * Zeitspalten als Carbon deklariert, aus demselben Grund wie bei Post:
 * casts() sieht die statische Analyse nicht.
 *
 * @property string $code
 * @property ?CarbonInterface $used_at
 * @property CarbonInterface $expires_at
 */
class Invitation extends Model
{
    protected $fillable = ['code', 'label', 'created_by', 'expires_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'label' => 'encrypted',
            'used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * Die Notiz ist eine interne Gedaechtnisstuetze und gehoert weder in
     * einen Datenexport noch in eine Fehlermeldung.
     *
     * @var list<string>
     */
    protected $hidden = ['label'];

    /**
     * 32 Zeichen aus dem Zufallsgenerator von Laravel. Kuerzer waere
     * ratbar, laenger macht die URL nur unhandlicher.
     */
    public static function newCode(): string
    {
        return Str::lower(Str::random(32));
    }

    /** @param  Builder<Invitation>  $query */
    public function scopeUsable(Builder $query): void
    {
        $query->whereNull('used_at')->where('expires_at', '>', Carbon::now());
    }

    public function isUsable(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture();
    }

    /**
     * Einloesen. Gibt false zurueck, wenn der Link zwischenzeitlich
     * verbraucht wurde - zwei Leute koennen denselben Link gleichzeitig
     * geoeffnet haben, und der zweite darf nicht still durchrutschen.
     */
    public function redeem(User $user): bool
    {
        $betroffen = static::query()
            ->whereKey($this->getKey())
            ->whereNull('used_at')
            ->update([
                'used_by' => $user->id,
                'used_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);

        return $betroffen === 1;
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function usedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'used_by');
    }

    public function url(): string
    {
        return route('invitation', ['code' => $this->code]);
    }
}
