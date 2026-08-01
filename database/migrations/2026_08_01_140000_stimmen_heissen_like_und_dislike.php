<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Die Stimmwerte heissen like und dislike.
 *
 * Abbildung, in beide Richtungen verlustfrei:
 *
 *   agree    ->  like
 *   dissent  ->  dislike
 *
 * Kein dritter Wert. "equal" ist der ausgeglichene Stand zwischen beiden und
 * wird aus dem Verhaeltnis berechnet (App\Support\Contest::state) - er ist
 * nichts, was jemand abgibt, sondern etwas, das sich ergibt. Eine dritte
 * Enum-Auspraegung wuerde behaupten, man koenne "unentschieden" stimmen.
 *
 * Der Zwischenschritt mit vier Auspraegungen ist noetig, weil MySQL eine
 * Zeile nicht auf einen Wert setzen laesst, den das Enum noch nicht kennt.
 *
 * NICHT umbenannt: die Zaehlspalten agree_count und dissent_count auf posts
 * und comments. Das war die getroffene Entscheidung, kein Versehen - sie
 * beruehrt Produktionsdaten ohne fachlichen Gewinn, solange die Oberflaeche
 * deutsch bleibt. Die Namen laufen damit auseinander; wer das aufloest,
 * schreibt eine eigene Migration.
 */
return new class extends Migration
{
    private const HIN = ['agree' => 'like', 'dissent' => 'dislike'];

    public function up(): void
    {
        $this->auspraegungen(['agree', 'dissent', 'like', 'dislike']);

        foreach (self::HIN as $alt => $neu) {
            DB::table('votes')->where('value', $alt)->update(['value' => $neu]);
        }

        $this->auspraegungen(['like', 'dislike']);
    }

    public function down(): void
    {
        $this->auspraegungen(['agree', 'dissent', 'like', 'dislike']);

        foreach (self::HIN as $alt => $neu) {
            DB::table('votes')->where('value', $neu)->update(['value' => $alt]);
        }

        $this->auspraegungen(['agree', 'dissent']);
    }

    /**
     * Setzt die erlaubten Auspraegungen der Spalte neu.
     *
     * MySQL kann das an Ort und Stelle. SQLite kennt kein ENUM - dort liegt
     * eine CHECK-Bedingung auf der Spalte, und die laesst sich nur ueber einen
     * Tabellenneuaufbau aendern, den der Schema-Builder uebernimmt.
     *
     * @param  list<string>  $werte
     */
    private function auspraegungen(array $werte): void
    {
        if (DB::getDriverName() === 'mysql') {
            $liste = implode(', ', array_map(
                static fn (string $wert): string => "'".$wert."'",
                $werte,
            ));

            DB::statement("ALTER TABLE votes MODIFY value ENUM({$liste}) NOT NULL");

            return;
        }

        Schema::table('votes', function (Blueprint $table) use ($werte): void {
            $table->enum('value', $werte)->change();
        });
    }
};
