<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use App\Models\Report;
use App\Services\ModerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Das Moderations-Backend.
 *
 * Hinter dem Gate "moderate" und bewusst schlicht: eine Warteschlange, der
 * gemeldete Inhalt im Kontext, zwei Schaltflaechen und ein Pflichtfeld.
 * Alles, was darueber hinausginge - Filter, Statistiken, Verlaufsansichten -
 * waere Arbeit an einer Ansicht, die eine Person benutzt.
 */
class ModerationController extends Controller
{
    public function index(): View
    {
        $offen = Report::query()
            ->pending()
            ->with('reportable')
            ->orderBy('created_at')
            ->get();

        /*
         * Die letzten Entscheidungen stehen darunter. Nicht als Statistik,
         * sondern damit sichtbar ist, was zuletzt passiert ist - eine
         * Warteschlange, die nach der Entscheidung leer aussieht, verbirgt
         * die eigene Arbeit.
         */
        $entschieden = Report::query()
            ->whereIn('status', [Report::STATUS_UPHELD, Report::STATUS_REJECTED])
            ->with('reportable', 'decidedBy')
            ->orderByDesc('decided_at')
            ->limit(20)
            ->get();

        return view('moderation.index', [
            'offen' => $offen,
            'entschieden' => $entschieden,
        ]);
    }

    public function show(Report $report): View
    {
        $report->load('reportable', 'decidedBy');

        return view('moderation.show', [
            'report' => $report,
            'inhalt' => $report->reportable,
            'kontext' => $this->kontext($report),
        ]);
    }

    public function decide(Request $request, ModerationService $service, Report $report): RedirectResponse
    {
        $daten = $request->validate([
            'entscheidung' => ['required', 'in:entfernen,abweisen'],

            // Pflichtfeld in beide Richtungen. Art. 17 DSA verlangt eine
            // Begruendung, und eine abgewiesene Meldung ohne Begruendung ist
            // fuer die meldende Person nicht von Willkuer zu unterscheiden.
            'begruendung' => [
                'required',
                'string',
                'min:'.config('klatxt.reporting.decision.min'),
                'max:'.config('klatxt.reporting.decision.max'),
            ],
        ]);

        if ($report->isDecided()) {
            return redirect()->route('moderation.show', $report)
                ->with('status', __('klatxt.moderation.already_decided'));
        }

        $moderator = $request->user();

        if ($daten['entscheidung'] === 'entfernen') {
            $service->uphold($report, $moderator, $daten['begruendung']);
        } else {
            $service->reject($report, $moderator, $daten['begruendung']);
        }

        return redirect()->route('moderation.index')
            ->with('status', __('klatxt.moderation.decided', ['reference' => $report->reference]));
    }

    /**
     * Der Strang, in dem der gemeldete Inhalt steht.
     *
     * Ohne ihn ist eine Beleidigung nicht von einem Zitat derselben
     * Beleidigung zu unterscheiden - und genau daran haengt die
     * Entscheidung.
     */
    private function kontext(Report $report): ?Post
    {
        $inhalt = $report->reportable;

        return match (true) {
            $inhalt instanceof Post => $inhalt,
            $inhalt instanceof Comment => $inhalt->post,
            default => null,
        };
    }
}
