<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Volltextindizes fuer die Suche.
 *
 * Bordmittel statt einer Suchmaschine: MySQL bringt FULLTEXT mit, und bei
 * einer Plattform in dieser Groessenordnung ist eine zusaetzliche
 * Abhaengigkeit samt eigenem Dienst, eigener Sicherung und eigenem
 * Datenschutzkapitel nicht zu rechtfertigen.
 *
 * Nur auf MySQL. SQLite - die Testumgebung - kennt keinen FULLTEXT-Index
 * dieser Art; dort faellt die Suche auf LIKE zurueck (siehe SearchService).
 * Das ist der wunde Punkt dieser Loesung und ausdruecklich benannt: der Pfad,
 * den die Tests nehmen, ist nicht der Pfad, den die Produktion nimmt.
 * Deshalb prueft AuffindbarkeitTest beide Wege ueber dieselbe Schnittstelle.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! $this->mysql()) {
            return;
        }

        Schema::table('posts', function (Blueprint $table): void {
            $table->fullText(['title', 'body'], 'posts_volltext');
        });

        Schema::table('comments', function (Blueprint $table): void {
            $table->fullText(['body'], 'comments_volltext');
        });
    }

    public function down(): void
    {
        if (! $this->mysql()) {
            return;
        }

        Schema::table('posts', function (Blueprint $table): void {
            $table->dropFullText('posts_volltext');
        });

        Schema::table('comments', function (Blueprint $table): void {
            $table->dropFullText('comments_volltext');
        });
    }

    private function mysql(): bool
    {
        return DB::getDriverName() === 'mysql';
    }
};
