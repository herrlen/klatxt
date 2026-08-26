<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Das Loeschprotokoll bekommt die fehlenden Zaehler.
 *
 * DeleteUserAccount zaehlt seit dem 8. August die geloeschten
 * Folge-Beziehungen und seit dem 23. August die Themen-Abos - und uebergibt
 * beides an DeletionLogEntry::create(). Dort endete es: weder die Tabelle
 * noch $fillable kannten die Spalten, und Eloquents Massenzuweisungsschutz
 * hat die Werte still verworfen.
 *
 * Das Protokoll ist der Nachweis nach Art. 17 DSGVO, dass geloescht wurde
 * und was. Ein Nachweis, der zwei Datenarten verschweigt, ist
 * unvollstaendig - genau das steht als Begruendung neben den Zaehlern, die
 * nie ankamen.
 *
 * Rueckwirkend laesst sich nichts rekonstruieren: die Beziehungen sind mit
 * den Konten weg. Die Altzeilen behalten deshalb 0, und das ist ehrlicher
 * als eine geschaetzte Zahl.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deletion_log', function (Blueprint $table) {
            $table->unsignedInteger('follows_deleted')->default(0)->after('consents_deleted');
            $table->unsignedInteger('topic_subscriptions_deleted')->default(0)->after('follows_deleted');
            $table->unsignedInteger('blocks_deleted')->default(0)->after('topic_subscriptions_deleted');
        });
    }

    public function down(): void
    {
        Schema::table('deletion_log', function (Blueprint $table) {
            $table->dropColumn(['follows_deleted', 'topic_subscriptions_deleted', 'blocks_deleted']);
        });
    }
};
