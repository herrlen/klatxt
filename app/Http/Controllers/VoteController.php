<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use App\Models\Vote;
use App\Services\VoteService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Bewerten ohne zu antworten.
 *
 * Ein Klick auf den Pfeil genügt - man muss nicht erst etwas schreiben, um
 * einer Position zu widersprechen. Die Gegenrichtung wechselt die Stimme,
 * dieselbe Richtung erneut nimmt sie zurück. Pro Person und Objekt bleibt
 * es dabei immer bei genau einer Stimme; darüber wacht ein Unique-Index in
 * der Datenbank, nicht nur dieser Controller.
 *
 * Bewusst als Formular und nicht über JavaScript: ein Klick, der ohne
 * Skript nichts tut, ist kein Knopf.
 */
class VoteController extends Controller
{
    public function __construct(private readonly VoteService $votes) {}

    public function post(Request $request, Post $post): RedirectResponse
    {
        if ($post->isDraft()) {
            throw new NotFoundHttpException;
        }

        return $this->cast($request, $post, route('posts.show', $post));
    }

    public function comment(Request $request, Comment $comment): RedirectResponse
    {
        if ($comment->post->isDraft()) {
            throw new NotFoundHttpException;
        }

        return $this->cast(
            $request,
            $comment,
            route('posts.show', $comment->post).'#k'.$comment->id,
        );
    }

    private function cast(Request $request, Model $votable, string $zurueck): RedirectResponse
    {
        $daten = $request->validate([
            'richtung' => ['required', Rule::in([Vote::AGREE, Vote::DISSENT])],
        ]);

        $ergebnis = $this->votes->cast($request->user(), $votable, $daten['richtung']);

        return redirect($zurueck)->with('status', match ($ergebnis) {
            Vote::AGREE => __('klatxt.vote.agreed'),
            Vote::DISSENT => __('klatxt.vote.dissented'),
            default => __('klatxt.vote.withdrawn'),
        });
    }
}
