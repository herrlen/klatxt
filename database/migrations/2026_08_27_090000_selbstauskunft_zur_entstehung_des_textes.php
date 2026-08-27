<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Die Selbstauskunft, wie ein Beitrag entstanden ist.
 *
 * Freiwillig und ohne Vorbelegung: null heisst "nicht gesagt" und nicht
 * "von Hand geschrieben". Die zulaessigen Werte stehen in
 * config/klatxt.php ('digital_source.available') und werden serverseitig
 * validiert - die Spalte ist deshalb ein String und kein ENUM, sonst
 * braeuchte jeder weitere Wert eine Migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            $table->string('digital_source_type', 20)
                ->nullable()
                ->after('body')
                ->comment(
                    'Personenbezug: Selbstauskunft der schreibenden Person zur '
                    .'Entstehung des Textes, zugeordnet ueber posts.user_id. '
                    .'Zweck: Offenlegung nach Art. 50 Abs. 4 KI-VO durch die '
                    .'schreibende Person selbst. Loeschfrist: keine eigene - die '
                    .'Angabe lebt und stirbt mit dem Beitrag und wird bei der '
                    .'Kontoloeschung mit ihm anonymisiert.'
                );
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            $table->dropColumn('digital_source_type');
        });
    }
};
