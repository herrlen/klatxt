<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Das Loeschprotokoll zaehlt auch die widerrufenen Zugriffstoken.
 *
 * Ein Token traegt den Geraetenamen, den jemand selbst vergeben hat
 * ("iPhone von Len") - ein personenbezogenes Datum. Der Nachweis nach
 * Art. 17 DSGVO soll sagen, was geloescht wurde; eine Datenart, die dabei
 * verschwiegen wird, fehlt im Nachweis.
 *
 * Altzeilen behalten 0. Rueckwirkend laesst sich nichts rekonstruieren -
 * die Token sind weg oder waren nie da -, und 0 ist ehrlicher als eine
 * geschaetzte Zahl.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deletion_log', function (Blueprint $table): void {
            $table->unsignedInteger('tokens_deleted')->default(0)->after('consents_deleted');
        });
    }

    public function down(): void
    {
        Schema::table('deletion_log', function (Blueprint $table): void {
            $table->dropColumn('tokens_deleted');
        });
    }
};
