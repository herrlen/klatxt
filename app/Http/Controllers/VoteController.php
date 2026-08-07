<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use App\Models\Vote;
use App\Services\VoteService;
use App\Support\Contest;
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
        // Ein entfernter Beitrag nimmt keine Stimmen mehr an: der Balken
        // stuende sonst unter einem Text, den niemand mehr lesen kann.
        if ($post->isDraft() || $post->isRemoved()) {
            throw new NotFoundHttpException;
        }

        return $this->cast($request, $post, route('posts.show', $post));
    }

    public function comment(Request $request, Comment $comment): RedirectResponse
    {
        if ($comment->post->isDraft() || $comment->post->isRemoved() || $comment->isRemoved()) {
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
            'richtung' => ['required', Rule::in(Vote::castable())],
        ]);

        $ergebnis = $this->votes->cast($request->user(), $votable, $daten['richtung']);

        $meldung = match ($ergebnis) {
            Vote::LIKE => __('klatxt.vote.liked'),
            Vote::DISLIKE => __('klatxt.vote.disliked'),
            default => __('klatxt.vote.withdrawn'),
        };

        /*
         * Der neue Stand als Satz - derselbe, der unter dem Balken steht.
         *
         * Sichtbar meldet sich die Bewertung nicht mehr: es aendern sich der
         * Balken, die Zahl am Pfeil und die Prozentzeile. Wer den Balken
         * nicht sieht, braucht die Aenderung trotzdem, und zwar als
         * dieselbe Zahl - deshalb kommt sie aus Contest::statement und nicht
         * aus einer zweiten Formulierung.
         *
         * Die Einordnung steht dahinter, genau wie am Balken: sichtbar ist
         * sie dort ausgeblendet, angesagt wird sie trotzdem. Diese Meldung
         * ist ohnehin nur fuer die Sprachausgabe - hier kostet die laengere
         * Fassung keine Zeile Platz.
         *
         * refresh(), weil VoteService die Zaehler frisch ausgezaehlt in die
         * Zeile geschrieben hat - das Modell in der Hand ist danach alt.
         */
        $votable->refresh();

        $agree = (int) $votable->getAttribute('agree_count');
        $dissent = (int) $votable->getAttribute('dissent_count');

        $stand = Contest::statement($agree, $dissent);

        if ($stand !== null) {
            $stand .= ' - '.Contest::label($agree, $dissent);
        }

        return redirect($zurueck)->with('vote_status', trim($meldung.' '.$stand));
    }
}
