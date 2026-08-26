<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Models\Comment;
use App\Models\Post;
use App\Validation\ContentRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Eine Antwort schreiben.
 *
 * Die Laengen kommen aus ContentRules: 3 bis 2000 Zeichen, gelesen aus
 * config/klatxt.php. Die Untergrenze war bis zum 5. August 2026 zwei
 * Zeichen und ist bewusst auf drei gesetzt worden - kurze Zustimmung
 * bleibt erlaubt, aber bei zwei Zeichen laesst sich nicht mehr
 * unterscheiden, ob jemand geantwortet oder das Feld gestreift hat.
 */
class StoreCommentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ContentRules::comment(),

            /*
             * Die uebergeordnete Antwort. Fehlt sie, haengt die neue
             * Antwort direkt am Beitrag.
             */
            'parent_id' => ['nullable', 'integer'],

            /*
             * Die Haltung - Pflicht, solange der Umschalter an ist. Ist er
             * aus, wird das Feld abgewiesen statt still verworfen: sonst
             * liesse sich ein abgeschaltetes Merkmal ueber einen
             * nachgebauten Client trotzdem befuellen. Dieselbe Regel wie im
             * Web-CommentRequest.
             */
            'stance' => config('klatxt.features.stance_selector')
                ? ['required', Rule::in([
                    Comment::STANCE_AGREE,
                    Comment::STANCE_DISSENT,
                    Comment::STANCE_QUESTION,
                ])]
                : ['prohibited'],
        ];
    }

    /**
     * Die uebergeordnete Antwort, gegen den Beitrag geprueft.
     *
     * Die Pruefung steht hier und nicht im Controller, damit sie nicht
     * vergessen werden kann: ohne sie liesse sich eine Antwort unter einen
     * fremden Beitrag haengen, indem man eine beliebige parent_id schickt.
     */
    public function parent(Post $post): ?Comment
    {
        $id = $this->input('parent_id');

        if ($id === null || $id === '') {
            return null;
        }

        $parent = Comment::query()
            ->where('post_id', $post->id)
            ->find($id);

        if ($parent === null) {
            throw new NotFoundHttpException;
        }

        return $parent;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.required' => 'die antwort ist noch leer.',
            'body.min' => 'eine antwort braucht mindestens :min zeichen.',
            'body.max' => 'eine antwort darf höchstens :max zeichen haben.',
            'stance.required' => 'wähle zuerst, ob das zustimmung, widerspruch oder eine nachfrage ist.',
            'stance.in' => 'diese haltung gibt es nicht.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['body' => 'Antwort', 'stance' => 'Haltung'];
    }
}
