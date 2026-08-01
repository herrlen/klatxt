<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Comment;
use App\Validation\ContentRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CommentRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'body' => ContentRules::comment(),

            // Pflicht, solange der Umschalter an ist: wer antwortet, legt
            // sich zuerst fest. Ist er aus, wird das Feld abgewiesen statt
            // still verworfen - sonst liesse sich ein abgeschaltetes
            // Merkmal ueber ein nachgebautes Formular trotzdem befuellen.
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
