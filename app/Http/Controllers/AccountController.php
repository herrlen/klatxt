<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\DeleteUserAccount;
use App\Actions\ExportUserData;
use App\Services\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function __construct(private readonly ProfileService $profiles) {}

    /**
     * Das eigene Profil. Derselbe Kopf wie bei fremden Profilen, plus die
     * beiden Dinge, die nur das eigene Konto sieht: Entwuerfe und
     * Einstellungen.
     */
    public function show(Request $request): View
    {
        $user = $request->user();

        /*
         * Dieselben Reiter wie auf einem fremden Profil, plus die beiden,
         * die nur das eigene Konto sieht. Was auf einem fremden Profil zu
         * jeder Zahl gehoert, gehoert auch hier dazu - sonst sieht man den
         * eigenen Bestand schlechter als jeder Fremde.
         */
        $reiter = match ($request->query('reiter')) {
            'kommentare' => 'kommentare',
            'antworten' => 'antworten',
            'bewertungen' => 'bewertungen',
            'entwuerfe' => 'entwuerfe',
            'konto' => 'konto',
            default => 'beitraege',
        };

        return view('account.show', [
            'user' => $user,
            'statistik' => $this->profiles->statistics($user),
            'reiter' => $reiter,

            // Geladen wird nur, was der gewaehlte Reiter auch zeigt.
            'posts' => $reiter === 'beitraege' ? $this->profiles->posts($user) : null,
            'comments' => $reiter === 'kommentare' ? $this->profiles->comments($user) : null,
            'antworten' => $reiter === 'antworten' ? $this->profiles->repliesReceived($user) : null,
            'bewertet' => $reiter === 'bewertungen' ? $this->profiles->rated($user) : null,
            'drafts' => $reiter === 'entwuerfe' ? $this->profiles->drafts($user) : null,
        ]);
    }

    /**
     * Der Export als Download, nicht als Anzeige im Browser. Ein
     * JSON-Dokument mit allen eigenen Daten hat im Browserverlauf und im
     * Cache nichts verloren.
     */
    public function export(Request $request, ExportUserData $export): JsonResponse
    {
        $data = $export($request->user());

        return response()->json($data, 200, [
            'Content-Disposition' => 'attachment; filename="klatxt-datenexport-'
                .now()->format('Y-m-d').'.json"',
            'Cache-Control' => 'no-store, private',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function confirmDeletion(): View
    {
        return view('account.delete');
    }

    /**
     * Loeschen verlangt das Passwort. Nicht, weil wir der Person
     * misstrauen, sondern weil ein unbeaufsichtigter Browser sonst
     * genuegt, um ein fremdes Konto zu entfernen.
     */
    public function destroy(Request $request, DeleteUserAccount $delete): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ], [], ['password' => 'Passwort']);

        $user = $request->user();

        // Erst abmelden, dann loeschen - nicht andersherum.
        //
        // Auth::logout() erneuert das Remember-Token und speichert das
        // Konto dabei. Auf einem bereits geloeschten Model wird aus dem
        // save() ein INSERT: das Konto stuende danach wieder in der
        // Datenbank, waehrend das Loeschprotokoll bereits meldet, es sei
        // weg. Ein stiller Fehler, den man erst bemerkt, wenn sich jemand
        // nach der Loeschung noch anmelden kann.
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $reference = $delete($user);

        return redirect()->route('posts.index')
            ->with('deletion_reference', $reference);
    }
}
