<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Models\Comment;
use App\Models\Post;
use App\Models\Vote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Eine Stimme abgeben.
 *
 * Polymorph ueber zwei Felder statt ueber zwei Endpunkte: "votable_type"
 * ist "post" oder "comment", "votable_id" der Schluessel. Die Klassennamen
 * stehen bewusst nicht im Vertrag - "App\Models\Post" waere eine Interna,
 * die bei jeder Umbenennung braeche.
 */
class StoreVoteRequest extends FormRequest
{
    /**
     * Was sich bewerten laesst. Die Woerter sind der Vertrag, die Klassen
     * dahinter sind es nicht.
     */
    private const TYPEN = [
        'post' => Post::class,
        'comment' => Comment::class,
    ];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'votable_type' => ['required', Rule::in(array_keys(self::TYPEN))],
            'votable_id' => ['required', 'integer'],

            /*
             * Die gespeicherten Werte heissen "like" und "dislike"
             * (Migration vom 1. August 2026), sichtbar steht "zustimmung"
             * und "widerspruch". A2 gilt fuer die Oberflaeche, A13 fuer den
             * Code - hier ist Code.
             */
            'value' => ['required', Rule::in(Vote::castable())],
        ];
    }

    /**
     * Das bewertete Objekt, geprueft auf Sichtbarkeit.
     *
     * Ein Entwurf, ein entfernter oder zurueckgezogener Beitrag nimmt keine
     * Stimmen an - der Balken stuende sonst unter einem Text, den niemand
     * mehr lesen kann. Dieselben Pruefungen wie im Web-VoteController.
     */
    public function votable(): Post|Comment
    {
        $klasse = self::TYPEN[$this->string('votable_type')->value()];

        $objekt = $klasse::find($this->integer('votable_id'));

        if ($objekt === null) {
            throw new NotFoundHttpException;
        }

        if ($objekt instanceof Post) {
            if ($objekt->isDraft() || $objekt->isRemoved() || $objekt->isWithdrawn()) {
                throw new NotFoundHttpException;
            }

            return $objekt;
        }

        if ($objekt->post === null
            || $objekt->post->isDraft()
            || $objekt->post->isRemoved()
            || $objekt->isRemoved()) {
            throw new NotFoundHttpException;
        }

        return $objekt;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'votable_type.in' => 'darüber lässt sich nicht abstimmen.',
            'value.in' => 'diese richtung gibt es nicht.',
        ];
    }
}
