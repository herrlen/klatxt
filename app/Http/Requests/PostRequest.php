<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Validation\ContentRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ein Formular, zwei Regelsaetze.
 *
 * Der Knopf entscheidet, welcher gilt: "entwurf" speichert auch
 * Halbfertiges, "veroeffentlichen" verlangt Titel, Thema und die vollen
 * 200 Zeichen. Zwei getrennte Endpunkte waeren sauberer im Routing und
 * schlechter im Formular - der Text darf beim Wechsel nicht verloren gehen.
 */
class PostRequest extends FormRequest
{
    public function wantsToPublish(): bool
    {
        return $this->input('absicht') === 'veroeffentlichen';
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'absicht' => ['required', Rule::in(['entwurf', 'veroeffentlichen'])],

            'title' => $this->wantsToPublish()
                ? ContentRules::title()
                : ContentRules::draftTitle(),

            'body' => $this->wantsToPublish()
                ? ContentRules::post()
                : ContentRules::draftPost(),

            // Genau ein Thema, und nur eines aus der kuratierten Liste.
            // Rule::exists statt einer Pruefung im Controller: ein Thema,
            // das es nicht gibt, soll gar nicht erst ankommen.
            'topic_id' => [
                $this->wantsToPublish() ? 'required' : 'nullable',
                Rule::exists('topics', 'id'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'topic_id.required' => 'waehle ein thema - genau eines.',
            'title.required' => 'ohne titel geht es nicht.',
            'title.min' => 'der titel braucht mindestens :min zeichen.',
            'body.required' => 'der beitrag ist noch leer.',
            'body.min' => 'ein beitrag braucht mindestens :min zeichen.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'Titel',
            'body' => 'Beitrag',
            'topic_id' => 'Thema',
        ];
    }
}
