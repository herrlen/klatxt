<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nachweis der Einwilligung. Art. 7 Abs. 1 DSGVO verlangt, dass wir
     * belegen koennen, dass eine Einwilligung vorlag - und zwar in welche
     * Fassung. Ohne Versionsnummer ist der Nachweis wertlos, sobald die
     * Texte einmal geaendert wurden.
     */
    public function up(): void
    {
        Schema::create('consents', function (Blueprint $table) {
            $table->id();

            // Zweck: Zuordnung der Einwilligung zum Konto.
            // Loeschfrist: mit der Kontoloeschung.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Welches Dokument in welcher Fassung akzeptiert wurde.
            $table->enum('document_type', ['terms', 'privacy', 'age']);
            $table->string('document_version', 20);

            $table->timestamp('accepted_at');

            // Zweck: Nachweis der Einwilligung im Streitfall.
            // SHA-256 ueber IP + App-Pepper, nie Klartext. Nullable, weil
            // der Hash nach Ablauf der Frist geleert wird und der
            // Consent-Eintrag selbst als Nachweis bestehen bleibt.
            // Loeschfrist: 7 Tage (config klatxt.privacy.ip_retention_days).
            $table->string('ip_hash', 64)->nullable();

            $table->timestamps();

            // Fuer die Re-Consent-Pruefung beim Login: welche Fassung hat
            // dieses Konto zuletzt akzeptiert?
            $table->index(['user_id', 'document_type', 'accepted_at']);

            // Fuer das Leeren abgelaufener IP-Hashes.
            $table->index('accepted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consents');
    }
};
