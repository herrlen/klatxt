<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class LoginRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => Str::lower(trim((string) $this->input('email'))),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Keine Formatpruefung ueber "email" hinaus und keine
            // Passwortregeln: beim Anmelden wird nicht validiert, sondern
            // verglichen. Eine Meldung "das Passwort ist zu kurz" beim
            // Login verraet, dass die Regeln sich geaendert haben.
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['sometimes', 'string', 'max:80'],
        ];
    }

    public function deviceName(): string
    {
        $name = trim((string) $this->input('device_name', ''));

        return $name === '' ? 'app' : $name;
    }
}
