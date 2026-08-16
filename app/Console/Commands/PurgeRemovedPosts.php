<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\DeletePostPermanently;
use App\Models\Post;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\Log;

/**
 * Raeumt die Notizen weg, die vor dem 16. August 2026 entstanden sind.
 *
 * Seit dem Tag nimmt eine Moderationsentscheidung den Beitrag sofort ganz
 * mit. Was davor entfernt wurde, steht weiter als Notiz in der Datenbank -
 * die neue Regel greift erst ab der naechsten Entscheidung. Dieser Befehl
 * holt den Altbestand nach.
 *
 * Ausdruecklich kein geplanter Auftrag und keine Migration. Beides liefe
 * beim naechsten Deployment von selbst und loeschte Inhalte, ohne dass
 * jemand in dem Moment daran gedacht haette. Eine unumkehrbare Loeschung
 * gehoert an einen Befehl, den jemand tippt.
 *
 * Betrifft nur entfernte Beitraege (removed_at). Zurueckgezogene bleiben
 * unberuehrt: dort haengen Antworten anderer Konten daran, und deshalb
 * bleibt der Strang stehen.
 */
class PurgeRemovedPosts extends Command
{
    use ConfirmableTrait;

    protected $signature = 'klatxt:notizen-raeumen
        {--trocken : Nur auflisten, nichts loeschen}
        {--force : Ohne Rueckfrage, auch in der Produktion}';

    protected $description = 'Loescht als Notiz stehengebliebene Beitraege endgueltig';

    public function handle(DeletePostPermanently $loeschen): int
    {
        // withNotRemoved gibt es nicht als Scope fuer den Umkehrfall - hier
        // ist genau das Gegenteil von notRemoved() gemeint.
        $faellig = Post::query()->whereNotNull('removed_at')->orderBy('id')->get();

        if ($faellig->isEmpty()) {
            $this->line('nichts zu raeumen.');

            return self::SUCCESS;
        }

        foreach ($faellig as $post) {
            $this->line(sprintf(
                '#%d %s (%d antwort(en), entfernt am %s)',
                $post->id,
                $post->slug ?? '- ohne adresse -',
                $post->comment_count,
                $post->removed_at?->toDateString() ?? '?',
            ));
        }

        $anzahl = $faellig->count();

        if ($this->option('trocken')) {
            $this->line("{$anzahl} beitrag/beitraege waeren faellig, nichts geloescht.");

            return self::SUCCESS;
        }

        // Die Rueckfrage aus ConfirmableTrait: in der Produktion fragt sie
        // nach, sonst nicht. --force geht daran vorbei, so wie bei migrate
        // und db:seed im Deployment.
        if (! $this->confirmToProceed("{$anzahl} beitrag/beitraege werden endgueltig geloescht, samt antworten und stimmen")) {
            return self::FAILURE;
        }

        foreach ($faellig as $post) {
            $loeschen($post);
        }

        // Protokolliert wird die Anzahl, nie ein Titel und nie eine Kennung
        // des schreibenden Kontos. Der Eintrag ist der Nachweis, dass der
        // Altbestand geraeumt wurde.
        Log::info('Als Notiz stehengebliebene Beitraege endgueltig geloescht', [
            'anzahl' => $anzahl,
        ]);

        $this->line("{$anzahl} beitrag/beitraege endgueltig geloescht.");

        return self::SUCCESS;
    }
}
