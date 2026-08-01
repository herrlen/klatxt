<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\SearchService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Die Suche.
 *
 * GET und teilbar: eine Suche ist ein Zustand, den man weitergeben koennen
 * muss. Kein Request pro Tastenanschlag - abgeschickt wird das Formular,
 * nicht jeder Buchstabe. Das spart nicht nur Last, es haelt auch die
 * Suchbegriffe aus den Serverlogs heraus, die nie abgeschickt wurden.
 *
 * Die Seite selbst ist immer noindex (F6): Suchergebnisseiten sind der
 * Musterfall dessen, was Suchmaschinen nicht im Index haben wollen.
 */
class SearchController extends Controller
{
    public function __construct(private readonly SearchService $suche) {}

    public function __invoke(Request $request): View
    {
        $begriff = trim((string) $request->query('q', ''));

        // Zu kurz ist nicht dasselbe wie leer: wer noch nichts eingegeben
        // hat, bekommt eine Einladung, wer zwei Zeichen eingegeben hat einen
        // Hinweis. Beides mit Handlungsoption, keins als Sackgasse (E2).
        $zuKurz = $begriff !== '' && mb_strlen($begriff) < SearchService::MIN_LENGTH;

        return view('search.index', [
            'begriff' => $begriff,
            'zuKurz' => $zuKurz,
            'treffer' => $zuKurz ? null : ($begriff === '' ? null : $this->suche->search($begriff)),
        ]);
    }
}
