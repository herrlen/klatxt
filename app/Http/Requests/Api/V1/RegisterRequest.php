<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Validation\AccountRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Registrierung ueber die API.
 *
 * Bewusst eine eigene Klasse und keine Ableitung des Web-Requests: die
 * Regeln sind dieselben (sie kommen aus AccountRules, einmal fuer beide),
 * die Felder aber nicht. Das Web hat ein Formular mit Haken; hier kommt
 * ein JSON-Dokument an, und "device_name" gibt es dort nicht.
 *
 * Die beiden Haken bleiben Pflicht. Ein Konto ohne Einwilligungsnachweis
 * waere eine Verarbeitung ohne belegbare Rechtsgrundlage - und die faellt
 * erst auf, wenn jemand fragt.
 */
class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'pseudonym' => Str::lower(trim((string) $this->input('pseudonym'))),
            'email' => Str::lower(trim((string) $this->input('email'))),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'pseudonym' => AccountRules::pseudonym(),
            'email' => AccountRules::email(),
            'password' => AccountRules::password(),

            // Dieselbe Selbstauskunft wie im Web (Art. 8 DSGVO). Sie ueber
            // die API wegzulassen hiesse, die Altersgrenze fuer App-Konten
            // stillschweigend aufzugeben.
            'age_confirmed' => ['accepted'],
            'terms_accepted' => ['accepted'],

            // Der Name, unter dem das Token in der Tabelle steht. Optional:
            // fehlt er, traegt das Token "app" - besser als ein Pflichtfeld,
            // das jeder Client mit demselben Wort fuellt.
            'device_name' => ['sometimes', 'string', 'max:80'],
        ];
    }

    public function deviceName(): string
    {
        $name = trim((string) $this->input('device_name', ''));

        return $name === '' ? 'app' : $name;
    }
}
