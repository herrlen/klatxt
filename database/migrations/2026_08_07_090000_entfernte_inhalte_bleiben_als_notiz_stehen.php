<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Entfernte Inhalte.
 *
 * Kein DELETE und kein SoftDelete auf der Zeile: mit dem Beitrag
 * verschwaende der ganze Strang, und die Antworten darunter gehoeren
 * anderen. Entfernt wird deshalb der Text aus der Ansicht, nicht der
 * Datensatz aus der Datenbank - an seiner Stelle steht eine Notiz, damit
 * die Antworten nachvollziehbar bleiben.
 *
 * Der Text selbst bleibt in body stehen. Das ist Absicht: nach Art. 17 DSA
 * muss die Entscheidung begruendet werden, und eine Begruendung, die sich
 * nicht mehr auf den Wortlaut beziehen kann, ist im Streitfall wertlos.
 * Sichtbar ist er nach dem Entfernen fuer niemanden mehr, auch nicht fuer
 * das schreibende Konto.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['posts', 'comments'] as $tabelle) {
            Schema::table($tabelle, function (Blueprint $table): void {
                /*
                 * Zweck: Zeitpunkt der Entfernung, Nachweis der zuegigen
                 * Bearbeitung nach Art. 16 Abs. 6 DSA.
                 * Loeschfrist: keine - ohne diesen Zeitpunkt laesst sich
                 * nicht belegen, wann gehandelt wurde.
                 */
                $table->timestamp('removed_at')->nullable();

                /*
                 * Zweck: welches Konto entfernt hat.
                 * Loeschfrist: bei Kontoloeschung auf null; das
                 * Moderationsprotokoll haelt die Person weiterhin fest.
                 */
                $table->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete();

                // Listen, Suche und Sitemap fragen danach.
                $table->index('removed_at');
            });
        }
    }

    public function down(): void
    {
        foreach (['posts', 'comments'] as $tabelle) {
            Schema::table($tabelle, function (Blueprint $table): void {
                $table->dropForeign(['removed_by']);
                $table->dropIndex(['removed_at']);
                $table->dropColumn(['removed_at', 'removed_by']);
            });
        }
    }
};
