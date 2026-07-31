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
            $table->foreignId('thread_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()
                ->constrained('comments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');

            // Sortierbarer Pfad mit nullgefuellten Segmenten: 0001.0001.0002.
            // Als reine Anzeigeform ("1.1.2") waere die Sortierung falsch,
            // weil "1.10" alphabetisch vor "1.9" laege. Die sichtbare
            // Position leitet das Model aus diesem Pfad ab.
            $table->string('path', 191);

            // Tiefe der Verschachtelung, 1 = direkte Antwort auf den Thread.
            $table->unsignedSmallInteger('depth')->default(1);

            $table->unsignedInteger('agree_count')->default(0);
            $table->unsignedInteger('dissent_count')->default(0);
            $table->double('controversy')->default(0);

            $table->timestamps();

            // Sortierung innerhalb eines Threads laeuft ueber den Pfad.
            $table->index(['thread_id', 'path']);
            $table->index(['thread_id', 'controversy']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comments');
    }
};
