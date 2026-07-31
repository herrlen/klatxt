<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->text('body');

            // Denormalisierte Stimmen. Der Widerspruchsbalken darf keine
            // Aggregatabfrage pro Thread ausloesen.
            $table->unsignedInteger('agree_count')->default(0);
            $table->unsignedInteger('dissent_count')->default(0);
            $table->unsignedInteger('comment_count')->default(0);

            // Vorberechnet, damit "Umstritten" als Standardsortierung einen
            // Index nutzen kann statt einer Berechnung ueber die ganze Tabelle.
            $table->double('controversy')->default(0);

            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();

            $table->index('controversy');
            $table->index('created_at');
            $table->index('last_activity_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('threads');
    }
};
