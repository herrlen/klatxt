<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\BlockUser;
use App\Http\Requests\CommentRequest;
use App\Models\Comment;
use App\Models\Post;
use App\Services\CommentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class CommentController extends Controller
{
    public function __construct(
        private readonly CommentService $comments,
        private readonly BlockUser $blocks,
    ) {}

    /**
     * Antworten bekommt eine eigene Seite statt eines Formulars unter dem
     * Kommentar. Auf 320px ist ein aufgeklapptes Textfeld in Ebene 5 kaum
     * noch bedienbar, und die eigene Seite kann zeigen, worauf geantwortet
     * wird und an welcher Position die Antwort landet.
     */
    public function create(Request $request, Post $post, ?Comment $parent = null): View
    {
        $this->pruefeZugehoerigkeit($post, $parent);
        $this->pruefeBlockade($request, $post);

        return view('comments.form', [
            'post' => $post,
            'parent' => $parent?->load('user:id,pseudonym'),
            'position' => $this->comments->nextPosition($post, $parent),
        ]);
    }

    public function store(CommentRequest $request, Post $post, ?Comment $parent = null): RedirectResponse
    {
        $this->pruefeZugehoerigkeit($post, $parent);
        $this->pruefeBlockade($request, $post);

        $comment = $this->comments->create(
            $post,
            $request->user(),
            (string) $request->input('body'),
            $parent,
            $request->input('stance'),
        );

        // Sprungmarke auf den eigenen Kommentar: nach dem Absenden soll man
        // dort stehen, wo die Antwort gelandet ist, nicht am Seitenanfang.
        return redirect()
            ->route('posts.show', $post)
            ->withFragment('k'.$comment->id)
            ->with('status', 'antwort steht an '.$comment->position.'.');
    }

    /**
     * Ein Entwurf nimmt keine Antworten an, und ein Elternkommentar aus
     * einem fremden Beitrag ergaebe eine Position, die es nicht gibt.
     *
     * Entfernte Inhalte ebenfalls nicht: auf einen Text zu antworten, der
     * nicht mehr dasteht, ergibt eine Antwort ins Leere - und an einem
     * entfernten Beitrag haengt der ganze Strang.
     */
    private function pruefeZugehoerigkeit(Post $post, ?Comment $parent): void
    {
        if ($post->isDraft() || $post->isRemoved()) {
            throw new NotFoundHttpException;
        }

        if ($parent !== null && ($parent->post_id !== $post->id || $parent->isRemoved())) {
            throw new NotFoundHttpException;
        }
    }

    /**
     * Wer blockiert wurde, antwortet nicht mehr auf die Beitraege der
     * blockierenden Person (A3).
     *
     * Ohne diese Sperre waere das Blockieren halb: man saehe die Person
     * nicht mehr, sie schriebe aber weiter unter die eigenen Beitraege.
     *
     * 403 und nicht 404: der Beitrag ist oeffentlich und weiterhin zu
     * lesen - nur das Antworten ist zu. Ein 404 waere die falsche Auskunft.
     */
    private function pruefeBlockade(Request $request, Post $post): void
    {
        if (! $this->blocks->mayReplyTo($request->user(), $post->user)) {
            abort(403, __('klatxt.blocked.blocked_you'));
        }
    }
}
