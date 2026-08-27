<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Models\Comment;
use App\Models\Post;
use App\Models\Report;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Eine Meldung nach Art. 16 DSA.
 *
 * ACHTUNG, dokumentierter Unterschied zum Web: dort gibt es seit dem
 * 8. August 2026 keinen Meldeweg mehr - Meldungen laufen ueber die
 * Kontaktadresse und werden per "php artisan klatxt:meldung" erfasst
 * (siehe tests/Feature/MeldungTest.php).
 *
 * Dieser Endpunkt fuehrt den elektronischen Weg fuer Apps wieder ein. Der
 * Grund ist nicht Bequemlichkeit: A11 nennt Notice-and-Action einen Teil
 * des Produkts, und eine App mit nutzergenerierten Inhalten braucht einen
 * Meldeweg in der App selbst. Auf eine Mailadresse zu verweisen, ist dort
 * kein "leicht zugaenglicher" Weg im Sinne von Art. 16 Abs. 1.
 *
 * Das ist damit eine Funktion, die die API hat und das Web nicht. Sie
 * gehoert vor dem Ausrollen entschieden - der Punkt steht in
 * docs/api-v1.md.
 */
class StoreReportRequest extends FormRequest
{
    private const TYPEN = [
        'post' => Post::class,
        'comment' => Comment::class,
    ];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $grenzen = (array) config('klatxt.reporting.reason');

        return [
            'reportable_type' => ['required', Rule::in(array_keys(self::TYPEN))],
            'reportable_id' => ['required', 'integer'],

            'category' => ['required', Rule::in(Report::categories())],

            /*
             * Die Untergrenze ist keine Huerde, sondern Art. 16 Abs. 2
             * lit. a: verlangt ist eine "hinreichend begruendete
             * Erlaeuterung". Eine Meldung ohne Begruendung koennen wir
             * weder pruefen noch begruendet bescheiden.
             */
            'reason' => [
                'required',
                'string',
                'min:'.($grenzen['min'] ?? 30),
                'max:'.($grenzen['max'] ?? 2000),
            ],

            /*
             * Rueckmeldeadresse fuer nicht angemeldete Meldende. Ist ein
             * Konto angemeldet, ist dessen Adresse die richtige und dieses
             * Feld wird ignoriert - ein zweites Feld waere nur eine
             * Fehlerquelle (ReportService::submit).
             */
            'email' => ['nullable', 'email', 'max:255'],
        ];
    }

    public function reportable(): Post|Comment
    {
        $klasse = self::TYPEN[$this->string('reportable_type')->value()];

        $objekt = $klasse::find($this->integer('reportable_id'));

        if ($objekt === null) {
            throw new NotFoundHttpException;
        }

        /*
         * Was niemand lesen kann, kann auch niemand melden - dieselbe
         * Pruefung wie im Web (ReportController::resolve).
         *
         * Ein Entwurf war nie oeffentlich, ein entfernter oder
         * zurueckgezogener Inhalt ist es nicht mehr. Eine Meldung darauf
         * waere ausserdem ein Weg herauszufinden, ob es ihn gibt.
         */
        if (! $objekt->isPubliclyReadable()) {
            throw new NotFoundHttpException;
        }

        return $objekt;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.min' => 'die begründung braucht mindestens :min zeichen - sonst lässt sich die meldung nicht prüfen.',
            'category.in' => 'diese kategorie gibt es nicht.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'reason' => 'Begründung',
            'category' => 'Kategorie',
            'email' => 'E-Mail-Adresse',
        ];
    }
}
