<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()
                ->constrained('comments')->cascadeOnDelete();
            // Nullable aus demselben Grund wie bei posts: die Loeschung
            // eines Kontos anonymisiert seine Kommentare, statt sie zu
            // entfernen - sonst zerfaellt jeder Diskussionsstrang, an dem
            // das Konto beteiligt war. Zweck: Zuordnung des Kommentars zum
            // Konto. Loeschfrist: sofort mit der Kontoloeschung.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $table->text('body');

            // Sortierbarer Pfad mit nullgefuellten Segmenten: 0001.0001.0002.
            // Als reine Anzeigeform ("1.1.2") waere die Sortierung falsch,
            // weil "1.10" alphabetisch vor "1.9" laege. Die sichtbare
            // Thread-Position leitet das Model aus diesem Pfad ab.
            $table->string('path', 191);

            // Tiefe der Verschachtelung, 1 = direkte Antwort auf den Beitrag.
            $table->unsignedSmallInteger('depth')->default(1);

            // Haltung zur Entscheidung (zustimmung/widerspruch/nachfrage).
            // Gehoert zum Haltungs-Umschalter, der hinter einem Config-Flag
            // liegt und standardmaessig aus ist - deshalb nullable.
            $table->enum('stance', ['agree', 'dissent', 'question'])->nullable();

            $table->unsignedInteger('agree_count')->default(0);
            $table->unsignedInteger('dissent_count')->default(0);
            $table->double('controversy')->default(0);

            $table->timestamps();

            // Sortierung innerhalb eines Beitrags laeuft ueber den Pfad.
            $table->index(['post_id', 'path']);
            $table->index(['post_id', 'controversy']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comments');
    }
};
