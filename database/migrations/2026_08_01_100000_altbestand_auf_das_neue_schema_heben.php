<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hebt eine bereits ausgerollte Datenbank auf das neue Schema.
 *
 * Vorgeschichte: die Umbenennung Thread->Post und Rating->Vote wurde in den
 * bestehenden Migrationsdateien vorgenommen statt in neuen. Auf einer
 * frischen Datenbank stimmt danach alles - auf einer, die den alten Stand
 * schon ausgefuehrt hat, passiert dagegen zweierlei:
 *
 *   - "create_posts_table" und "create_votes_table" gelten als neu und
 *     legen leere Tabellen an. Die Daten bleiben in threads und ratings
 *     liegen und tauchen nirgends mehr auf.
 *   - "create_users_table" und "create_comments_table" gelten als erledigt.
 *     Ihre nachtraeglichen Aenderungen - ip_hash statt ip_address, ein
 *     nullbares user_id fuer die Anonymisierung - kommen nie an.
 *
 * Diese Migration laeuft nach allen anderen und raeumt genau das auf: sie
 * traegt die Daten hinueber und zieht die beiden uebersprungenen
 * Aenderungen nach.
 *
 * Auf einer frischen Datenbank tut sie nichts - dort gibt es kein threads.
 *
 * Rueckwaerts geht sie nicht: down() wuerde Daten in ein Schema
 * zurueckschreiben, das die Anwendung nicht mehr kennt. Der Rueckweg ist
 * die Sicherung, die vor dem Deployment gezogen wird.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Alles hier haengt am alten Bestand. Ohne ihn ist nichts zu tun.
        if (Schema::hasTable('threads')) {
            $this->beitraegeUebernehmen();
            $this->stimmenUebernehmen();
        }

        // Die beiden Aenderungen an bereits ausgefuehrten Migrationen. Jede
        // prueft ihren eigenen Zustand, damit die Migration auch auf einer
        // halb aktualisierten Datenbank noch das Richtige tut.
        $this->kommentareNachziehen();
        $this->sitzungenNachziehen();

        if (Schema::hasTable('threads')) {
            $this->altbestandEntfernen();
        }
    }

    /**
     * threads -> posts. Die IDs bleiben erhalten, sonst zeigen die
     * Kommentare ins Leere.
     *
     * published_at gab es im alten Modell nicht: dort war jeder Beitrag
     * sofort oeffentlich. Der Erstellzeitpunkt ist also die ehrlichste
     * Antwort auf die Frage, seit wann er veroeffentlicht ist.
     */
    private function beitraegeUebernehmen(): void
    {
        DB::statement('
            INSERT INTO posts (
                id, user_id, topic_id, title, body, published_at,
                agree_count, dissent_count, comment_count, controversy,
                last_activity_at, created_at, updated_at
            )
            SELECT
                id, user_id, NULL, title, body, created_at,
                agree_count, dissent_count, comment_count, controversy,
                last_activity_at, created_at, updated_at
            FROM threads
        ');
    }

    /**
     * ratings -> votes. Zwei Umbenennungen auf einmal: die Spalten
     * (rateable -> votable, stance -> value) und der gespeicherte
     * Klassenname in der polymorphen Typspalte.
     */
    private function stimmenUebernehmen(): void
    {
        DB::statement('
            INSERT INTO votes (
                id, user_id, votable_type, votable_id, value,
                created_at, updated_at
            )
            SELECT
                id, user_id,
                CASE WHEN rateable_type = ? THEN ? ELSE rateable_type END,
                rateable_id, stance,
                created_at, updated_at
            FROM ratings
        ', ['App\Models\Thread', 'App\Models\Post']);
    }

    /**
     * Der Kommentar zeigte auf einen Thread und gehoerte zwingend zu einem
     * Konto. Beides aendert sich: er zeigt auf einen Beitrag, und er
     * ueberlebt die Loeschung seines Kontos ohne Personenbezug.
     */
    private function kommentareNachziehen(): void
    {
        if (! Schema::hasColumn('comments', 'thread_id')) {
            return;
        }

        // Erst die Verweise loesen - solange der Fremdschluessel auf
        // threads zeigt, laesst sich weder die Spalte umbenennen noch die
        // alte Tabelle spaeter entfernen.
        Schema::table('comments', function (Blueprint $table): void {
            $table->dropForeign(['thread_id']);
            $table->dropForeign(['user_id']);
            $table->dropIndex(['thread_id', 'path']);
            $table->dropIndex(['thread_id', 'controversy']);
        });

        Schema::table('comments', function (Blueprint $table): void {
            $table->renameColumn('thread_id', 'post_id');
        });

        Schema::table('comments', function (Blueprint $table): void {
            // Nullable, damit die Kontoloeschung anonymisieren kann, statt
            // den Strang mitzureissen.
            $table->unsignedBigInteger('user_id')->nullable()->change();

            // Haltung zur Entscheidung. Gehoert zum Umschalter, der hinter
            // einem Config-Flag liegt und aus ist - deshalb nullable.
            $table->enum('stance', ['agree', 'dissent', 'question'])->nullable();
        });

        Schema::table('comments', function (Blueprint $table): void {
            $table->foreign('post_id')->references('id')->on('posts')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();

            $table->index(['post_id', 'path']);
            $table->index(['post_id', 'controversy']);
            $table->index(['user_id', 'created_at']);
        });
    }

    /**
     * Laravels Standard legt hier die IP im Klartext und den vollen
     * User-Agent ab und liest beides nie wieder. Wir ersetzen es durch den
     * gepfefferten Hash - ohne diesen Schritt schreibt der eigene
     * Session-Handler in eine Spalte, die es nicht gibt, und jede Sitzung
     * bricht mit einem SQL-Fehler ab.
     */
    private function sitzungenNachziehen(): void
    {
        if (! Schema::hasColumn('sessions', 'ip_address')) {
            return;
        }

        Schema::table('sessions', function (Blueprint $table): void {
            $table->dropColumn(['ip_address', 'user_agent']);
            $table->string('ip_hash', 64)->nullable()->after('user_id');
        });

        // Bestehende Sitzungen haben keinen Hash und sollen keinen
        // erfinden - sie laufen ohnehin binnen SESSION_LIFETIME ab.
    }

    /**
     * Erst wenn die Daten drueben sind und nichts mehr auf sie zeigt.
     * Die Eintraege in migrations gehen mit: sie verweisen auf Dateien,
     * die es nicht mehr gibt, und wuerden jedes migrate:status verwirren.
     */
    private function altbestandEntfernen(): void
    {
        Schema::dropIfExists('ratings');
        Schema::dropIfExists('threads');

        DB::table('migrations')->whereIn('migration', [
            '2026_07_31_193420_create_threads_table',
            '2026_07_31_193422_create_ratings_table',
        ])->delete();
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Diese Migration laesst sich nicht zurueckrollen. Der Rueckweg '
            .'ist die Sicherung, die vor dem Deployment gezogen wurde.'
        );
    }
};
