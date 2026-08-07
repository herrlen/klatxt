<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Report;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Pflichtangaben einer Meldung nach Art. 16 Abs. 2 DSA: eine hinreichend
 * begruendete Erlaeuterung und die Fundstelle. Die Fundstelle steckt in der
 * Route, die Begruendung in diesem Formular.
 *
 * Die Adresse ist ausdruecklich freiwillig - Art. 16 verlangt sie nur,
 * "sofern" die meldende Person sie angeben will. Ohne Adresse gibt es keine
 * Rueckmeldung, und genau das steht auch am Feld.
 */
class ReportRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'category' => ['required', Rule::in(Report::categories())],

            'reason' => [
                'required',
                'string',
                'min:'.config('klatxt.reporting.reason.min'),
                'max:'.config('klatxt.reporting.reason.max'),
            ],

            // Nur fuer Meldungen ohne Konto. Ist eins angemeldet, ist dessen
            // bestaetigte Adresse die richtige.
            'reporter_email' => ['nullable', 'email', 'max:255'],
        ];
    }

    /**
     * Eine angemeldete Person soll hier keine fremde Adresse eintragen
     * koennen - das Feld wird dann gar nicht erst angezeigt, und was
     * trotzdem ankommt, wird verworfen statt still uebernommen.
     */
    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->user() !== null && $this->filled('reporter_email')) {
                    $validator->errors()->add(
                        'reporter_email',
                        __('klatxt.report.email_from_account'),
                    );
                }
            },
        ];
    }
}
