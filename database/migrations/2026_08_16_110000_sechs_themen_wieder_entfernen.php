<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Sechs Themen heraus: Arbeit, Deutschland, Digitales, Europa, Stadt, Wohnen.
 *
 * Achtzehn Themen waren mehr, als geschrieben wird. Eine Themenliste, die
 * breiter ist als die Plattform, besteht zum groessten Teil aus leeren
 * Seiten - und eine leere Themenseite ist nach F6 ohnehin noindex, also eine
 * Kachel, die niemanden irgendwohin fuehrt. Zwoelf bleiben.
 *
 * Der Seeder kann das nicht: er legt an (firstOrCreate) und loescht nie.
 * Das ist Absicht - ein Seeder, der Zeilen entfernt, waere bei jedem
 * Deployment eine Loeschung ohne Rueckfrage.
 *
 * ABWEICHUNG von 2026_08_04_210000, das im selben Fall abbricht: dort galt
 * "erst umtragen, dann loeschen", weil ein heimlich entwurzelter Beitrag
 * schlimmer waere als ein lauter Abbruch. Am 16. August 2026 ist
 * ausdruecklich anders entschieden worden - in der Produktion haengt ein
 * Beitrag an "Digitales", und er soll sein Thema verlieren statt ein neues
 * zu bekommen. Heimlich ist das hier nicht: das Loesen steht als eigener
 * Schritt im Code, die Zahl steht im Ausgabeprotokoll der Migration, und
 * ein Beitrag ohne Thema ist ein vorgesehener Zustand (topic_id ist
 * nullable, nullOnDelete).
 */
return new class extends Migration
{
    /** @var array<string,string> Name => Slug */
    private const THEMEN = [
        'Arbeit' => 'arbeit',
        'Deutschland' => 'deutschland',
        'Digitales' => 'digitales',
        'Europa' => 'europa',
        'Stadt' => 'stadt',
        'Wohnen' => 'wohnen',
    ];

    public function up(): void
    {
        $ids = DB::table('topics')->whereIn('slug', self::THEMEN)->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        // Ausdruecklich vor dem Loeschen und nicht dem Fremdschluessel
        // ueberlassen: nullOnDelete taete dasselbe, aber dann stuende
        // nirgends, dass es passiert ist.
        $geloest = DB::table('posts')->whereIn('topic_id', $ids)->update(['topic_id' => null]);

        DB::table('topics')->whereIn('id', $ids)->delete();

        echo "    {$geloest} beitrag/beitraege haben ihr thema verloren.\n";
    }

    /**
     * Zurueck bekommen die Themen ihren Namen, aber nicht ihre alte ID -
     * die vergibt die Datenbank neu. Welcher Beitrag vorher an welchem
     * Thema hing, ist damit nicht wiederherstellbar; das ist der Preis der
     * Entscheidung und steht hier, damit ihn niemand spaeter sucht.
     */
    public function down(): void
    {
        foreach (self::THEMEN as $name => $slug) {
            DB::table('topics')->insertOrIgnore([
                'name' => $name,
                'slug' => $slug,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
};
