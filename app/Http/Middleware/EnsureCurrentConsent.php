<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\RecordConsent;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fuehrt Konten auf den Re-Consent, wenn sich ein Rechtstext geaendert hat.
 *
 * Die Nutzungsbedingungen sagen zu, dass beim naechsten Anmelden erneut um
 * Zustimmung gebeten wird. Bis zum 6. August 2026 war das eine Zusicherung
 * ohne Umsetzung - und eine falsche Zusicherung in einem Rechtstext ist
 * schlimmer als gar keine.
 *
 * Geprueft wird bei jeder Anfrage und nicht nur beim Anmelden: wer dauerhaft
 * angemeldet bleibt, meldet sich nach einer Textaenderung nie wieder an.
 */
class EnsureCurrentConsent
{
    /**
     * Wege, die offen bleiben muessen.
     *
     * Der Re-Consent darf niemanden einsperren. Abmelden, die eigenen Daten
     * exportieren und das Konto loeschen muessen erreichbar bleiben - eine
     * Einwilligung, deren Verweigerung den Ausgang versperrt, ist nach
     * Art. 7 Abs. 3 DSGVO keine freiwillige. Und die Texte selbst muss man
     * lesen koennen, bevor man ihnen zustimmt.
     *
     * @var list<string>
     */
    private const OFFEN = [
        'consent.show',
        'consent.store',
        'logout',
        'account.show',
        'account.export',
        'account.delete',
        'account.destroy',
        'legal.impressum',
        'legal.datenschutz',
        'legal.terms',
        'legal.guidelines',
        'legal.kontakt',
        'theme',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || in_array($request->route()?->getName(), self::OFFEN, true)) {
            return $next($request);
        }

        if (RecordConsent::outstanding($user) === []) {
            return $next($request);
        }

        return redirect()->route('consent.show');
    }
}
