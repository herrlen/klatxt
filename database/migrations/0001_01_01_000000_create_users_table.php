<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();

            // Pseudonym statt Klarname, eindeutig. Es gibt bewusst kein
            // Feld fuer ein Profilbild oder einen Avatar - an der Stelle,
            // wo andere Plattformen ein Bild setzen, steht bei klatxt die
            // Thread-Position.
            $table->string('pseudonym', 40)->unique();

            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();

            // Abweichung vom Laravel-Standard: dort stehen hier
            // ip_address im Klartext und der volle User-Agent. Beides ist
            // personenbezogen und wird von Laravel selbst nirgends
            // ausgewertet - es liegt nur herum. Wir speichern stattdessen
            // den gepfefferten Hash, mit dem sich ein Sitzungsdiebstahl
            // (Sitzung wechselt die Herkunft) weiterhin erkennen laesst.
            // Zweck: Missbrauchserkennung. Loeschfrist: mit der Sitzung,
            // spaetestens nach SESSION_LIFETIME.
            $table->string('ip_hash', 64)->nullable();

            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
