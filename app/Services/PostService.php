<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\PingIndexNow;
use App\Models\Post;
use App\Models\PostSlug;
use App\Models\Topic;
use App\Models\User;
use App\Support\Slug;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\CursorPaginator as ConcreteCursorPaginator;
use RuntimeException;

class PostService
{
    /**
     * Legt einen Entwurf an oder aktualisiert ihn. Ein Entwurf darf
     * unvollstaendig sein - ohne Thema und unterhalb der Mindestlaenge.
     */
    public function saveDraft(User $author, string $title, string $body, ?Topic $topic = null, ?Post $draft = null): Post
    {
        if ($draft !== null) {
            $draft->update([
                'title' => $title,
                'body' => $body,
                'topic_id' => $topic?->id,
            ]);

            return $draft;
        }

        return Post::create([
            'user_id' => $author->id,
            'topic_id' => $topic?->id,
            'title' => $title,
            'body' => $body,
            'published_at' => null,
        ]);
    }

    /**
     * Korrigiert einen bereits veroeffentlichten Beitrag.
     *
     * Bewusst nicht derselbe Weg wie saveDraft(): hier gelten die vollen
     * Regeln - ein veroeffentlichter Beitrag faellt nicht auf Entwurfsniveau
     * zurueck, nur weil er bearbeitet wird -, und drei Werte bleiben
     * ausdruecklich unangetastet.
     *
     * Der Slug: nach der Veroeffentlichung unveraenderlich (F3). Eine
     * Titelkorrektur aendert die Adresse nicht, sonst braeche jede geteilte
     * URL - und geteilte URLs sind bei klatxt das einzige Verbreitungsmittel.
     *
     * published_at: der Beitrag ist von damals, nicht von jetzt.
     *
     * Die Stimmen: eine Korrektur setzt keine Bewertung zurueck. Wer das
     * anders will, schreibt einen neuen Beitrag.
     */
    public function updatePublished(Post $post, string $title, string $body, Topic $topic): Post
    {
        $post->fill([
            'title' => $title,
            'body' => $body,
            'topic_id' => $topic->id,
        ]);

        // Nur wenn sich tatsaechlich etwas geaendert hat. Ein Formular, das
        // unveraendert abgeschickt wurde, ist keine Bearbeitung - und ein
        // "bearbeitet" ohne Bearbeitung ist eine falsche Angabe.
        if ($post->isDirty(['title', 'body', 'topic_id'])) {
            $post->forceFill(['edited_at' => now()]);
        }

        $post->save();

        return $post;
    }

    /**
     * Veroeffentlicht einen Beitrag. Die Laengen sind bereits ueber
     * ContentRules validiert; hier faellt nur noch die Themenpflicht auf,
     * die fuer Entwuerfe absichtlich nicht gilt.
     */
    public function publish(Post $post): Post
    {
        if ($post->topic_id === null) {
            throw new RuntimeException('Ein Beitrag braucht genau ein Thema.');
        }

        $jetzt = now();

        // Vor dem Speichern gelesen: danach steht published_at, und die
        // Unterscheidung zwischen "wird gerade oeffentlich" und "war es
        // schon" waere weg. Nur beim Uebergang wird gemeldet - ein zweiter
        // Ping auf dieselbe Adresse ist fuer IndexNow Missbrauch.
        $wirdOeffentlich = $post->published_at === null;

        $post->forceFill([
            // Der Slug entsteht hier und nur hier. Ein Entwurf hat keinen -
            // er hat auch keine oeffentliche Adresse, die man teilen koennte.
            'slug' => $post->slug ?? $this->uniqueSlug($post->title),
            'published_at' => $jetzt,
            'last_activity_at' => $jetzt,

            /*
             * Das Bewertungsfenster. Beim Veroeffentlichen gerechnet und
             * nicht beim Anzeigen: eine spaetere Aenderung der Fensterdauer
             * darf abgeschlossene Staende nicht wieder oeffnen.
             */
            'votes_close_at' => $jetzt->copy()->addHours(
                (int) config('klatxt.voting.window_hours')
            ),
        ])->save();

        /*
         * IndexNow. Nur beim Beitrag, nie beim Kommentar: ein Ping je
         * Antwort waere dieselbe Adresse dutzendfach, und der Dienst wertet
         * das als Missbrauch.
         *
         * In der Queue, damit ein langsamer Dritter das Veroeffentlichen
         * nicht verzoegert. Ohne hinterlegten Schluessel tut der Job nichts -
         * so entsteht in Entwicklung und Tests kein ausgehender Aufruf.
         */
        if ($wirdOeffentlich) {
            PingIndexNow::dispatch($post->canonicalUrl());
        }

        return $post;
    }

    /**
     * Bildet einen freien Slug aus dem Titel.
     *
     * Zwei Faelle fuehren zum selben Suffix: ein bereits vergebener Slug und
     * einer, der mit einer Systemroute kollidiert. Weil Beitraege direkt hinter
     * der Domain liegen, ist der zweite Fall kein Randfall - ein Beitrag mit
     * dem Titel "Impressum oder Irrtum" wuerde sonst das Impressum verdecken.
     *
     * Die Alternative waere, die Veroeffentlichung abzulehnen. Das hiesse:
     * jemand schreibt 200 Zeichen und erfaehrt am Ende, dass sein Titel
     * verboten ist. Ein angehaengtes "-2" kostet niemanden etwas.
     */
    public function uniqueSlug(string $title, ?int $ignorePostId = null): string
    {
        $basis = Slug::fromTitle($title);
        $kandidat = $basis;
        $zaehler = 1;

        while (Slug::isReserved($kandidat) || $this->slugTaken($kandidat, $ignorePostId)) {
            $kandidat = $basis.'-'.(++$zaehler);
        }

        return $kandidat;
    }

    /**
     * Belegt ist ein Slug auch dann, wenn er nur noch in der Historie steht:
     * eine geteilte URL darf nach einer Umbenennung nicht auf einem fremden
     * Beitrag landen.
     */
    private function slugTaken(string $slug, ?int $ignorePostId = null): bool
    {
        $belegt = Post::query()
            ->where('slug', $slug)
            ->when($ignorePostId !== null, fn ($query) => $query->whereKeyNot($ignorePostId))
            ->exists();

        return $belegt || PostSlug::where('slug', $slug)->exists();
    }

    /**
     * Verwandte strittige Thesen unter einem Beitrag.
     *
     * Das ist keine Empfehlung und keine Personalisierung: gezeigt werden
     * Beitraege desselben Themas, sortiert nach Umstrittenheit, fuer alle
     * Leserinnen und Leser identisch. Der Grund ist strukturell - weil
     * Nutzer-URLs nicht klickbar sind, entstehen interne Links ausschliesslich
     * durch die Plattform selbst. Ohne diese Verweise bleibt jeder Thread fuer
     * Crawler verwaist, egal wie gut der Text ist.
     *
     * @return Collection<int, Post>
     */
    public function related(Post $post, int $limit = 5): Collection
    {
        if ($post->topic_id === null) {
            return new Collection;
        }

        return Post::query()
            ->published()
            ->notRemoved()->notWithdrawn()
            ->where('topic_id', $post->topic_id)
            ->whereKeyNot($post->id)
            ->orderByDesc('controversy')
            ->orderByDesc('published_at')
            ->limit($limit)
            ->get();
    }

    public function createPublished(User $author, string $title, string $body, Topic $topic): Post
    {
        return $this->publish($this->saveDraft($author, $title, $body, $topic));
    }

    /**
     * Die Beitragsliste. Eager Loading von Konto und Thema, damit der Feed
     * keine N+1-Abfragen ausloest; die Stimmen stehen denormalisiert am
     * Beitrag und werden nicht aggregiert.
     *
     * TODO(entscheidung): Die Abfrage steht auch in listQuery(), von wo aus
     * feedCursor() sie nimmt. Solange beide getrennt sind, folgt die API
     * einer Filteraenderung hier nicht von selbst. Zusammenzulegen waere
     * verhaltensgleich, faellt aber in den laufenden Web-Feed - deshalb
     * nicht nebenbei, sondern als eigener Schritt.
     */
    public function feed(?string $sort = null, ?Topic $topic = null, int $perPage = 20): LengthAwarePaginator
    {
        $sortierung = $this->resolveSort($sort);

        return Post::query()
            ->published()
            ->notRemoved()->notWithdrawn()
            /*
             * Kein Filter auf das Bewertungsfenster.
             *
             * Bis zum 8. August 2026 nahm "umstritten" abgeschlossene
             * Beitraege aus der Liste. Das war die richtige Regel fuer eine
             * volle Datenbank und die falsche fuer diese: die Liste war
             * meistens leer, und ein Beitrag, der nach 48 Stunden
             * verschwindet, sieht fuer die schreibende Person aus wie ein
             * geloeschter.
             *
             * Beitraege bleiben jetzt stehen. Bei "umstritten" ruecken die
             * abgeschlossenen hinter die offenen - die Sortierung heisst
             * weiterhin nach Reibung, und Reibung, ueber die noch
             * entschieden wird, geht vor.
             */
            ->with(['user:id,pseudonym', 'topic:id,name,slug'])
            ->when($topic !== null, fn ($query) => $query->where('topic_id', $topic->id))
            ->sorted($sortierung)
            ->paginate($perPage);
    }

    /**
     * Dieselbe Liste wie feed(), aber cursorbasiert - fuer die API (A9).
     *
     * Eine eigene Methode und nicht die Umstellung von feed(): das Web
     * blaettert nummeriert, und die Kommentarseiten aus F1 (/{slug}/seite/2)
     * haengen an derselben Bauart. feed() global auf cursorPaginate() zu
     * heben, haette beides mitgerissen - fuer einen Gewinn, den nur die API
     * hat.
     *
     * Der Preis dafuer ist eine doppelte Abfrage: hier ueber listQuery(),
     * in feed() weiterhin inline. Das ist bewusst in Kauf genommen - feed()
     * auf listQuery() zu heben haette den laufenden Web-Feed angefasst, und
     * der sollte in diesem Schritt unberuehrt bleiben. Wer den Filter
     * aendert, muss an beide Stellen; siehe das TODO an feed().
     *
     * Warum Cursor ueberhaupt: bei OFFSET verschieben sich Eintraege
     * zwischen zwei Seiten, sobald sich die Menge aendert - und bei
     * "umstritten" aendert sie sich mit jeder Stimme. Ein Client saehe
     * denselben Beitrag zweimal oder gar nicht.
     *
     * Der Rueckgabetyp ist die konkrete Klasse und nicht das Interface:
     * nur sie kennt getCollection(), und die Aufrufer brauchen das, um die
     * eigene Stimme an jeden Beitrag der Seite zu haengen.
     *
     * @return ConcreteCursorPaginator<int, Post>
     */
    public function feedCursor(?string $sort = null, ?Topic $topic = null, int $perPage = 20): ConcreteCursorPaginator
    {
        $sortierung = $this->resolveSort($sort);

        /*
         * Der Cursor braucht eine eindeutige, stabile Sortierspalte als
         * letztes Kriterium. sorted() endet je nach Wahl auf created_at
         * oder controversy - beide sind nicht eindeutig, und zwei Beitraege
         * mit demselben Wert brechen die Reihenfolge zwischen zwei Seiten.
         * Die id haengt deshalb immer hinten dran.
         */
        return $this->listQuery($topic)
            ->sorted($sortierung)
            ->orderByDesc('id')
            ->cursorPaginate($perPage);
    }

    /**
     * Die gemeinsame Abfrage hinter feed() und feedCursor().
     *
     * Entwuerfe, entfernte und zurueckgezogene Beitraege fallen hier heraus -
     * an einer Stelle, damit die API nicht versehentlich mehr zeigt als das
     * Web.
     *
     * @return Builder<Post>
     */
    private function listQuery(?Topic $topic = null): Builder
    {
        return Post::query()
            ->published()
            ->notRemoved()->notWithdrawn()
            ->with(['user:id,pseudonym', 'topic:id,name,slug'])
            ->when($topic !== null, fn ($query) => $query->where('topic_id', $topic->id));
    }

    /**
     * Das Archiv: Beitraege, deren Stand feststeht.
     *
     * Sortiert nach dem eingefrorenen Umstritten-Wert - nach Abschluss
     * rechnet ihn niemand mehr neu, weil keine Stimme mehr dazukommt. Damit
     * steht hier oben, worueber am meisten gestritten wurde, und das
     * bleibt so.
     *
     * Cursor statt Offset (A9): bei OFFSET verschieben sich Eintraege
     * zwischen zwei Seiten, sobald sich die Menge aendert. Hier aendert sie
     * sich zwar selten, aber die Regel gilt fuer jede Liste - und eine
     * Ausnahme "nur hier" waere die, die man spaeter vergisst.
     *
     * @return CursorPaginator<int, Post>
     */
    public function archive(int $perPage = 20): CursorPaginator
    {
        return Post::query()
            ->published()
            ->notRemoved()->notWithdrawn()
            ->votingClosed()
            ->with(['user:id,pseudonym', 'topic:id,name,slug'])
            ->orderByDesc('controversy')
            ->orderByDesc('id')
            ->cursorPaginate($perPage);
    }

    public function resolveSort(?string $sort): string
    {
        $available = (array) config('klatxt.sorts.available');

        return in_array($sort, $available, true)
            ? $sort
            : (string) config('klatxt.sorts.default');
    }
}
