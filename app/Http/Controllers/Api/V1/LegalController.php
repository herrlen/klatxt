<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\RecordConsent;
use App\Http\Controllers\Controller;
use App\Models\Consent;
use Illuminate\Http\JsonResponse;

/**
 * Pflichtangaben und die Adressen der Rechtstexte.
 *
 * Bewusst kein Volltext: die Texte sind HTML mit Ueberschriften, Absaetzen
 * und Verweisen untereinander. Sie als JSON-Zeichenkette auszuliefern
 * hiesse, dass jede App sie neu formatiert - und beim naechsten Absatz
 * anders. Die App zeigt sie unter ihrer Web-Adresse; das ist derselbe Text,
 * nicht ein zweiter.
 *
 * Was hier steht, braucht die App dagegen wirklich als Daten:
 *
 *   - die Anbieterkennzeichnung nach § 5 DDG. Sie muss in der App selbst
 *     stehen, nicht nur hinter einem Link.
 *   - die geltenden Fassungen. Ohne sie kann ein Client nicht erkennen,
 *     ob eine gespeicherte Zustimmung noch die aktuelle ist.
 */
class LegalController extends Controller
{
    public function __invoke(): JsonResponse
    {
        /** @var array<string, string> $betreiber */
        $betreiber = (array) config('klatxt.legal.operator');

        // Seit v1 ein Feld: Gericht und Nummer, durch Komma getrennt.
        $register = implode(', ', array_filter([
            $betreiber['register_court'] ?? '',
            $betreiber['register_number'] ?? '',
        ], fn (string $teil): bool => $teil !== ''));

        return response()->json([
            'data' => [
                /*
                 * § 5 DDG. Die Steuernummer steht hier bewusst nicht -
                 * verlangt ist die Umsatzsteuer-Identifikationsnummer, und
                 * die Steuernummer ist keine Pflichtangabe.
                 */
                'operator' => [
                    'name' => $betreiber['name'] ?? '',
                    'address' => $betreiber['address'] ?? '',
                    'email' => $betreiber['email'] ?? '',
                    'representative' => $betreiber['representative'] ?? '',
                    'register' => $register,
                    'vat_id' => $betreiber['vat_id'] ?? '',
                ],

                'versions' => [
                    Consent::TYPE_TERMS => RecordConsent::versionOf(Consent::TYPE_TERMS),
                    Consent::TYPE_PRIVACY => RecordConsent::versionOf(Consent::TYPE_PRIVACY),
                ],

                /*
                 * Die Adressen der Texte. Absolute URLs, damit ein Client
                 * sie nicht zusammensetzen muss - und damit sie in einem
                 * WebView oder im Systembrowser direkt aufgehen.
                 */
                'documents' => [
                    'imprint' => route('legal.impressum'),
                    'privacy' => route('legal.datenschutz'),
                    'terms' => route('legal.terms'),
                    'guidelines' => route('legal.guidelines'),
                    'contact' => route('legal.kontakt'),
                ],

                /*
                 * Die Erklaerung zur eigenen Sperre. Sie steht hier, weil
                 * der Fehlercode "account_suspended" sonst auf eine Adresse
                 * verweisen muesste, die der Client selbst kennt.
                 */
                'suspension_notice' => route('suspended'),
            ],
        ]);
    }
}
