<?php

declare(strict_types=1);

namespace App\Http\Controllers;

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
    ) {}

    public function index(Request $request): View
    {
        $sort = $this->posts->resolveSort($request->query('sort'));

        return view('posts.index', [
            'posts' => $this->posts->feed($sort)->withQueryString(),
            'sort' => $sort,
        ]);
    }

    public function show(Request $request, Post $post): View|RedirectResponse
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

        $comments = $this->comments->forPost($post);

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

            // Verwandte Thesen sind bei klatxt keine Empfehlung, sondern die
            // interne Verlinkung selbst: weil Nutzer-URLs nicht klickbar sind,
            // entstehen Links zwischen Seiten ausschliesslich hier und auf den
            // Themenseiten.
            'verwandte' => $this->posts->related($post),

            'eigeneBeitragsstimme' => $this->votes
                ->valuesFor($request->user(), Post::class, [$post->id])[$post->id] ?? null,
            'eigeneStimmen' => $this->votes
                ->valuesFor($request->user(), Comment::class, $comments->pluck('id')->all()),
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

    public function destroy(Post $post): RedirectResponse
    {
        $this->authorize('delete', $post);

        $post->delete();

        return redirect()
            ->route('account.show', ['reiter' => 'entwuerfe'])
            ->with('status', 'entwurf gelöscht.');
    }
}
