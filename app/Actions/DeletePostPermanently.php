<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Comment;
use App\Models\GoneSlug;
use App\Models\Post;
use App\Models\Vote;
use Illuminate\Support\Facades\DB;

/**
 * Loescht einen Beitrag endgueltig, mit allem, was daran haengt.
 *
 * Aufgerufen wird das nur von der Moderation. Zieht das schreibende Konto
 * einen Beitrag selbst zurueck, bleibt der Strang stehen, sobald Antworten
 * daran haengen - die gehoeren anderen. Bei einer Moderationsentscheidung
 * ist die Abwaegung umgekehrt: der Grund, aus dem der Beitrag geht, gilt
 * auch fuer die Diskussion, die auf ihm aufbaut.
 *
 * Was bleibt, bleibt mit Absicht: die Meldung und das Moderationsprotokoll.
 * Beide haengen polymorph und ohne Fremdschluessel am Inhalt, laufen also
 * nach dem Loeschen ins Leere - und genau so ist es richtig. Der Wortlaut
 * ist beim Entscheiden ins Protokoll gewandert (Art. 17 DSA); der Nachweis,
 * worueber entschieden wurde, ueberlebt damit den Inhalt.
 */
final class DeletePostPermanently
{
    public function __invoke(Post $post): void
    {
        DB::transaction(function () use ($post): void {
            $this->merkeAdressen($post);
            $this->loescheStimmen($post);

            // comments und post_slugs haengen per Fremdschluessel am Beitrag
            // und gehen mit (cascadeOnDelete), Antworten auf Antworten ueber
            // parent_id ebenso.
            $post->delete();
        });
    }

    /**
     * Haelt jede Adresse fest, unter der der Beitrag erreichbar war.
     *
     * Die aktuelle und jede frueher vergebene: wer eine alte URL geteilt
     * hat, bekam bis eben einen 301 und soll jetzt einen 410 bekommen, nicht
     * einen 404.
     */
    private function merkeAdressen(Post $post): void
    {
        $adressen = $post->slugHistory()
            ->pluck('slug')
            ->push($post->slug)
            ->filter()
            ->unique();

        if ($adressen->isEmpty()) {
            // Ein Entwurf hatte nie eine oeffentliche Adresse. Es gibt
            // nichts, worueber Auskunft zu geben waere.
            return;
        }

        $jetzt = now();

        GoneSlug::query()->upsert(
            $adressen->map(fn (string $slug): array => [
                'slug' => $slug,
                'post_id' => $post->id,
                'gone_at' => $jetzt,
            ])->all(),
            ['slug'],
            // Beim Wiedersehen nichts anfassen: der erste Zeitpunkt ist der
            // richtige. Ein Slug kann hier nur ein zweites Mal auftauchen,
            // wenn er nach dem Loeschen erneut vergeben wurde - und dann
            // waere das spaetere Loeschen nicht das, worueber die Adresse
            // ursprunglich Auskunft gab.
            [],
        );
    }

    /**
     * Stimmen haengen polymorph und damit ohne Fremdschluessel.
     *
     * Ohne diese Methode blieben sie als Zeilen stehen, die auf nichts mehr
     * zeigen - und wuerden bei einer spaeter neu vergebenen ID sogar wieder
     * mitgezaehlt. Ein Balken aus den Stimmen eines geloeschten Beitrags
     * waere genau die erfundene Zahl, die es hier nicht geben darf.
     */
    private function loescheStimmen(Post $post): void
    {
        $kommentare = $post->comments()->pluck('id');

        Vote::query()
            ->where('votable_type', Post::class)
            ->where('votable_id', $post->id)
            ->delete();

        if ($kommentare->isNotEmpty()) {
            Vote::query()
                ->where('votable_type', Comment::class)
                ->whereIn('votable_id', $kommentare)
                ->delete();
        }
    }
}
