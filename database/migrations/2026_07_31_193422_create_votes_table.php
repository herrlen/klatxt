<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Polymorph: bewertet werden Beitraege und Kommentare.
            $table->morphs('votable');

            // Zustimmung oder Widerspruch. Bewusst keine Skala, kein Score,
            // kein Karma - nur zwei Richtungen.
            $table->enum('value', ['agree', 'dissent']);

            $table->timestamps();

            // Eine Stimme pro Person und Objekt. Der Wechsel der Richtung
            // aktualisiert die bestehende Zeile, statt eine zweite anzulegen.
            $table->unique(['user_id', 'votable_type', 'votable_id'], 'votes_one_per_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('votes');
    }
};
