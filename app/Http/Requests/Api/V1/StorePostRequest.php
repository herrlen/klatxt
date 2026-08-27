<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Validation\ContentRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Einen Beitrag anlegen - als Entwurf oder gleich veroeffentlicht.
 *
 * Die Grenzen kommen aus ContentRules und damit aus config/klatxt.php:
 * dieselben Zahlen wie im Web, in DB, Server und jedem Client (E4). Wer
 * sie hier abschreibt, hat eine zweite Wahrheit erzeugt.
 */
class StorePostRequest extends FormRequest
{
    /**
     * Ein Entwurf darf unvollstaendig sein, ein veroeffentlichter Beitrag
     * nicht. Dieselbe Unterscheidung wie im Web-PostRequest, nur ueber ein
     * JSON-Feld statt ueber einen Formularknopf.
     */
    public function wantsToPublish(): bool
    {
        return $this->input('status', 'published') === 'published';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::in(['draft', 'published'])],

            'title' => $this->wantsToPublish()
                ? ContentRules::title()
                : ContentRules::draftTitle(),

            'body' => $this->wantsToPublish()
                ? ContentRules::post()
                : ContentRules::draftPost(),

            /*
             * Genau ein Thema, und nur eines aus der kuratierten Liste.
             * Adressiert ueber den Slug und nicht ueber die id: die id ist
             * eine Interna der Datenbank und steht in keiner API-Antwort,
             * also kann ein Client sie auch nicht schicken.
             */
            'topic' => [
                $this->wantsToPublish() ? 'required' : 'nullable',
                'string',
                Rule::exists('topics', 'slug'),
            ],

            /*
             * Die Selbstauskunft zur Entstehung des Textes.
             *
             * Freiwillig, und ein leeres Feld ist eine gueltige Antwort: es
             * heisst "nicht gesagt". Die Werte kommen aus config/klatxt.php,
             * damit Web, API und Datenbank dieselbe Liste kennen (E4).
             */
            'digital_source_type' => [
                'nullable',
                Rule::in((array) config('klatxt.digital_source.available')),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'topic.required' => 'wähle ein thema - genau eines.',
            'topic.exists' => 'dieses thema gibt es nicht.',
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
            'topic' => 'Thema',
            'digital_source_type' => 'Entstehung',
        ];
    }
}
