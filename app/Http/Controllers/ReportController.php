<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ReportRequest;
use App\Models\Comment;
use App\Models\Post;
use App\Services\ReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Das Meldeverfahren nach Art. 16 DSA.
 *
 * Ohne Anmeldung erreichbar: ein Verfahren, das erst eine Registrierung
 * verlangt, ist keins - und die Pflicht trifft uns unabhaengig davon, ob
 * die meldende Person hier ein Konto hat.
 */
class ReportController extends Controller
{
    public function create(string $art, int $id): View
    {
        $inhalt = $this->resolve($art, $id);

        return view('reports.create', [
            'art' => $art,
            'inhalt' => $inhalt,
            'auszug' => $this->auszug($inhalt),
        ]);
    }

    public function store(ReportRequest $request, ReportService $service, string $art, int $id): RedirectResponse
    {
        $inhalt = $this->resolve($art, $id);

        $report = $service->submit(
            $inhalt,
            (string) $request->validated('category'),
            (string) $request->validated('reason'),
            $request->user(),
            $request->validated('reporter_email'),
        );

        return redirect()->to($this->zurueck($inhalt))
            ->with('status', __('klatxt.report.received', ['reference' => $report->reference]));
    }

    /**
     * Die Klasse kommt aus einer festen Zuordnung, nie aus der Anfrage.
     */
    private function resolve(string $art, int $id): Post|Comment
    {
        $klasse = ReportService::REPORTABLE[$art] ?? null;

        if ($klasse === null) {
            throw new NotFoundHttpException;
        }

        $inhalt = $klasse::query()->find($id);

        // Deckt beides ab: den unbekannten Datensatz und eine Klasse, die
        // sich nicht melden laesst.
        if (! $inhalt instanceof Post && ! $inhalt instanceof Comment) {
            throw new NotFoundHttpException;
        }

        // Ein Entwurf ist nicht oeffentlich - was niemand sehen kann, kann
        // auch niemand melden.
        if ($inhalt instanceof Post && $inhalt->isDraft()) {
            throw new NotFoundHttpException;
        }

        return $inhalt;
    }

    /**
     * Der gemeldete Text im Formular, damit niemand versehentlich das
     * Falsche meldet. Gekuerzt: das Formular ist keine zweite Leseansicht.
     */
    private function auszug(Post|Comment $inhalt): string
    {
        $text = $inhalt instanceof Post ? $inhalt->title : $inhalt->body;

        return mb_strimwidth($text, 0, 200, '…');
    }

    /** Zurueck zum Beitrag - auch wenn eine Antwort gemeldet wurde. */
    private function zurueck(Post|Comment $inhalt): string
    {
        $post = $inhalt instanceof Comment ? $inhalt->post : $inhalt;

        return route('posts.show', ['post' => $post->slug]);
    }
}
