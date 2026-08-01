<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indizes fuer die neuen Sortierungen "positiv" und "negativ".
 *
 * Ohne sie liest MySQL fuer jede Feedseite die gesamte Tabelle und
 * sortiert im Speicher. Bei vier Beitraegen faellt das nicht auf, bei
 * viertausend schon - und dann ist es ein Vorfall und keine Aufgabe.
 *
 * Zusammengesetzt mit published_at, weil der Feed immer erst danach
 * filtert.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            $table->index(['published_at', 'agree_count']);
            $table->index(['published_at', 'dissent_count']);
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            $table->dropIndex(['published_at', 'agree_count']);
            $table->dropIndex(['published_at', 'dissent_count']);
        });
    }
};
