<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Comment;
use App\Models\ModerationLogEntry;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ReportReceived;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Nimmt Meldungen nach Art. 16 DSA entgegen.
 *
 * Die Logik steht hier und nicht im Controller: der Eingang einer Meldung
 * ist Vorgangsnummer, Protokolleintrag und Eingangsbestaetigung in einem -
 * drei Dinge, die zusammen gehoeren oder gar nicht passieren duerfen.
 */
class ReportService
{
    /**
     * Die beiden meldbaren Inhaltsarten. Der Schluessel steht in der URL,
     * die Klasse dahinter wird nie aus der Anfrage gelesen - sonst koennte
     * jemand einen beliebigen Modellnamen hineinreichen.
     *
     * @var array<string, class-string<Model>>
     */
    public const REPORTABLE = [
        'beitrag' => Post::class,
        'antwort' => Comment::class,
    ];

    /**
     * Legt die Meldung an, protokolliert den Eingang und bestaetigt ihn.
     *
     * Alles in einer Transaktion: eine Meldung ohne Protokolleintrag waere
     * ein Vorgang, den es offiziell nie gab.
     *
     * $channel haelt fest, auf welchem Weg die Meldung ankam. Seit dem
     * 8. August 2026 gibt es nur noch einen - die Kontaktadresse -, und
     * genau deshalb steht er im Protokoll: eine Meldung, die jemand von
     * Hand aus einer Mail uebertraegt, ist etwas anderes als eine, die ein
     * Formular selbst erzeugt hat, und im Streitfall muss sich das
     * unterscheiden lassen.
     *
     * $erfasser ist die Person, die sie uebertragen hat. Bei einem
     * Formular waere das niemand gewesen.
     */
    public function submit(
        Model $inhalt,
        string $category,
        string $reason,
        ?User $reporter,
        ?string $email,
        string $channel = 'form',
        ?User $erfasser = null,
    ): Report {
        $report = DB::transaction(function () use ($inhalt, $category, $reason, $reporter, $email, $channel, $erfasser): Report {
            $report = Report::create([
                'reference' => $this->newReference(),
                'reportable_type' => $inhalt->getMorphClass(),
                'reportable_id' => $inhalt->getKey(),
                'reporter_id' => $reporter?->id,

                // Ist ein Konto angemeldet, ist seine Adresse die richtige -
                // ein zweites Feld waere nur eine Fehlerquelle.
                'reporter_email' => $reporter === null ? $email : null,
                'category' => $category,
                'reason' => $reason,
                'status' => Report::STATUS_OPEN,
            ]);

            ModerationLogEntry::record(
                ModerationLogEntry::ACTION_REPORT_RECEIVED,
                $report,
                // Wer eingetragen hat, sonst wer gemeldet hat. Ausgeschrieben
                // statt "?->id ?? ?->id": die Frage ist nicht, ob ein Feld
                // null ist, sondern welche der beiden Personen gehandelt hat.
                $erfasser !== null ? $erfasser->id : $reporter?->id,
                array_filter([
                    'category' => $category,
                    'reportable_type' => $inhalt->getMorphClass(),
                    'reportable_id' => $inhalt->getKey(),
                    'anonymous' => $reporter === null,
                    'channel' => $channel,
                    'erfasst_von' => $erfasser?->pseudonym,
                ], fn (mixed $wert): bool => $wert !== null),
            );

            return $report;
        });

        $this->confirm($report);

        return $report;
    }

    /**
     * Eingangsbestaetigung mit Vorgangsnummer, sofern eine Adresse vorliegt.
     *
     * Wer keine angeben wollte, bekommt keine Mail - das Formular sagt das
     * vorher, und eine Meldung ohne Adresse bleibt trotzdem gueltig.
     */
    private function confirm(Report $report): void
    {
        $adresse = $report->contactAddress();

        if ($adresse === null) {
            return;
        }

        Notification::route('mail', $adresse)->notify(new ReportReceived($report));
    }

    /**
     * Vorgangsnummer. Nicht die id: die stuende in einer Mail und wuerde
     * verraten, wie viele Meldungen es insgesamt gibt.
     */
    private function newReference(): string
    {
        for ($versuch = 0; $versuch < 10; $versuch++) {
            $referenz = 'M-'.Str::upper(Str::random(8));

            if (! Report::where('reference', $referenz)->exists()) {
                return $referenz;
            }
        }

        // Zehn Kollisionen hintereinander sind bei 36^8 Moeglichkeiten kein
        // Zufall, sondern ein Defekt - und der darf nicht still bleiben.
        throw new RuntimeException('Keine freie Vorgangsnummer gefunden.');
    }
}
