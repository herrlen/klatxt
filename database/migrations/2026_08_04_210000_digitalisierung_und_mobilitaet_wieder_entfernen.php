<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Zwei Themen wieder heraus.
 *
 * "Digitalisierung" und "Mobilitaet" standen einen Tag lang neben
 * "Digitales" und "Stadt". Zwei Kacheln fuer dieselbe Frage sind schlechter
 * als eine: wer eine These ueber Radwege schreibt, muss raten, welche
 * gemeint ist - und die Beitraege verteilen sich auf zwei Themenseiten, von
 * denen dann keine traegt.
 *
 * Der Seeder kann das nicht: er legt an (firstOrCreate) und loescht nie.
 * Das ist Absicht - ein Seeder, der Zeilen entfernt, waere bei jedem
 * Deployment eine Loeschung ohne Rueckfrage.
 *
 * Haengt an einem der beiden noch ein Beitrag, bricht diese Migration ab.
 * Ein stiller Abbruch waere hier der schlimmere Weg (E2): das Thema bliebe
 * in der Datenbank, verschwaende aus der Konfiguration, und niemand
 * erfuehre davon. Wer den Fall wirklich hat, schreibt eine zweite
 * Migration, die die Beitraege vorher umtraegt.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const SLUGS = ['digitalisierung', 'mobilitaet'];

    public function up(): void
    {
        $mitBeitraegen = DB::table('topics')
            ->join('posts', 'posts.topic_id', '=', 'topics.id')
            ->whereIn('topics.slug', self::SLUGS)
            ->pluck('topics.slug')
            ->unique()
            ->values()
            ->all();

        if ($mitBeitraegen !== []) {
            throw new RuntimeException(
                'An diesen Themen haengen noch Beitraege: '.implode(', ', $mitBeitraegen)
                .'. Erst umtragen, dann loeschen.'
            );
        }

        DB::table('topics')->whereIn('slug', self::SLUGS)->delete();
    }

    /**
     * Zurueck bekommen die Themen ihren Namen, aber nicht ihre alte ID -
     * die vergibt die Datenbank neu. Das ist unschaedlich, weil kein
     * Beitrag auf sie zeigt; genau das hat up() vorher geprueft.
     */
    public function down(): void
    {
        foreach (['Digitalisierung' => 'digitalisierung', 'Mobilität' => 'mobilitaet'] as $name => $slug) {
            DB::table('topics')->insertOrIgnore([
                'name' => $name,
                'slug' => $slug,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
};
