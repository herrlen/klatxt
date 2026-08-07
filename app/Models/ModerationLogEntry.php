<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use RuntimeException;

/**
 * Ein Eintrag im Moderationsprotokoll. Nur anfuegen.
 *
 * Die Sperre gegen Aendern und Loeschen sitzt hier und nicht allein in der
 * Disziplin der schreibenden Stelle: ein Protokoll, das sich nachtraeglich
 * glaetten laesst, ist als Nachweis wertlos. Wer eine Entscheidung
 * korrigiert, schreibt eine neue Zeile - die alte bleibt stehen, und genau
 * das ist der Sinn.
 *
 * @property ?array<string, mixed> $payload
 */
class ModerationLogEntry extends Model
{
    public const ACTION_REPORT_RECEIVED = 'report_received';

    public const ACTION_REVIEW_STARTED = 'review_started';

    public const ACTION_CONTENT_REMOVED = 'content_removed';

    public const ACTION_REPORT_REJECTED = 'report_rejected';

    protected $table = 'moderation_audit_log';

    /** Es gibt kein updated_at - eine Zeile, die sich nicht aendert, braucht keins. */
    public const UPDATED_AT = null;

    protected $fillable = [
        'action',
        'subject_type',
        'subject_id',
        'actor_id',
        'payload',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new RuntimeException('Das Moderationsprotokoll ist unveraenderlich.');
        });

        static::deleting(function (): never {
            throw new RuntimeException('Eintraege im Moderationsprotokoll werden nicht geloescht.');
        });
    }

    /**
     * Der einzige Weg, ins Protokoll zu schreiben.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function record(
        string $action,
        Model $subject,
        ?int $actorId = null,
        array $payload = [],
    ): self {
        return self::create([
            'action' => $action,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'actor_id' => $actorId,
            'payload' => $payload === [] ? null : $payload,
        ]);
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
