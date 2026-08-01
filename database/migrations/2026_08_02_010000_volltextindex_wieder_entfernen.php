<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Die Volltextindizes von gestern wieder entfernen.
 *
 * Sie waren einen Tag alt und haben nie funktioniert, jedenfalls nicht fuer
 * deutschen Text: MySQLs FULLTEXT trifft ganze Woerter. "parken" fand
 * "Anwohnerparken" nicht, "verbot" fand "Verbrennerverbot" nicht - und da
 * Komposita im Deutschen der Normalfall sind, ist das kein Randfall, sondern
 * die Mehrheit der Suchanfragen.
 *
 * Aufgefallen ist es erst in Produktion, weil die Tests auf SQLite laufen und
 * dort immer schon LIKE genommen haben. Genau diesen Unterschied hatte die
 * urspruengliche Migration als wunden Punkt benannt. Er ist eingetreten.
 *
 * Die Suche laeuft jetzt ueberall ueber LIKE, und ein Index, den niemand
 * nutzt, kostet bei jedem Schreibvorgang Zeit. Also weg damit statt liegen
 * lassen "fuer spaeter".
 *
 * down() legt sie wieder an - nicht weil das eine gute Idee waere, sondern
 * weil eine Migration ihren Vorzustand wiederherstellen koennen muss.
 */
return new class extends Migration
{
    public function up(): void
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

    public function down(): void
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

    private function mysql(): bool
    {
        return DB::getDriverName() === 'mysql';
    }
};
