<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Support\ThreadPath;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CommentService
{
    /**
     * Legt einen Kommentar an und vergibt seine Thread-Position.
     *
     * Die Vergabe laeuft in einer Transaktion mit Sperre auf dem Beitrag:
     * zwei gleichzeitige Antworten auf dieselbe Stelle wuerden sonst
     * dieselbe Nummer erhalten.
     */
    public function create(
        Post $post,
        User $author,
        string $body,
        ?Comment $parent = null,
        ?string $stance = null,
    ): Comment {
        if ($parent !== null && $parent->post_id !== $post->id) {
            throw new InvalidArgumentException(
                'Der uebergeordnete Kommentar gehoert zu einem anderen Beitrag.'
            );
        }

        // Die Haltung wird nur uebernommen, wenn der Umschalter aktiv ist.
        // So bleibt ein abgeschaltetes Feature auch ueber die API dicht.
        if (! config('klatxt.features.stance_selector')) {
            $stance = null;
        }

        return DB::transaction(function () use ($post, $author, $body, $parent, $stance): Comment {
            // Serialisiert alle Positionsvergaben innerhalb dieses Beitrags.
            $locked = Post::whereKey($post->id)->lockForUpdate()->firstOrFail();

            $siblings = Comment::query()
                ->where('post_id', $locked->id)
                ->where('parent_id', $parent?->id)
                ->count();

            $path = ThreadPath::append($parent?->path, $siblings + 1);

            $comment = Comment::create([
                'post_id' => $locked->id,
                'parent_id' => $parent?->id,
                'user_id' => $author->id,
                'body' => $body,
                'path' => $path,
                'depth' => ThreadPath::depth($path),
                'stance' => $stance,
                'votes_close_at' => $this->fensterEnde($locked),
            ]);

            $locked->increment('comment_count');
            $locked->forceFill(['last_activity_at' => now()])->save();

            return $comment;
        });
    }

    /**
     * Wann die Bewertung dieser Antwort schliesst.
     *
     * Nie nach dem Beitrag: eine Antwort aus Stunde 47 hat eine Stunde,
     * nicht 48. Sonst liesse sich der Stand eines abgeschlossenen Beitrags
     * ueber seine Kommentare weiter bewegen.
     *
     * Null, wenn der Beitrag kein Fenster hat - das ist der Entwurf, und auf
     * den wird ohnehin nicht geantwortet (pruefeZugehoerigkeit im
     * CommentController).
     */
    private function fensterEnde(Post $post): ?CarbonInterface
    {
        if ($post->votes_close_at === null) {
            return null;
        }

        $eigenes = now()->addHours((int) config('klatxt.voting.window_hours'));

        return $eigenes->lessThan($post->votes_close_at) ? $eigenes : $post->votes_close_at;
    }

    /**
     * Die Position, die eine Antwort bekommen wuerde - fuer die Vorschau
     * im Formular ("Deine Antwort steht dann an 1.1.2.1").
     */
    public function nextPosition(Post $post, ?Comment $parent = null): string
    {
        $siblings = Comment::query()
            ->where('post_id', $post->id)
            ->where('parent_id', $parent?->id)
            ->count();

        return ThreadPath::toPosition(ThreadPath::append($parent?->path, $siblings + 1));
    }

    /**
     * Alle Kommentare eines Beitrags in Baumreihenfolge. Der gepaddete Pfad
     * sorgt dafuer, dass 1.9 vor 1.10 steht.
     *
     * @return Collection<int, Comment>
     */
    public function forPost(Post $post, int $seite = 1): Collection
    {
        $wurzeln = $this->wurzelpfade($post, $seite);

        if ($wurzeln === []) {
            return new Collection;
        }

        return Comment::query()
            ->where('post_id', $post->id)
            ->with('user:id,pseudonym')
            /*
             * Ein Strang besteht aus seinem Wurzelkommentar und allem, was
             * darunter haengt. Der gepaddete Pfad macht daraus eine
             * Praefix-Abfrage: "0001" und alles, was mit "0001." beginnt.
             * Das ist eine Abfrage fuer die ganze Seite, nicht eine je
             * Ebene.
             */
            ->where(function ($query) use ($wurzeln): void {
                foreach ($wurzeln as $pfad) {
                    $query->orWhere('path', $pfad)
                        ->orWhere('path', 'like', $pfad.'.%');
                }
            })
            ->orderBy('path')
            ->get();
    }

    /**
     * Wie viele Seiten der Strang hat. Mindestens eine, auch ohne Antwort.
     *
     * Gezaehlt werden die Wurzelkommentare, nicht alle: eine Seite ist eine
     * Menge vollstaendiger Straenge. Einen Strang zwischen zwei Seiten zu
     * zerschneiden hiesse, eine Antwort ohne die Frage zu zeigen, auf die
     * sie antwortet.
     */
    public function pages(Post $post): int
    {
        $wurzeln = Comment::query()
            ->where('post_id', $post->id)
            ->whereNull('parent_id')
            ->count();

        return max(1, (int) ceil($wurzeln / $this->proSeite()));
    }

    /**
     * Die Pfade der Wurzelkommentare dieser Seite.
     *
     * @return list<string>
     */
    private function wurzelpfade(Post $post, int $seite): array
    {
        $proSeite = $this->proSeite();

        return Comment::query()
            ->where('post_id', $post->id)
            ->whereNull('parent_id')
            ->orderBy('path')
            ->forPage(max(1, $seite), $proSeite)
            ->pluck('path')
            ->all();
    }

    private function proSeite(): int
    {
        return max(1, (int) config('klatxt.comments_per_page'));
    }

    /**
     * Dieselben Kommentare als Baum: nur die obersten Antworten, jede mit
     * ihren Kindern als geladene Beziehung.
     *
     * Die flache Liste aus forPost() genuegt fuer die Darstellung - die
     * Einrueckung liesse sich aus der Tiefe berechnen. Fuer die strukturierten
     * Daten genuegt sie nicht: Googles Foren-Markup erwartet, dass die
     * Verschachtelung der Antworten sich in der Verschachtelung der
     * comment-Elemente wiederfindet. Eine flache Ausgabe behauptete, alle
     * Antworten stuenden gleichrangig am Beitrag.
     *
     * Ohne zusaetzliche Abfrage: der Baum entsteht in PHP aus der bereits
     * geladenen, nach Pfad sortierten Liste.
     *
     * @param  Collection<int, Comment>  $flach
     * @return Collection<int, Comment>
     */
    public function nest(Collection $flach): Collection
    {
        $nachId = $flach->keyBy('id');

        foreach ($flach as $comment) {
            $comment->setRelation('children', new Collection);
        }

        $wurzeln = new Collection;

        foreach ($flach as $comment) {
            $eltern = $comment->parent_id !== null ? $nachId->get($comment->parent_id) : null;

            if ($eltern === null) {
                $wurzeln->push($comment);

                continue;
            }

            $eltern->children->push($comment);
        }

        return $wurzeln;
    }
}
