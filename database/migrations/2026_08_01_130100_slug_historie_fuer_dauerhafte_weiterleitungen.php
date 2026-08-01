<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historie der Beitrags-Slugs.
 *
 * Ein Slug ist nach der Veroeffentlichung unveraenderlich. Der Regelfall
 * braucht diese Tabelle also nicht - sie ist die Absicherung fuer den
 * Ausnahmefall, in dem ein Slug doch geaendert werden muss (Tippfehler im
 * Titel vor der ersten Antwort, rechtlich gebotene Aenderung).
 *
 * Dann wandert der alte Slug hierher und liefert dauerhaft 301 auf den neuen.
 * Ohne diese Tabelle waere die Alternative ein 404 auf jede bereits geteilte
 * URL - und geteilte URLs sind bei einer Plattform ohne klickbare Links das
 * einzige Verbreitungsmittel, das es gibt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_slugs', function (Blueprint $table): void {
            $table->id();

            // Verschwindet der Beitrag, verschwindet auch seine Weiterleitung.
            // Ein Redirect ins Leere ist schlechter als ein ehrlicher 404.
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();

            // Eindeutig ueber alle Beitraege hinweg: ein historischer Slug darf
            // nicht spaeter als neuer Slug eines anderen Beitrags auftauchen,
            // sonst zeigt eine geteilte URL ploetzlich auf einen fremden Text.
            $table->string('slug', 96)->unique();

            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_slugs');
    }
};
