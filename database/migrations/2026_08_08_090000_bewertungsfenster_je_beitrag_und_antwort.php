<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Das Bewertungsfenster.
 *
 * Ein Beitrag ist 48 Stunden ab Veroeffentlichung bewertbar (Dauer in
 * config/klatxt.php), danach steht der Stand fest. Antworten bleiben
 * moeglich - geschlossen wird die Bewertung, nicht die Diskussion.
 *
 * Der Endzeitpunkt steht in der Spalte und wird nicht bei jeder Anzeige aus
 * published_at neu gerechnet. Zwei Gruende: eine spaetere Aenderung der
 * Fensterdauer darf abgeschlossene Staende nicht rueckwirkend wieder
 * oeffnen, und die Sortierung braucht eine Spalte, gegen die sie filtern
 * kann, ohne in jeder Zeile zu rechnen.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['posts', 'comments'] as $tabelle) {
            Schema::table($tabelle, function (Blueprint $table): void {
                /*
                 * Zweck: Ende des Bewertungsfensters. Null heisst, dass es
                 * keins gibt - ein Entwurf ist nie bewertbar.
                 *
                 * Kein Personenbezug: der Wert leitet sich allein aus dem
                 * Veroeffentlichungszeitpunkt des Inhalts ab und sagt nichts
                 * ueber eine Person. Entsprechend keine Loeschfrist; die
                 * Spalte verschwindet mit ihrer Zeile.
                 */
                $table->timestamp('votes_close_at')->nullable();

                // Die Umstritten-Sortierung filtert dagegen, das Archiv
                // sortiert danach.
                $table->index('votes_close_at');
            });
        }

        $stunden = (int) config('klatxt.voting.window_hours');

        /*
         * Bestandsdaten.
         *
         * Gerechnet wird ab dem tatsaechlichen Veroeffentlichungszeitpunkt
         * und nicht ab jetzt. Ein Fenster, das mit der Migration neu
         * startet, waere eine erfundene Frist - genau das, was E7 auch in
         * der neuen Fassung ausschliesst. Wer vor drei Tagen veroeffentlicht
         * hat, ist danach abgeschlossen, und das ist die richtige Antwort.
         */
        DB::table('posts')
            ->whereNotNull('published_at')
            ->update(['votes_close_at' => DB::raw($this->plusHours('published_at', $stunden))]);

        /*
         * Antworten enden nie nach ihrem Beitrag. Eine Antwort aus Stunde 47
         * hat eine Stunde, nicht 48 - sonst liesse sich der Stand eines
         * abgeschlossenen Beitrags ueber seine Kommentare weiter bewegen.
         *
         * Zeilenweise statt als ein UPDATE mit JOIN: MySQL und SQLite
         * schreiben Multi-Table-Updates verschieden, und der Bestand ist
         * klein genug, dass die Schleife nichts kostet.
         */
        DB::table('comments')
            ->join('posts', 'comments.post_id', '=', 'posts.id')
            ->whereNotNull('posts.votes_close_at')
            ->select('comments.id', 'comments.created_at', 'posts.votes_close_at')
            ->orderBy('comments.id')
            ->chunk(500, function ($zeilen): void {
                foreach ($zeilen as $zeile) {
                    $eigenes = strtotime((string) $zeile->created_at) + $this->fensterSekunden();
                    $desBeitrags = strtotime((string) $zeile->votes_close_at);

                    DB::table('comments')->where('id', $zeile->id)->update([
                        'votes_close_at' => date('Y-m-d H:i:s', min($eigenes, $desBeitrags)),
                    ]);
                }
            });
    }

    public function down(): void
    {
        foreach (['posts', 'comments'] as $tabelle) {
            Schema::table($tabelle, function (Blueprint $table): void {
                $table->dropIndex(['votes_close_at']);
                $table->dropColumn('votes_close_at');
            });
        }
    }

    private function fensterSekunden(): int
    {
        return (int) config('klatxt.voting.window_hours') * 3600;
    }

    /**
     * Stundenaddition in der jeweiligen Datenbank.
     *
     * MySQL kennt DATE_ADD, SQLite kennt datetime(...). Ohne die
     * Fallunterscheidung laeuft die Migration lokal oder in Produktion,
     * aber nicht in beiden.
     */
    private function plusHours(string $spalte, int $stunden): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "datetime({$spalte}, '+{$stunden} hours')"
            : "DATE_ADD({$spalte}, INTERVAL {$stunden} HOUR)";
    }
};
