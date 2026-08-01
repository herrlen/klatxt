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

            // Die Haltung nimmt nur an, wer sie auch anzeigt. Ohne diese
            // Pruefung liesse sich ein abgeschaltetes Feature ueber ein
            // nachgebautes Formular trotzdem befuellen.
            'stance' => config('klatxt.features.stance_selector')
                ? ['nullable', Rule::in([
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
            'body.max' => 'eine antwort darf hoechstens :max zeichen haben.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['body' => 'Antwort'];
    }
}
