<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nachweis, dass geloescht wurde - ohne festzuhalten, wer geloescht
     * wurde. Die Tabelle enthaelt bewusst keinen Fremdschluessel auf
     * users und keine E-Mail: ein Loeschprotokoll, das die geloeschte
     * Person benennt, hebt die Loeschung wieder auf.
     *
     * Die Zaehler dienen der Plausibilitaet ("es wurden 12 Kommentare
     * anonymisiert") und lassen sich nicht auf eine Person zurueckfuehren.
     */
    public function up(): void
    {
        Schema::create('deletion_log', function (Blueprint $table) {
            $table->id();

            // Anonyme Vorgangsnummer. Wird der betroffenen Person beim
            // Loeschen angezeigt, damit sie bei Rueckfragen auf den
            // Vorgang verweisen kann, ohne dass wir sie identifizieren.
            $table->uuid('reference')->unique();

            $table->unsignedInteger('posts_anonymised')->default(0);
            $table->unsignedInteger('comments_anonymised')->default(0);
            $table->unsignedInteger('votes_deleted')->default(0);
            $table->unsignedInteger('consents_deleted')->default(0);

            $table->timestamp('deleted_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deletion_log');
    }
};
