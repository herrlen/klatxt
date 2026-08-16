<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Post;
use App\Support\OgImage;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Die Balkengrafik zu einem Beitrag, als PNG.
 *
 * Zwischengespeichert auf der Platte und nicht bei jedem Abruf neu
 * gezeichnet: die Datei wird von Crawlern und Messengern geholt, teils
 * mehrfach je geteilter Nachricht, und das Zeichnen kostet mehr als das
 * Ausliefern. Der Dateiname traegt den Fingerabdruck aus Titel und Stimmen -
 * aendert sich der Stand, entsteht eine neue Datei, und die alte wird
 * weggeraeumt.
 */
class OgImageController extends Controller
{
    public function show(Post $post): Response
    {
        // Entwuerfe haben keine oeffentliche Adresse; zurueckgezogene und
        // entfernte Beitraege haben keine These mehr, die sich zeigen
        // liesse. Eine Kachel dafuer waere eine Vorschau auf nichts.
        if ($post->isDraft() || $post->isWithdrawn() || $post->isRemoved()) {
            throw new NotFoundHttpException;
        }

        $fingerabdruck = OgImage::fingerprint($post);
        $datei = storage_path("app/og/{$post->slug}-{$fingerabdruck}.png");

        if (! is_file($datei)) {
            $this->raeumeAeltere($post->slug ?? '', $fingerabdruck);

            File::ensureDirectoryExists(dirname($datei));
            File::put($datei, OgImage::render($post));
        }

        return response()->file($datei, [
            'Content-Type' => 'image/png',

            // Eine Woche. Die Adresse traegt in der Seite einen
            // Versionsparameter aus demselben Fingerabdruck - aendert sich
            // der Stand, fragen die Plattformen ohnehin eine neue Adresse
            // an, statt auf den Ablauf zu warten.
            'Cache-Control' => 'public, max-age=604800',
            'ETag' => '"'.$fingerabdruck.'"',
        ]);
    }

    /**
     * Loescht die frueheren Bilder desselben Beitrags.
     *
     * Ohne das saehe das Verzeichnis nach einem Jahr aus wie ein Archiv
     * jedes Zwischenstands, den der Balken je hatte - bei einem Beitrag mit
     * vierhundert Stimmen sind das vierhundert PNG.
     */
    private function raeumeAeltere(string $slug, string $aktuell): void
    {
        if ($slug === '') {
            return;
        }

        foreach (glob(storage_path("app/og/{$slug}-*.png")) ?: [] as $alt) {
            if (! str_ends_with($alt, "-{$aktuell}.png")) {
                @unlink($alt);
            }
        }
    }
}
