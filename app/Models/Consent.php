<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ein Nachweis, dass ein Konto eine bestimmte Fassung eines Dokuments
 * akzeptiert hat. Eintraege werden nie geaendert - eine neue Zustimmung
 * ist eine neue Zeile, damit die Historie lueckenlos bleibt.
 *
 * Die Zeitspalte ausdruecklich als Carbon deklariert, aus demselben Grund
 * wie bei Post: casts() sieht die statische Analyse nicht.
 *
 * @property string $document_type
 * @property string $document_version
 * @property CarbonInterface $accepted_at
 */
class Consent extends Model
{
    public const TYPE_TERMS = 'terms';

    public const TYPE_PRIVACY = 'privacy';

    public const TYPE_AGE = 'age';

    protected $fillable = [
        'user_id',
        'document_type',
        'document_version',
        'accepted_at',
        'ip_hash',
    ];

    protected function casts(): array
    {
        return [
            'accepted_at' => 'datetime',
        ];
    }

    /**
     * Der IP-Hash gehoert nicht in den Datenexport und nicht in Logs - er
     * ist reines Nachweismaterial fuer den Streitfall.
     *
     * @var list<string>
     */
    protected $hidden = ['ip_hash'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
