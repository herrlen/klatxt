<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\SuspendUser;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Report;
use App\Services\ModerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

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

            // Null bei anonymisierten Inhalten - dann gibt es kein Konto
            // mehr, das gesperrt werden koennte.
            'autor' => $report->reportable?->user,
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
            ->with('status', __('klatxt.moderation.decision_saved', ['reference' => $report->reference]));
    }

    /**
     * Die interne Notiz am Vorgang.
     *
     * Verlaesst die Moderationsansicht nie: nicht in einer Mail, nicht im
     * Datenexport. Sie haelt fest, was zur Einordnung noetig war - etwa
     * dass derselbe Inhalt schon dreimal gemeldet wurde.
     */
    public function note(Request $request, Report $report): RedirectResponse
    {
        $daten = $request->validate([
            'notiz' => ['nullable', 'string', 'max:2000'],
        ]);

        $report->forceFill(['moderator_note' => $daten['notiz'] ?: null])->save();

        return redirect()->route('moderation.show', $report)
            ->with('status', __('klatxt.moderation.note_saved'));
    }

    /**
     * Das schreibende Konto hinter dem gemeldeten Inhalt sperren.
     *
     * Getrennt von der Entscheidung ueber die Meldung: ein entfernter
     * Beitrag heisst nicht, dass das Konto gesperrt gehoert, und eine
     * abgewiesene Meldung schliesst eine Sperre aus anderem Anlass nicht
     * aus.
     */
    public function suspend(Request $request, SuspendUser $sperren, Report $report): RedirectResponse
    {
        $daten = $request->validate([
            'begruendung' => [
                'required',
                'string',
                'min:'.config('klatxt.reporting.decision.min'),
                'max:'.config('klatxt.reporting.decision.max'),
            ],

            // Leer heisst unbefristet. Das ist die schaerfere Massnahme und
            // deshalb ausdruecklich der Sonderfall, nicht der Standardwert
            // eines Auswahlfeldes.
            'tage' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        $konto = $report->reportable?->user;

        if ($konto === null) {
            return redirect()->route('moderation.show', $report)
                ->with('status', __('klatxt.moderation.no_account'));
        }

        try {
            $sperren->suspend($konto, $request->user(), $daten['begruendung'], $daten['tage'] ?? null);
        } catch (InvalidArgumentException $fehler) {
            return redirect()->route('moderation.show', $report)
                ->with('status', $fehler->getMessage());
        }

        return redirect()->route('moderation.show', $report)
            ->with('status', __('klatxt.moderation.suspended', ['pseudonym' => $konto->pseudonym]));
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
