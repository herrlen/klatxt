<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Protokoll aller Moderationsentscheidungen.
 *
 * Nur anfuegen, nie aendern, nie loeschen. Ein Protokoll, das sich
 * nachtraeglich korrigieren laesst, beweist nichts - und der Nachweis ist
 * der einzige Grund, aus dem es existiert. Die Sperre sitzt im Model
 * (App\Models\ModerationLogEntry): ein update oder delete wirft dort eine
 * Exception, statt still zu laufen.
 *
 * Bewusst keine updated_at-Spalte. Eine Zeile, die sich nicht aendern
 * laesst, braucht keinen Zeitpunkt der letzten Aenderung; die Spalte wuerde
 * nur suggerieren, dass es ihn geben koennte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_audit_log', function (Blueprint $table) {
            $table->id();

            // Was geschehen ist: report_received, review_started,
            // content_removed, report_rejected, user_suspended.
            $table->string('action', 40);

            // Worauf es sich bezieht - Meldung, Beitrag, Kommentar, Konto.
            $table->morphs('subject');

            /*
             * Zweck: wer gehandelt hat. Nullable fuer Eintraege, die das
             * System selbst schreibt (Eingang einer Meldung).
             * Loeschfrist: keine - die Spalte wird bei Kontoloeschung NICHT
             * geleert und die Zeile nicht entfernt, weil das Protokoll sonst
             * seinen Zweck verliert. Rechtsgrundlage ist Art. 17 Abs. 1
             * lit. c DSGVO: die Verarbeitung ist zur Erfuellung der Pflichten
             * aus Art. 16/17 DSA erforderlich. Deshalb steht hier kein
             * Fremdschluessel mit nullOnDelete, sondern nur die Id.
             */
            $table->unsignedBigInteger('actor_id')->nullable();

            /*
             * Zweck: der Sachverhalt der Entscheidung, so wie er zum
             * Zeitpunkt der Entscheidung galt - Kategorie, Begruendung,
             * vorheriger Status. Kann personenbezogene Angaben aus der
             * Meldung enthalten.
             * Loeschfrist: keine, siehe oben.
             */
            $table->json('payload')->nullable();

            // Nur created_at, siehe Kopf.
            $table->timestamp('created_at');

            // Der Index auf subject_type/subject_id kommt schon aus morphs().
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_audit_log');
    }
};
