<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAuthor;
use App\Models\Concerns\HasVotingWindow;
use Carbon\CarbonInterface;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Die Zeitspalten ausdruecklich als Carbon deklariert.
 *
 * casts() setzt das zur Laufzeit, die statische Analyse sieht die Methode
 * aber nicht und haelt die Werte fuer Strings - lastContentChangeAt() stand
 * deshalb als Fehlalarm in phpstan-baseline.neon. Drei Zeilen PHPDoc sind
 * ehrlicher als ein Baseline-Eintrag, der einen Fehlalarm konserviert.
 *
 * @property ?CarbonInterface $published_at
 * @property ?CarbonInterface $edited_at
 * @property ?CarbonInterface $last_activity_at
 * @property ?CarbonInterface $removed_at
 * @property ?CarbonInterface $withdrawn_at
 * @property ?CarbonInterface $votes_close_at
 * @property ?int $removed_by
 */
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasAuthor, HasFactory, HasVotingWindow;

    protected $fillable = ['user_id', 'topic_id', 'title', 'slug', 'body', 'digital_source_type', 'published_at'];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'edited_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'removed_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'votes_close_at' => 'datetime',
            'controversy' => 'float',
        ];
    }

    /**
     * Beitraege werden ueber ihren Slug adressiert, nicht ueber die ID.
     *
     * Entwuerfe haben keinen Slug und damit keine oeffentliche Adresse - die
     * Entwurfsrouten binden deshalb ausdruecklich ueber {post:id}.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Faellt die Aufloesung auf die Slug-Historie zurueck.
     *
     * Damit landet eine alte, bereits geteilte URL nicht im 404, sondern beim
     * Beitrag - der Controller schickt sie von dort per 301 auf die aktuelle
     * Adresse weiter.
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $post = parent::resolveRouteBinding($value, $field);

        if ($post !== null) {
            return $post;
        }

        return PostSlug::where('slug', $value)->first()?->post;
    }

    /** @return BelongsTo<Topic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function votes(): MorphMany
    {
        return $this->morphMany(Vote::class, 'votable');
    }

    /** Frueher vergebene Slugs. Liefern dauerhaft 301 auf die aktuelle URL. */
    public function slugHistory(): HasMany
    {
        return $this->hasMany(PostSlug::class);
    }

    public function isDraft(): bool
    {
        return $this->published_at === null;
    }

    /**
     * Von der Moderation entfernt.
     *
     * Der Datensatz bleibt, der Text verschwindet aus der Ansicht: mit dem
     * Beitrag verschwaende der ganze Strang, und die Antworten darunter
     * gehoeren anderen.
     */
    public function isRemoved(): bool
    {
        return $this->removed_at !== null;
    }

    /**
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    public function scopeNotRemoved(Builder $query): Builder
    {
        return $query->whereNull('removed_at');
    }

    /**
     * Vom schreibenden Konto zurueckgezogen.
     *
     * Getrennt von isRemoved(): das eine ist eine Moderationsmassnahme mit
     * Begruendungspflicht, das andere die eigene Entscheidung. Sichtbar ist
     * das Ergebnis dasselbe, der Hinweis an der Stelle nicht.
     */
    public function isWithdrawn(): bool
    {
        return $this->withdrawn_at !== null;
    }

    /**
     * Ist der Wortlaut dieses Beitrags oeffentlich zu lesen?
     *
     * Drei Faelle, in denen er es nicht ist: der Entwurf war nie
     * oeffentlich, der entfernte wurde von der Moderation genommen, und der
     * zurueckgezogene vom Konto selbst. In allen dreien steht an seiner
     * Stelle eine Notiz.
     *
     * Die Frage steht hier und nicht in den Aufrufern, weil sie an mehreren
     * Stellen gebraucht wird und an jeder gleich beantwortet werden muss.
     * Sie stellt sich ueberall dort, wo Text ausserhalb der Beitragsansicht
     * gezeigt wird - im Meldeformular etwa, das den gemeldeten Auszug
     * wiederholt.
     */
    public function isPubliclyReadable(): bool
    {
        return ! $this->isDraft() && ! $this->isRemoved() && ! $this->isWithdrawn();
    }

    /**
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    public function scopeNotWithdrawn(Builder $query): Builder
    {
        return $query->whereNull('withdrawn_at');
    }

    /**
     * Die kanonische Adresse des Beitrags - absolut, ohne Parameter.
     *
     * Es gibt genau eine gueltige Form: kleingeschrieben, ohne abschliessenden
     * Schraegstrich, ohne www. Jede andere wird per 301 hierher gefuehrt,
     * nicht per Canonical geduldet.
     */
    public function canonicalUrl(): string
    {
        return $this->slug === null
            ? url('/')
            : url('/'.$this->slug);
    }

    /**
     * Die Adresse einer Kommentarseite.
     *
     * Seite 1 hat keine eigene: sie ist der Beitrag selbst. Eine zweite
     * Adresse fuer denselben Inhalt waere eine Dublette, und /seite/1
     * leitet deshalb dauerhaft hierher weiter.
     */
    public function pageUrl(int $seite): string
    {
        return $seite <= 1
            ? $this->canonicalUrl()
            : $this->canonicalUrl().'/seite/'.$seite;
    }

    /**
     * Darf der Beitrag in den Index?
     *
     * Seit dem 23. August 2026 jeder veroeffentlichte - auch der ohne eine
     * einzige Antwort. Die Schwelle dafuer steht weiter in
     * config/seo.php ('index.min_comments_for_post'), jetzt auf null; die
     * Abwaegung, die dahinter steht, ebenfalls dort.
     *
     * Was hier entscheidet, ist damit nur noch der Zustand des Beitrags:
     * ein Entwurf, ein zurueckgezogener und ein entfernter gehoeren nicht
     * in den Index, ein veroeffentlichter schon.
     */
    public function isIndexable(): bool
    {
        // Ein entfernter Beitrag bleibt erreichbar, damit der Strang
        // nachvollziehbar bleibt - in den Index gehoert die Seite dann
        // aber nicht mehr.
        if ($this->isDraft() || $this->isRemoved() || $this->isWithdrawn() || $this->slug === null) {
            return false;
        }

        return $this->comment_count >= (int) config('seo.index.min_comments_for_post', 0);
    }

    /**
     * Zeitpunkt der letzten inhaltlichen Aenderung - fuer lastmod in der
     * Sitemap und dateModified im Markup.
     *
     * Bewertungen zaehlen hier bewusst nicht mit. Wuerde jede Stimme das Datum
     * hochsetzen, flatterte das Feld staendig, ohne dass sich ein Wort geaendert
     * haette - und Suchmaschinen ignorieren ein lastmod, das sie als
     * unglaubwuerdig einstufen.
     *
     * Eine Korrektur am Beitrag selbst zaehlt dagegen mit: sie ist die
     * inhaltliche Aenderung, um die es hier geht. Genommen wird der spaetere
     * der beiden Zeitpunkte - eine Antwort von gestern macht eine Korrektur
     * von heute nicht ungeschehen und umgekehrt.
     */
    public function lastContentChangeAt(): ?CarbonInterface
    {
        $letzte = $this->last_activity_at ?? $this->published_at;

        if ($this->edited_at === null) {
            return $letzte;
        }

        return $letzte === null || $this->edited_at->greaterThan($letzte)
            ? $this->edited_at
            : $letzte;
    }

    /** Nur veroeffentlichte Beitraege - Entwuerfe sieht nur ihr Konto. */
    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at');
    }

    public function scopeDrafts(Builder $query): Builder
    {
        return $query->whereNull('published_at');
    }

    /**
     * Die Sortierungen der Beitragsliste.
     *
     * Welche davon angeboten werden, steht in config/klatxt.php. "umstritten"
     * ist der Ausgangszustand und faengt hier auch jeden unbekannten Wert ab -
     * ein Tippfehler im Parameter landet auf dem Kernversprechen, nicht auf
     * einer beliebigen Liste.
     *
     * "like" und "dislike" sortieren nach absoluter Menge, nicht nach Anteil:
     * ein Beitrag mit 80 zu 20 hat mehr Zustimmung erfahren als einer mit
     * 3 zu 0, auch wenn der zweite anteilig besser dasteht. Der Anteil steht
     * ohnehin am Widerspruchsbalken.
     *
     * "neu" und "alt" sind seit dem 4. August 2026 wieder da - als Option,
     * nie als Standard. Der Einwand gegen sie gilt unveraendert: eine Liste
     * nach Eingangsdatum sagt nichts darueber, worueber gestritten wird, und
     * sie ist der einzige Weg, auf dem ein Beitrag ohne jede Reaktion nach
     * oben kommt. Sie traegt deshalb nur, was jemand ausdruecklich waehlt.
     *
     * Beide rechnen mit published_at und nicht mit created_at: massgeblich
     * ist, wann ein Beitrag oeffentlich wurde, nicht wann sein Entwurf
     * angelegt wurde. Ein Entwurf, der drei Wochen liegt, ist am Tag der
     * Veroeffentlichung neu und nicht drei Wochen alt.
     */
    public function scopeSorted(Builder $query, string $sort): Builder
    {
        return match ($sort) {
            'neu' => $query->orderByDesc('published_at')->orderByDesc('id'),
            'alt' => $query->orderBy('published_at')->orderBy('id'),
            'like' => $query->orderByDesc('agree_count')->orderByDesc('created_at'),
            'dislike' => $query->orderByDesc('dissent_count')->orderByDesc('created_at'),
            'aktiv' => $query->orderByDesc('last_activity_at')->orderByDesc('created_at'),
            /*
             * Umstritten: offene zuerst, abgeschlossene dahinter.
             *
             * Nur hier. Bei "neu" oder "alt" waere dieselbe Vorsortierung
             * ein Bruch der Chronologie - wer nach Datum sortiert, will das
             * Datum sehen und nicht den Bewertungsstand.
             */
            default => $query
                ->orderByRaw('CASE WHEN votes_close_at IS NULL OR votes_close_at < ? THEN 1 ELSE 0 END', [Carbon::now()])
                ->orderByDesc('controversy')
                ->orderByDesc('created_at'),
        };
    }
}
