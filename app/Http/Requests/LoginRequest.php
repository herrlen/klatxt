<?php

declare(strict_types=1);

namespace App\Http\Requests;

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
     * Beim Anmelden wird nur auf Vorhandensein geprueft. Eine
     * Formatpruefung des Passworts waere hier sinnlos: das Passwort ist
     * gesetzt, wie es gesetzt ist, und eine Meldung "mindestens 10
     * Zeichen" am Login-Formular verraet nur die eigenen Regeln.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ];
    }
}
