<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kontosperren und interne Notizen an Meldungen.
 *
 * Eine Sperre nimmt das Schreibrecht, nicht den Zugang. Wer gesperrt ist,
 * muss weiterhin lesen, seine Daten exportieren und sein Konto loeschen
 * koennen - sonst waere die Sperre ein Weg, jemanden von seinen
 * Betroffenenrechten abzuschneiden.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            /*
             * Zweck: Beginn der Sperre. Null heisst nicht gesperrt.
             * Loeschfrist: mit der Kontoloeschung.
             */
            $table->timestamp('suspended_at')->nullable();

            /*
             * Zweck: Ende der Sperre. Null bei laufender Sperre heisst
             * unbefristet - deshalb wird immer gegen suspended_at geprueft
             * und nie allein gegen diese Spalte.
             * Loeschfrist: mit der Kontoloeschung.
             */
            $table->timestamp('suspended_until')->nullable();

            /*
             * Zweck: die Begruendung, die dem Konto nach Art. 17 DSA
             * mitgeteilt wird. Pflichtangabe beim Sperren.
             * Loeschfrist: mit der Kontoloeschung.
             */
            $table->text('suspension_reason')->nullable();

            /*
             * Zweck: wer gesperrt hat.
             * Loeschfrist: bei Kontoloeschung auf null; das
             * Moderationsprotokoll haelt die Person weiterhin fest.
             */
            $table->foreignId('suspended_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index('suspended_at');
        });

        Schema::table('reports', function (Blueprint $table): void {
            /*
             * Zweck: interne Notiz der Moderation zum Vorgang. Verlaesst die
             * Moderationsansicht nie - weder in einer Mail noch im
             * Datenexport.
             * Verschluesselt, weil sie regelmaessig festhaelt, wer sich
             * ueber wen beschwert hat.
             * Loeschfrist: mit dem Vorgang.
             */
            $table->text('moderator_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['suspended_by']);
            $table->dropIndex(['suspended_at']);
            $table->dropColumn(['suspended_at', 'suspended_until', 'suspension_reason', 'suspended_by']);
        });

        Schema::table('reports', function (Blueprint $table): void {
            $table->dropColumn('moderator_note');
        });
    }
};
