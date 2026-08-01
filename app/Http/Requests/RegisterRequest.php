<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Validation\AccountRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class RegisterRequest extends FormRequest
{
    /**
     * Pseudonyme werden kleingeschrieben gespeichert. Ohne das waeren
     * "seitenblick" und "Seitenblick" auf MySQL dasselbe Konto und auf
     * SQLite zwei verschiedene - ein Unterschied, den man erst in
     * Produktion bemerkt.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'pseudonym' => Str::lower(trim((string) $this->input('pseudonym'))),
            'email' => Str::lower(trim((string) $this->input('email'))),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            'pseudonym' => AccountRules::pseudonym(),
            'email' => AccountRules::email(),
            'password' => AccountRules::password(),

            // Selbstauskunft zur Altersgrenze aus Art. 8 DSGVO. Mehr als
            // eine Selbstauskunft waere ohne Ausweispruefung nicht zu
            // haben - und die waere hier voellig unverhaeltnismaessig.
            'age_confirmed' => ['accepted'],

            'terms_accepted' => ['accepted'],
        ];
    }
}
