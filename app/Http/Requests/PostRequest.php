<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Post;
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
    /**
     * Gelten die vollen Regeln?
     *
     * Am veroeffentlichten Beitrag immer, ganz gleich, welcher Knopf
     * ankommt: er ist bereits oeffentlich, einen Entwurf daraus gibt es
     * nicht mehr. Ohne diese Zeile liesse sich ueber ein nachgebautes
     * Formular ein Beitrag auf zwei Zeichen kuerzen und ohne Thema
     * zuruecklassen.
     */
    public function wantsToPublish(): bool
    {
        $post = $this->route('post');

        if ($post instanceof Post && ! $post->isDraft()) {
            return true;
        }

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
            'topic_id.required' => 'wähle ein thema - genau eines.',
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
            'digital_source_type' => 'Entstehung',
        ];
    }
}
