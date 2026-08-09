<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Comment;
use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Suche ueber Beitraege, Kommentare, Themen und Konten.
 *
 * Ein Weg auf allen Treibern: Teilzeichenkette per LIKE. Das ist die Lehre aus
 * dem ersten Anlauf, der auf MySQL einen Volltextindex nutzte und auf SQLite -
 * also in den Tests - LIKE. Volltext trifft ganze Woerter; im Deutschen heisst
 * das, dass "parken" das Wort "Anwohnerparken" nicht findet. Der Unterschied
 * zwischen Test- und Produktionspfad war genau die Stelle, an der es brach.
 *
 * Was hier bewusst fehlt: eine Rangfolge nach Beliebtheit. Sortiert wird
 * nach Umstrittenheit beziehungsweise Zeit - eine Suche, die nach Zustimmung
 * ordnet, waere dieselbe Beliebtheitslogik, die A1 aus dem Feed heraushaelt.
 */
class SearchService
{
    /**
     * Kuerzere Anfragen werden abgewiesen. Unter drei Zeichen trifft jede
     * Suche fast alles, und MySQL nimmt kurze Woerter im Volltextindex
     * ohnehin nicht auf.
     */
    public const MIN_LENGTH = 3;

    /**
     * @return array{posts: Collection<int, Post>, comments: Collection<int, Comment>,
     *               topics: Collection<int, Topic>, people: Collection<int, User>, total: int}
     */
    public function search(string $begriff, int $perGroup = 20): array
    {
        $begriff = trim($begriff);

        if (mb_strlen($begriff) < self::MIN_LENGTH) {
            return $this->leer();
        }

        $treffer = [
            'posts' => $this->posts($begriff, $perGroup),
            'comments' => $this->comments($begriff, $perGroup),
            'topics' => $this->topics($begriff, $perGroup),
            'people' => $this->people($begriff, $perGroup),
        ];

        return [...$treffer, 'total' => array_sum(array_map(
            static fn (Collection $gruppe): int => $gruppe->count(),
            $treffer,
        ))];
    }

    /** @return Collection<int, Post> */
    private function posts(string $begriff, int $limit): Collection
    {
        return Post::query()
            ->published()
            ->notRemoved()->notWithdrawn()
            ->whereNotNull('slug')
            ->with('topic:id,name,slug')
            ->tap(fn (Builder $q) => $this->matchen($q, $begriff, ['title', 'body']))
            ->orderByDesc('controversy')
            ->limit($limit)
            ->get();
    }

    /**
     * Kommentare bekommen kein eigenes Dokument - der Treffer verweist auf
     * den Thread samt Fragment. Deshalb muss der Beitrag mitgeladen werden.
     *
     * @return Collection<int, Comment>
     */
    private function comments(string $begriff, int $limit): Collection
    {
        return Comment::query()
            ->notRemoved()
            ->with(['post:id,title,slug,published_at', 'user:id,pseudonym'])
            ->whereHas('post', fn (Builder $q) => $q->published()->notRemoved()->notWithdrawn()->whereNotNull('slug'))
            ->tap(fn (Builder $q) => $this->matchen($q, $begriff, ['body']))
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /** @return Collection<int, Topic> */
    private function topics(string $begriff, int $limit): Collection
    {
        // Zehn kuratierte Themen - dafuer braucht es keinen Volltextindex.
        return Topic::query()
            ->whereLike('name', '%'.$begriff.'%')
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    /**
     * Personen.
     *
     * Zurueck kommt das Pseudonym und sonst nichts. Keine Beitragszahl, kein
     * Rang, kein Bild - A3 gilt in der Suche wie ueberall. Eine Trefferliste
     * mit "42 Beitraege" daneben waere eine Bestenliste mit anderem Namen.
     *
     * Auch Konten unterhalb der Indexierungsschwelle stehen hier: noindex ist
     * eine Anweisung an Crawler, keine Sichtbarkeitsregel fuer Menschen.
     *
     * @return Collection<int, User>
     */
    private function people(string $begriff, int $limit): Collection
    {
        return User::query()
            ->select(['id', 'pseudonym'])
            ->whereLike('pseudonym', '%'.$begriff.'%')
            ->orderBy('pseudonym')
            ->limit($limit)
            ->get();
    }

    /**
     * Teilzeichenketten, auf jedem Treiber gleich.
     *
     * Hier stand ein MATCH ... AGAINST auf MySQL und LIKE als Fallback. Das
     * war falsch, und zwar aus einem Grund, der beim Deutschen kein Randfall
     * ist: MySQLs Volltextindex trifft ganze Woerter. Die Suche nach "parken"
     * fand "Anwohnerparken" nicht, "verbot" fand "Verbrennerverbot" nicht -
     * und weil die Tests auf SQLite laufen und dort schon immer LIKE nahmen,
     * hat es keiner gemerkt, bis es in Produktion stand.
     *
     * Zwei Wege durch dieselbe Schnittstelle waren die eigentliche Schwaeche.
     * Jetzt gibt es einen: LIKE mit fuehrendem Platzhalter, ueberall.
     *
     * Der Preis ist ein Tabellendurchlauf ohne Index. Bei diesem Bestand ist
     * das nicht messbar; wenn es das wird, ist der Weg nicht der Rueckbau auf
     * FULLTEXT, sondern eine Loesung, die Komposita zerlegt - dann aber
     * bewusst und mit einem Eintrag in docs/drittdienste.md.
     *
     * @param  Builder<Post|Comment>  $query
     * @param  list<string>  $spalten
     */
    private function matchen(Builder $query, string $begriff, array $spalten): void
    {
        // Die Sonderzeichen von LIKE werden maskiert, sonst waere ein
        // getipptes Prozentzeichen ein Platzhalter ueber den gesamten Bestand.
        $muster = '%'.addcslashes($begriff, '%_\\').'%';

        $query->where(function (Builder $q) use ($spalten, $muster): void {
            foreach ($spalten as $spalte) {
                $q->orWhereLike($spalte, $muster);
            }
        });
    }

    /**
     * @return array{posts: Collection<int, Post>, comments: Collection<int, Comment>,
     *               topics: Collection<int, Topic>, people: Collection<int, User>, total: int}
     */
    private function leer(): array
    {
        return [
            'posts' => new Collection,
            'comments' => new Collection,
            'topics' => new Collection,
            'people' => new Collection,
            'total' => 0,
        ];
    }
}
