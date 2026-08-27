<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Validation\ContentRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Einen veroeffentlichten Beitrag korrigieren.
 *
 * Die vollen Regeln, ohne Entwurfsnachlass: ein veroeffentlichter Beitrag
 * faellt nicht auf Entwurfsniveau zurueck, nur weil er bearbeitet wird
 * (PostService::updatePublished).
 *
 * Der Slug bleibt, wie er ist - er steht deshalb nicht in dieser Liste.
 * Nach der Veroeffentlichung ist er unveraenderlich (F3): eine
 * Titelkorrektur aendert die Adresse nicht, sonst braeche jede geteilte
 * URL. Und geteilte URLs sind bei klatxt das einzige Verbreitungsmittel,
 * weil Nutzerlinks nicht klickbar sind.
 */
class UpdatePostRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ContentRules::title(),
            'body' => ContentRules::post(),
            'topic' => ['required', 'string', Rule::exists('topics', 'slug')],

            /*
             * "sometimes": ein PATCH korrigiert, er ersetzt nicht. Wer das
             * Feld weglaesst, laesst die bestehende Angabe stehen; wer es
             * mit null schickt, nimmt sie zurueck. Ohne diese
             * Unterscheidung waere jede Titelkorrektur zugleich ein
             * stilles Zuruecknehmen der Auskunft.
             */
            'digital_source_type' => [
                'sometimes',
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
            'title.min' => 'der titel braucht mindestens :min zeichen.',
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
