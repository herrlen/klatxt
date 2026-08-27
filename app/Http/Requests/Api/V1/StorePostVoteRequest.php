<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Models\Vote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Eine Stimme am Beitrag.
 *
 * Nur die Richtung: welcher Beitrag gemeint ist, steht in der Adresse. Das
 * ist der Unterschied zu StoreVoteRequest, wo das bewertete Objekt ueber
 * zwei Felder im Koerper benannt wird.
 */
class StorePostVoteRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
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
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'value.in' => 'diese richtung gibt es nicht.',
        ];
    }
}
