<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table) {
            $table->id();

            // Nullable, weil ein geloeschtes Konto seine Beitraege nicht
            // mitreisst: bei der Kontoloeschung wird user_id auf null
            // gesetzt und der Beitrag verliert damit jeden Personenbezug.
            // Zweck: Zuordnung des Beitrags zum Konto. Loeschfrist: sofort
            // mit der Kontoloeschung.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            // Genau ein Thema je Beitrag. Nullable nur, damit ein Entwurf
            // ohne Themenwahl gespeichert werden kann - beim Veroeffentlichen
            // ist es Pflicht.
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();

            $table->string('title', 120);
            $table->text('body');

            // null = Entwurf. Nur veroeffentlichte Beitraege tauchen im Feed
            // und auf fremden Profilen auf.
            $table->timestamp('published_at')->nullable();

            // Denormalisierte Stimmen. Der Widerspruchsbalken darf keine
            // Aggregatabfrage pro Beitrag ausloesen.
            $table->unsignedInteger('agree_count')->default(0);
            $table->unsignedInteger('dissent_count')->default(0);
            $table->unsignedInteger('comment_count')->default(0);

            // Vorberechnet, damit "Umstritten" als Standardsortierung einen
            // Index nutzen kann statt einer Berechnung ueber die ganze Tabelle.
            $table->double('controversy')->default(0);

            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();

            $table->index(['published_at', 'controversy']);
            $table->index(['published_at', 'created_at']);
            $table->index(['published_at', 'last_activity_at']);
            $table->index(['user_id', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('posts');
    }
};
