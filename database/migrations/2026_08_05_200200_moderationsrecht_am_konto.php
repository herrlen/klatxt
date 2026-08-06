<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wer moderieren darf.
 *
 * Kein Rang und kein Abzeichen: die Spalte steht nirgends in der
 * Oberflaeche, sie oeffnet nur das Gate "moderate". klatxt kennt bewusst
 * keine Ranglisten - das hier ist eine Betriebsrolle, keine Auszeichnung,
 * und sie ist von aussen nicht sichtbar.
 *
 * Zeitpunkt statt Ja/Nein, weil eine Moderationsentscheidung im Streitfall
 * gegen den Zeitraum geprueft wird, in dem die Person das Recht hatte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            /*
             * Zweck: Zugang zum Moderations-Backend, Nachweis der
             * Zustaendigkeit fuer Entscheidungen nach Art. 17 DSA.
             * Loeschfrist: mit der Kontoloeschung.
             */
            $table->timestamp('moderator_since')->nullable()->after('email_verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('moderator_since');
        });
    }
};
