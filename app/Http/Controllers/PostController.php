<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\BlockUser;
use App\Http\Requests\PostRequest;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Topic;
use App\Services\CommentService;
use App\Services\PostService;
use App\Services\VoteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Duenn gehalten: die Beitrags-, Kommentar- und Bewertungslogik liegt in
 * den Services, damit die spaetere iOS-API dieselben Wege nutzt.
 */
class PostController extends Controller
{
    public function __construct(
        private readonly PostService $posts,
        private readonly CommentService $comments,
        private readonly VoteService $votes,
        private readonly BlockUser $blocks,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        $sort = $this->posts->resolveSort($request->query('sort'));

        /*
         * Der Themenwaehler schickt sein Formular hierher - ein <select>
         * kann ohne JavaScript keine Adresse bilden. Die Adresse eines
         * Themas ist aber /thema/{slug}, und dieselbe Liste zusaetzlich
         * unter /?thema= auszuliefern waere eine Dublette (F6). Also ein
         * 302 auf die kanonische Adresse, mit der gewaehlten Sortierung im
         * Gepaeck.
         *
         * Ein unbekannter Slug faellt still auf die volle Liste zurueck -
         * dieselbe Nachsicht wie bei einem Tippfehler in ?sort=. Eine
         * Fehlerseite fuer einen Parameter, den niemand von Hand tippt,
         * hilft niemandem.
         */
        $thema = $request->query('thema');

        if (is_string($thema) && $thema !== '') {
            $topic = Topic::firstWhere('slug', $thema);

            if ($topic !== null) {
                return redirect()->route('topics.show', array_filter([
                    'topic' => $topic,
                    // Nur mitschicken, was vom Ausgangszustand abweicht.
                    'sort' => $sort === config('klatxt.sorts.default') ? null : $sort,
                ]));
            }
        }

        /*
         * Kein Rueckfall aufs Archiv mehr: seit dem 8. August 2026 fallen
         * abgeschlossene Beitraege nicht mehr aus der Liste, also kann sie
         * nicht mehr leer sein, solange es Beitraege gibt.
         */
        return view('posts.index', [
            'posts' => $this->posts->feed($sort)->withQueryString(),
            'sort' => $sort,
            'themen' => Topic::orderBy('name')->get(['id', 'name', 'slug']),
        ]);
    }

    /**
     * Das Archiv: Beitraege, deren Stand feststeht.
     *
     * Indexierbar und mit eigener Adresse - das sind die fertigen
     * Ergebnisse, und genau die werden zitiert (F7). Cursor statt Offset
     * (A9).
     */
    public function archive(): View
    {
        return view('posts.archive', [
            'posts' => $this->posts->archive(),
        ]);
    }

    public function show(Request $request, Post $post, ?int $seite = null): View|RedirectResponse
    {
        // Entwuerfe sieht nur ihr eigenes Konto.
        if ($post->isDraft() && $request->user()?->id !== $post->user_id) {
            throw new NotFoundHttpException;
        }

        // Die Anfrage kam ueber einen frueher vergebenen Slug. Ein Canonical
        // im Kopf der Seite waere hier zu wenig: eine geteilte URL soll nicht
        // nur als Dublette markiert, sondern zusammengefuehrt werden.
        $angefragt = $request->route()?->originalParameter('post');

        if ($angefragt !== null && $post->slug !== null && $angefragt !== $post->slug) {
            return redirect($post->canonicalUrl(), 301);
        }

        /*
         * Seite 1 hat genau eine Adresse, naemlich die ohne Zusatz.
         * /seite/1 waere eine zweite Adresse fuer denselben Inhalt - und bei
         * einer Plattform, deren Verbreitung an geteilten URLs haengt, ist
         * eine Dublette teurer als eine Weiterleitung.
         */
        if ($seite === 1) {
            return redirect($post->canonicalUrl(), 301);
        }

        $seiten = $this->comments->pages($post);
        $seite ??= 1;

        // Eine Seite hinter der letzten hat nie existiert. 404 und nicht die
        // letzte Seite ausliefern: sonst entstehen beliebig viele Adressen
        // mit demselben Inhalt.
        if ($seite > $seiten) {
            throw new NotFoundHttpException;
        }

        $comments = $this->comments->forPost($post, $seite);

        // Die eigenen Stimmen in zwei Abfragen statt in einer pro
        // Kommentar - sonst kostet das Einfaerben der Pfeile mehr als das
        // Laden des Threads.
        return view('posts.show', [
            'post' => $post->load(['user:id,pseudonym', 'topic:id,name,slug']),

            // Als Baum, nicht als flache Liste: die Verschachtelung der
            // Antworten muss sich im Markup wiederfinden, sonst behaupten die
            // strukturierten Daten, alle Antworten stuenden gleichrangig am
            // Beitrag.
            'comments' => $this->comments->nest($comments),

            // Fuer die Blaetterleiste und das Canonical der Seite.
            'seite' => $seite,
            'seiten' => $seiten,

            // Verwandte Thesen sind bei klatxt keine Empfehlung, sondern die
            // interne Verlinkung selbst: weil Nutzer-URLs nicht klickbar sind,
            // entstehen Links zwischen Seiten ausschliesslich hier und auf den
            // Themenseiten.
            'verwandte' => $this->posts->related($post),

            'eigeneBeitragsstimme' => $this->votes
                ->valuesFor($request->user(), Post::class, [$post->id])[$post->id] ?? null,
            'eigeneStimmen' => $this->votes
                ->valuesFor($request->user(), Comment::class, $comments->pluck('id')->all()),

            /*
             * Die Konten, die dieses Konto blockiert hat (A3). Eine Abfrage
             * fuer den ganzen Thread statt einer je Antwort.
             *
             * Sie wirkt nur auf die Anzeige: die Zaehler am Beitrag und an
             * jedem Kommentar bleiben, wie sie sind. Wer blockiert, sieht
             * weniger Text - nie andere Zahlen.
             */
            'blockiert' => $this->blocks->blockedIds($request->user()),
        ]);
    }

    /**
     * Die alte Beitragsadresse /beitrag/{id}.
     *
     * Bleibt dauerhaft bestehen. Bei einer Plattform ohne klickbare Links ist
     * eine kopierte URL das einzige Verbreitungsmittel, das es gibt - eine
     * davon ins Leere laufen zu lassen, kostet mehr als diese Methode.
     */
    public function legacy(Post $post): RedirectResponse
    {
        // Ein Entwurf hatte nie eine oeffentliche Adresse, auf die man
        // weiterleiten koennte.
        abort_if($post->slug === null, 404);

        return redirect($post->canonicalUrl(), 301);
    }

    public function create(): View
    {
        return view('posts.form', [
            'post' => null,
            'topics' => Topic::orderBy('name')->get(),
        ]);
    }

    /**
     * Dasselbe Formular fuer den Entwurf und fuer die Korrektur eines
     * veroeffentlichten Beitrags. Was sich unterscheidet - Ueberschrift,
     * Knoepfe, Rueckweg -, entscheidet die Vorlage am Zustand des Beitrags.
     */
    public function edit(Post $post): View
    {
        $this->authorize('update', $post);

        return view('posts.form', [
            'post' => $post,
            'topics' => Topic::orderBy('name')->get(),
        ]);
    }

    public function store(PostRequest $request): RedirectResponse
    {
        return $this->save($request, null);
    }

    public function update(PostRequest $request, Post $post): RedirectResponse
    {
        $this->authorize('update', $post);

        return $this->save($request, $post);
    }

    /**
     * Speichern und Veroeffentlichen laufen durch denselben Weg, damit ein
     * Entwurf beim Veroeffentlichen nicht doppelt angelegt wird.
     */
    private function save(PostRequest $request, ?Post $draft): RedirectResponse
    {
        $topic = $request->filled('topic_id')
            ? Topic::find($request->integer('topic_id'))
            : null;

        /*
         * Ein bereits veroeffentlichter Beitrag wird korrigiert, nicht neu
         * veroeffentlicht. Der eigene Weg ist noetig, weil publish() sonst
         * published_at auf jetzt setzen wuerde - der Beitrag waere nach jeder
         * Tippfehlerkorrektur wieder von heute.
         *
         * Das Thema ist hier nie null: fuer einen veroeffentlichten Beitrag
         * verlangt PostRequest immer die vollen Regeln.
         */
        if ($draft !== null && ! $draft->isDraft() && $topic !== null) {
            $post = $this->posts->updatePublished(
                $draft,
                (string) $request->input('title', ''),
                (string) $request->input('body', ''),
                $topic,
                $request->input('digital_source_type'),
            );

            return redirect()
                ->route('posts.show', $post)
                ->with('status', __('klatxt.post.saved'));
        }

        $post = $this->posts->saveDraft(
            $request->user(),
            (string) $request->input('title', ''),
            (string) $request->input('body', ''),
            $topic,
            $draft,
            $request->input('digital_source_type'),
        );

        if (! $request->wantsToPublish()) {
            return redirect()
                ->route('posts.edit', $post)
                ->with('status', 'entwurf gespeichert.');
        }

        $this->posts->publish($post);

        return redirect()
            ->route('posts.show', $post)
            ->with('status', 'veröffentlicht.');
    }

    /**
     * Loescht einen eigenen Beitrag - so weit, wie er einem allein gehoert.
     *
     * Ohne Antworten verschwindet die Zeile. Mit Antworten bleibt der
     * Strang stehen und nur der eigene Text geht: die Antworten darunter
     * gehoeren anderen, und ein Beitrag, der sie mitnaehme, loeschte
     * fremde Texte.
     *
     * Der Slug bleibt in beiden Faellen vergeben (post_slugs) - eine
     * geteilte Adresse darf nach einer Loeschung nicht auf einem fremden
     * Beitrag landen.
     */
    public function destroy(Post $post): RedirectResponse
    {
        $this->authorize('delete', $post);

        if ($post->isDraft() || $post->comment_count === 0) {
            $entwurf = $post->isDraft();
            $post->delete();

            return redirect()
                ->route('account.show', ['reiter' => $entwurf ? 'entwuerfe' : 'beitraege'])
                ->with('status', __($entwurf ? 'klatxt.post.draft_deleted' : 'klatxt.post.deleted'));
        }

        $post->forceFill(['withdrawn_at' => now()])->save();

        return redirect()
            ->route('posts.show', $post)
            ->with('status', __('klatxt.post.withdrawn'));
    }
}
