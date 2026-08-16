<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adressen von Beitraegen, die es endgueltig nicht mehr gibt.
 *
 * Seit dem 16. August 2026 nimmt eine Moderationsentscheidung den Beitrag
 * ganz aus der Datenbank - samt Antworten, ohne Frist. Damit faellt die
 * Notiz weg, die bis dahin an seiner Stelle stand, und mit ihr die Zeile in
 * post_slugs: deren Fremdschluessel loescht mit dem Beitrag.
 *
 * Ohne diese Tabelle liefe eine bereits geteilte Adresse danach in einen
 * 404, und das waere die falsche Auskunft. 404 heisst "gibt es hier nicht",
 * offen gelassen, ob spaeter doch. 410 heisst "gab es, ist endgueltig weg".
 * Nur das zweite nimmt Suchmaschinen die Seite zuegig aus dem Index - und
 * bei einer Plattform, deren einziges Verbreitungsmittel die kopierte URL
 * ist, ist das kein Feinschliff.
 *
 * Fuer das Zurueckziehen durch das schreibende Konto aendert sich nichts:
 * dort bleibt der Strang stehen, weil die Antworten darunter anderen
 * gehoeren.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gone_slugs', function (Blueprint $table): void {
            $table->id();

            /*
             * Zweck: die Adresse, unter der einmal ein Beitrag stand, damit
             * sie dauerhaft 410 liefern kann.
             *
             * Kein Personenbezug, deshalb keine Loeschfrist: ein Slug ist
             * die verkuerzte Ueberschrift, kein Merkmal einer Person. Das
             * schreibende Konto steht hier bewusst nicht - es zu vermerken
             * hiesse, ueber eine geloeschte Sache weiter Buch zu fuehren.
             * Eine Frist waere hier ohnehin widersinnig: der Eintrag
             * existiert genau dafuer, dauerhaft Auskunft zu geben.
             */
            $table->string('slug')->unique();

            /*
             * Die fruehere ID, damit auch die alte Adresse /beitrag/{id}
             * dieselbe Auskunft geben kann. Ohne Fremdschluessel - die
             * Zeile, auf die er zeigte, gibt es nicht mehr. Nicht eindeutig,
             * weil ein Beitrag im Lauf seines Lebens mehrere Adressen
             * gehabt haben kann.
             */
            $table->unsignedBigInteger('post_id')->nullable();
            $table->index('post_id');

            $table->timestamp('gone_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gone_slugs');
    }
};
