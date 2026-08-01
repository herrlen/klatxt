<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Beitraege bekommen eine sprechende URL.
 *
 * Bisher lief die Beitragsseite ueber /beitrag/{id}. Eine fortlaufende Nummer
 * in der URL sagt nichts ueber den Inhalt, verraet den Bestand der Plattform
 * und laesst sich nicht vorlesen. Ab hier liegt ein Beitrag unter /{slug}.
 *
 * Nullable, weil ein Entwurf noch keinen Slug hat: der Slug entsteht beim
 * Veroeffentlichen und ist danach unveraenderlich. Eine Titelkorrektur aendert
 * die URL nicht - sonst braeche jede bestehende Verlinkung.
 *
 * Die Umwandlung hier steht bewusst als eigener Code und ruft nicht
 * App\Support\Slug auf: eine Migration muss auch dann noch dasselbe tun, wenn
 * die Anwendungsklasse spaeter anders rechnet.
 */
return new class extends Migration
{
    private const MAX_LENGTH = 80;

    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            // 96 statt 80: die Grenze gilt fuer den aus dem Titel gebildeten
            // Teil, das Kollisionssuffix (-2, -3, ...) kommt dahinter.
            $table->string('slug', 96)->nullable()->unique()->after('title');
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }

    /**
     * Bestehende veroeffentlichte Beitraege bekommen ihren Slug nachtraeglich.
     * Entwuerfe bleiben ohne - sie haben noch keine oeffentliche URL.
     */
    private function backfill(): void
    {
        $vergeben = [];

        DB::table('posts')
            ->whereNotNull('published_at')
            ->orderBy('id')
            ->select('id', 'title')
            ->each(function (object $post) use (&$vergeben): void {
                $basis = $this->slugify((string) $post->title);
                $slug = $basis;
                $zaehler = 1;

                while (isset($vergeben[$slug])) {
                    $slug = $basis.'-'.(++$zaehler);
                }

                $vergeben[$slug] = true;

                DB::table('posts')->where('id', $post->id)->update(['slug' => $slug]);
            });
    }

    private function slugify(string $title): string
    {
        $slug = Str::slug($title, '-', 'de', []);

        if (mb_strlen($slug) > self::MAX_LENGTH) {
            $cut = mb_substr($slug, 0, self::MAX_LENGTH);
            $grenze = mb_strrpos($cut, '-');
            $slug = $grenze !== false && $grenze > 0 ? mb_substr($cut, 0, $grenze) : $cut;
        }

        $slug = trim($slug, '-');

        return $slug === '' ? 'these' : $slug;
    }
};
