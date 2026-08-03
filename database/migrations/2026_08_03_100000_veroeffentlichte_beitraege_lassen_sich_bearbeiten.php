<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Ein veroeffentlichter Beitrag laesst sich vom eigenen Konto korrigieren.
 *
 * Bis hierher war das gesperrt, mit einem guten Grund: fremde Antworten
 * stuenden sonst neben einer Behauptung, die es nie gab. Der Grund faellt
 * nicht weg - er bekommt einen Zeitstempel. Wer bearbeitet, hinterlaesst
 * eine sichtbare Spur, und der Thread bleibt lesbar.
 *
 * updated_at taugt dafuer nicht: die Spalte springt bei jeder Aenderung an
 * der Zeile, auch wenn nur ein Zaehler hochgesetzt wurde. Eine Stimme ist
 * keine Bearbeitung.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            // Zeitpunkt der letzten inhaltlichen Bearbeitung nach der
            // Veroeffentlichung. Speist dateModified im Markup, lastmod in
            // der Sitemap und den Hinweis am Beitrag. Kein Personenbezug
            // ueber den hinaus, den der Beitrag ohnehin traegt - die Spalte
            // faellt mit ihm.
            $table->timestamp('edited_at')->nullable()->after('published_at');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            $table->dropColumn('edited_at');
        });
    }
};
