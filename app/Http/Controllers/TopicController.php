<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Topic;
use App\Services\PostService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Themenseiten.
 *
 * Sie sind nicht Kuer, sondern der Ersatz fuer eine Struktur, die es hier
 * nicht gibt: ohne Folgen, ohne Hashtags und ohne klickbare Nutzerlinks
 * entsteht keine Seitenhierarchie von selbst. Ohne Themenseiten waere die
 * Domain eine flache Liste - jeder Thread nur ueber die Startseite erreichbar
 * und damit fuer Crawler nach wenigen Tagen verwaist.
 */
class TopicController extends Controller
{
    public function __construct(private readonly PostService $posts) {}

    /** Uebersicht aller kuratierten Themen. */
    public function index(): View
    {
        return view('topics.index', [
            'topics' => Topic::query()
                ->withCount(['posts' => fn ($query) => $query->published()->notRemoved()->notWithdrawn()])
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function show(Request $request, Topic $topic): View
    {
        $sort = $this->posts->resolveSort($request->query('sort'));

        return view('topics.show', [
            'topic' => $topic,
            'sort' => $sort,
            'posts' => $this->posts->feed($sort, $topic)->withQueryString(),

            // Derselbe Waehler wie auf der Startseite, nur mit diesem Thema
            // vorbelegt: von hier aus kommt man zu jedem anderen und zurueck
            // zu allen.
            'themen' => Topic::orderBy('name')->get(['id', 'name', 'slug']),
        ]);
    }
}
