<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Eine Meldung nach Art. 16 DSA.
 *
 * Sie kann von einem Konto oder von einer nicht angemeldeten Person kommen -
 * ein Meldeverfahren, das erst eine Registrierung verlangt, ist keins.
 *
 * Der gemeldete Inhalt ist ausdruecklich als Beitrag oder Antwort
 * deklariert: mehr laesst die Zuordnung in ReportService::REPORTABLE nicht
 * zu, und ohne diese Zeile sieht die Analyse nur ein beliebiges Model.
 *
 * @property string $status
 * @property Post|Comment|null $reportable
 * @property ?int $reporter_id
 * @property ?string $reporter_email
 * @property ?CarbonInterface $decided_at
 */
class Report extends Model
{
    public const CATEGORY_ILLEGAL_CONTENT = 'illegal_content';

    public const CATEGORY_HATE_SPEECH = 'hate_speech';

    public const CATEGORY_HARASSMENT = 'harassment';

    public const CATEGORY_COPYRIGHT = 'copyright';

    public const CATEGORY_PERSONAL_DATA = 'personal_data';

    public const CATEGORY_OTHER = 'other';

    public const STATUS_OPEN = 'open';

    public const STATUS_IN_REVIEW = 'in_review';

    /** Der Meldung wurde stattgegeben, der Inhalt ist entfernt. */
    public const STATUS_UPHELD = 'upheld';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'reference',
        'reportable_type',
        'reportable_id',
        'reporter_id',
        'reporter_email',
        'category',
        'reason',
        'status',
        'decision_reason',
        'decided_at',
        'decided_by',
        'moderator_note',
    ];

    /**
     * Die Adresse einer meldenden Person ohne Konto liegt verschluesselt in
     * der Datenbank. Sie steht neben dem Vorwurf, gegen wen sich die Meldung
     * richtet - im Klartext waere jeder Datenbank-Dump eine Liste davon, wer
     * wen angezeigt hat.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reporter_email' => 'encrypted',
            'moderator_note' => 'encrypted',
            'decided_at' => 'datetime',
        ];
    }

    /**
     * Beides verlaesst die Moderationsansicht nie - weder in einer Mail
     * noch im Datenexport.
     *
     * @var list<string>
     */
    protected $hidden = ['reporter_email', 'moderator_note'];

    /**
     * @return list<string>
     */
    public static function categories(): array
    {
        return [
            self::CATEGORY_ILLEGAL_CONTENT,
            self::CATEGORY_HATE_SPEECH,
            self::CATEGORY_HARASSMENT,
            self::CATEGORY_COPYRIGHT,
            self::CATEGORY_PERSONAL_DATA,
            self::CATEGORY_OTHER,
        ];
    }

    /**
     * Der gemeldete Inhalt: Beitrag oder Kommentar.
     *
     * @return MorphTo<Model, $this>
     */
    public function reportable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @param  Builder<Report>  $query */
    public function scopePending(Builder $query): void
    {
        $query->whereIn('status', [self::STATUS_OPEN, self::STATUS_IN_REVIEW]);
    }

    public function isDecided(): bool
    {
        return in_array($this->status, [self::STATUS_UPHELD, self::STATUS_REJECTED], true);
    }

    /**
     * Wohin die Eingangsbestaetigung und die begruendete Entscheidung gehen.
     *
     * Das Konto hat Vorrang vor der Freitextangabe: es ist die bestaetigte
     * Adresse. Null bedeutet, dass die meldende Person keine Rueckmeldung
     * wollte - dann geht keine Mail raus, und das Formular hat das vorher
     * gesagt.
     */
    public function contactAddress(): ?string
    {
        // Am reporter_id entlang und nicht ueber "?->" an der Beziehung: die
        // Spalte ist die Stelle, an der die Nullbarkeit tatsaechlich
        // entschieden wird, und sie liest sich ohne Umweg ueber ein
        // nachgeladenes Model.
        if ($this->reporter_id !== null) {
            return $this->reporter->email;
        }

        return $this->reporter_email;
    }
}
