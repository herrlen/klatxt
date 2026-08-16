<?php

declare(strict_types=1);

namespace App\Services;

use App\Actions\DeletePostPermanently;
use App\Models\Comment;
use App\Models\ModerationLogEntry;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ContentRemoved;
use App\Notifications\ReportDecided;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * Entscheidet ueber Meldungen.
 *
 * Eine Entscheidung besteht aus vier Dingen, die zusammen passieren oder
 * gar nicht: der Status der Meldung, die Wirkung auf den Inhalt, der
 * Protokolleintrag und die Mitteilung nach Art. 17 DSA. Faellt eines davon
 * aus, ist die Entscheidung nicht nachweisbar - deshalb steht das hier und
 * nicht im Controller.
 */
class ModerationService
{
    public function __construct(private readonly DeletePostPermanently $loeschen) {}

    /**
     * Der Meldung stattgeben: der Inhalt wird entfernt.
     */
    public function uphold(Report $report, User $moderator, string $reason): void
    {
        $this->decide($report, $moderator, Report::STATUS_UPHELD, $reason);
    }

    /**
     * Die Meldung abweisen: der Inhalt bleibt stehen.
     */
    public function reject(Report $report, User $moderator, string $reason): void
    {
        $this->decide($report, $moderator, Report::STATUS_REJECTED, $reason);
    }

    private function decide(Report $report, User $moderator, string $status, string $reason): void
    {
        if ($report->isDecided()) {
            // Kein stiller Abbruch: eine zweite Entscheidung zu derselben
            // Meldung waere keine Korrektur, sondern eine unbemerkte
            // Ueberschreibung der ersten.
            throw new InvalidArgumentException('Über diese Meldung ist bereits entschieden.');
        }

        $inhalt = $report->reportable;
        $entfernt = $status === Report::STATUS_UPHELD;

        // Vor der Entscheidung greifen: ist der Inhalt ein Beitrag, ist er
        // gleich ganz aus der Datenbank, und die Beziehung zum schreibenden
        // Konto liefe ins Leere. Unterrichtet werden muss es trotzdem.
        $autor = $inhalt?->user;

        DB::transaction(function () use ($report, $moderator, $status, $reason, $inhalt, $entfernt): void {
            $report->forceFill([
                'status' => $status,
                'decision_reason' => $reason,
                'decided_at' => Carbon::now(),
                'decided_by' => $moderator->id,
            ])->save();

            /*
             * Der Wortlaut wandert mit ins Protokoll. Ohne ihn liesse sich
             * spaeter nicht mehr pruefen, worueber entschieden wurde - der
             * Text im Datensatz kann sich geaendert haben, und bei einem
             * geloeschten Konto ist er ganz weg.
             *
             * Der Eintrag steht seit dem 16. August 2026 vor der Wirkung auf
             * den Inhalt und nicht mehr dahinter: bei einem Beitrag ist die
             * Wirkung das endgueltige Loeschen, und danach gaebe es keinen
             * Wortlaut mehr aufzuschreiben.
             */
            ModerationLogEntry::record(
                $entfernt
                    ? ModerationLogEntry::ACTION_CONTENT_REMOVED
                    : ModerationLogEntry::ACTION_REPORT_REJECTED,
                $report,
                $moderator->id,
                [
                    'reference' => $report->reference,
                    'category' => $report->category,
                    'decision_reason' => $reason,
                    'reportable_type' => $report->reportable_type,
                    'reportable_id' => $report->reportable_id,
                    'wortlaut' => $this->wortlaut($inhalt),
                ],
            );

            if ($entfernt && $inhalt !== null) {
                $this->entferne($inhalt, $moderator);
            }
        });

        $this->notify($report, $inhalt, $autor, $entfernt);
    }

    /**
     * Die Wirkung auf den Inhalt.
     *
     * Ein **Beitrag** geht endgueltig: Zeile, Antworten, Stimmen, Adressen.
     * Bis zum 16. August 2026 blieb an seiner Stelle eine Notiz stehen; das
     * hiess, dass ein wegen Rechtswidrigkeit entfernter Text unbefristet in
     * der Datenbank lag. Der Grund, aus dem der Beitrag geht, gilt auch fuer
     * die Diskussion, die auf ihm aufbaut.
     *
     * Ein **Kommentar** bleibt als Notiz stehen. Er haengt mitten in einem
     * Strang, der weiterbesteht: ihn samt seiner Antworten zu loeschen naehme
     * fremde Texte aus einer Diskussion, die als solche nicht beanstandet
     * wurde. Angezeigt wird sein Text ohnehin nicht mehr.
     */
    private function entferne(Post|Comment $inhalt, User $moderator): void
    {
        if ($inhalt instanceof Post) {
            ($this->loeschen)($inhalt);

            return;
        }

        $inhalt->forceFill([
            'removed_at' => Carbon::now(),
            'removed_by' => $moderator->id,
        ])->save();
    }

    /**
     * Die begruendete Entscheidung nach Art. 17 DSA.
     *
     * An die meldende Person, sofern eine Adresse vorliegt - und an das
     * betroffene Konto, aber nur wenn tatsaechlich etwas entfernt wurde.
     * Eine abgewiesene Meldung ist keine Beschraenkung, ueber die jemand zu
     * unterrichten waere; eine Mail darueber wuerde nur mitteilen, dass
     * jemand gemeldet hat.
     */
    private function notify(Report $report, Post|Comment|null $inhalt, ?User $autor, bool $entfernt): void
    {
        $melder = $report->contactAddress();

        if ($melder !== null) {
            Notification::route('mail', $melder)->notify(new ReportDecided($report, $entfernt));
        }

        if (! $entfernt) {
            return;
        }

        // Anonymisierte Inhalte haben kein Konto mehr, das zu unterrichten
        // waere. Das Konto kommt von aussen und nicht ueber $inhalt->user:
        // ein geloeschter Beitrag hat keine Beziehung mehr.
        $autor?->notify(new ContentRemoved($report, $inhalt instanceof Post));
    }

    private function wortlaut(Post|Comment|null $inhalt): ?string
    {
        return match (true) {
            $inhalt instanceof Post => $inhalt->title."\n\n".$inhalt->body,
            $inhalt instanceof Comment => $inhalt->body,
            default => null,
        };
    }
}
