<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Einladungslinks.
 *
 * Zweck ist der Kaltstart: eine Meinungsplattform ohne Gegenrede ist keine.
 * Der Link ist das, was man einer realen Person schicken kann - er ersetzt
 * keine Registrierung und oeffnet keine Abkuerzung am Double-Opt-in vorbei.
 *
 * Was hier bewusst NICHT entsteht: ein Beziehungsgeflecht. created_by und
 * used_by stehen in keiner Oberflaeche, es gibt keine Ansicht "wen hat wer
 * eingeladen", und niemand folgt dadurch jemandem. Die beiden Spalten sind
 * Betriebsdaten - wer hat den Link ausgestellt, wurde er eingeloest.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitations', function (Blueprint $table) {
            $table->id();

            // Der Teil, der in der URL steht. Zufaellig, nicht ableitbar.
            $table->string('code', 32)->unique();

            /*
             * Zweck: interne Notiz, an wen der Link ging - sonst weiss nach
             * dem dritten Link niemand mehr, welcher wohin gehoert. Kann
             * einen Namen enthalten und liegt deshalb verschluesselt
             * (Cast 'encrypted').
             * Loeschfrist: mit der Einladung; spaetestens 12 Monate nach
             * Einloesung oder Ablauf.
             * TODO(entscheidung): Frist gehoert ins Loeschkonzept in
             * Sprint 5, zusammen mit der Frist fuer Meldungen.
             */
            $table->text('label')->nullable();

            /*
             * Zweck: wer den Link ausgestellt hat.
             * Loeschfrist: bei Kontoloeschung auf null, die Einladung bleibt.
             */
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            /*
             * Zweck: ob und von welchem Konto der Link eingeloest wurde -
             * damit ein Link nicht zweimal gilt.
             * Loeschfrist: bei Kontoloeschung auf null; used_at bleibt und
             * haelt fest, dass der Link verbraucht ist.
             */
            $table->foreignId('used_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('used_at')->nullable();

            // Ein Einladungslink ohne Ablauf ist ein dauerhaft offenes
            // Schluesselloch in einer Mail, die irgendwo weitergeleitet wird.
            $table->timestamp('expires_at');

            $table->timestamps();

            $table->index(['used_at', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
    }
};
