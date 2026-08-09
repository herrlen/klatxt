<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zurueckgezogene Beitraege.
 *
 * Bis zum 9. August 2026 liess sich ein veroeffentlichter Beitrag nicht
 * loeschen. Der Grund stand in PostPolicy und gilt unveraendert: mit dem
 * Beitrag verschwaende der ganze Strang, und die Antworten darunter
 * gehoeren anderen.
 *
 * Geaendert hat sich nicht das Argument, sondern die Reichweite. Ein
 * Beitrag ohne eine einzige Antwort haengt an niemandem - der wird
 * geloescht, Zeile und alles. Erst wenn Antworten daran haengen, bleibt
 * der Strang stehen und nur der eigene Text verschwindet. Dafuer ist diese
 * Spalte da.
 *
 * Getrennt von removed_at, obwohl beides denselben Effekt hat: das eine
 * ist eine Moderationsmassnahme mit Begruendungspflicht nach Art. 17 DSA,
 * das andere die eigene Entscheidung. Sie in einer Spalte zu fuehren hiesse,
 * einen Beitrag, den jemand selbst zurueckgezogen hat, im Protokoll wie
 * einen entfernten aussehen zu lassen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            /*
             * Zweck: Zeitpunkt, zu dem das schreibende Konto den Beitrag
             * zurueckgezogen hat.
             *
             * Kein Personenbezug ueber den hinaus, der ohnehin in user_id
             * steht: die Spalte sagt nur, dass der Text nicht mehr
             * angezeigt wird. Entsprechend keine eigene Loeschfrist - sie
             * verschwindet mit ihrer Zeile.
             */
            $table->timestamp('withdrawn_at')->nullable();

            // Listen, Suche und Sitemap fragen danach.
            $table->index('withdrawn_at');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            $table->dropIndex(['withdrawn_at']);
            $table->dropColumn('withdrawn_at');
        });
    }
};
