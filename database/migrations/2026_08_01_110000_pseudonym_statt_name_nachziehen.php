<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Ersetzt die Spalte name durch pseudonym - der zweite Fall derselben
 * Sorte wie die Altbestand-Migration.
 *
 * Die users-Migration wurde beim ersten Deployment ausgefuehrt, als dort
 * noch Laravels Standardfeld name stand. "Schritt 2" hat daraus pseudonym
 * gemacht - in derselben Datei, die laengst als erledigt eingetragen war.
 * Auf der ausgerollten Datenbank kam die Aenderung deshalb nie an, und
 * jede Abfrage auf pseudonym lief ins Leere.
 *
 * Die Umstellung ist zugleich eine Datenminimierung: name enthielt bei den
 * Demo-Konten klarnamenaehnliche Werte ("anke reuter"), und genau die will
 * klatxt nicht speichern. Aus ihnen wird ein slug-faehiges Pseudonym, die
 * Spalte selbst faellt weg.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'pseudonym')) {
            return;
        }

        // Erst nullable anlegen: eine unique-Spalte laesst sich nicht in
        // eine gefuellte Tabelle setzen, ohne sie vorher zu befuellen.
        Schema::table('users', function (Blueprint $table): void {
            $table->string('pseudonym', 40)->nullable()->after('id');
        });

        $this->pseudonymeVergeben();

        Schema::table('users', function (Blueprint $table): void {
            $table->string('pseudonym', 40)->nullable(false)->change();
            $table->unique('pseudonym');
        });

        if (Schema::hasColumn('users', 'name')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('name');
            });
        }
    }

    /**
     * Aus "Anke Reuter" wird "anke_reuter". Kollisionen bekommen eine
     * laufende Nummer angehaengt; was uebrig bleibt oder zu kurz ist,
     * faellt auf konto_<id> zurueck.
     *
     * Die Regeln stimmen mit AccountRules::pseudonym() ueberein: nur
     * Kleinbuchstaben, Ziffern, Binde- und Unterstrich, weder am Anfang
     * noch am Ende ein Trennzeichen, 3 bis 30 Zeichen.
     */
    private function pseudonymeVergeben(): void
    {
        $vergeben = [];
        $hatName = Schema::hasColumn('users', 'name');

        DB::table('users')->orderBy('id')->select(['id', 'name', 'email'])
            ->when(! $hatName, fn ($q) => $q->select(['id', 'email']))
            ->chunkById(200, function ($konten) use (&$vergeben): void {
                foreach ($konten as $konto) {
                    $basis = Str::of((string) ($konto->name ?? ''))
                        ->lower()
                        ->ascii()
                        ->replaceMatches('/[^a-z0-9]+/', '_')
                        ->trim('_')
                        ->limit(30, '')
                        ->value();

                    if (mb_strlen($basis) < 3) {
                        $basis = 'konto_'.$konto->id;
                    }

                    $pseudonym = $basis;
                    $lauf = 1;

                    while (
                        isset($vergeben[$pseudonym])
                        || DB::table('users')->where('pseudonym', $pseudonym)->exists()
                    ) {
                        $pseudonym = Str::limit($basis, 27, '').'_'.(++$lauf);
                    }

                    $vergeben[$pseudonym] = true;

                    DB::table('users')->where('id', $konto->id)
                        ->update(['pseudonym' => $pseudonym]);
                }
            });
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Diese Migration laesst sich nicht zurueckrollen. Der Rueckweg '
            .'ist die Sicherung, die vor dem Deployment gezogen wurde.'
        );
    }
};
