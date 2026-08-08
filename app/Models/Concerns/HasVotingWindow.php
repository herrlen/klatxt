<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Das Bewertungsfenster, einmal fuer Beitrag und Antwort.
 *
 * Zwei Implementierungen davon waeren zwei Wahrheiten darueber, wann ein
 * Stand feststeht (E5) - und der Stand ist das Signaturelement.
 *
 * Der Endzeitpunkt steht in votes_close_at und wird beim Anlegen gesetzt,
 * nicht hier gerechnet. Dieses Trait liest ihn nur aus.
 *
 * ACHTUNG bei den Scopes: votingClosed() gibt es zweimal - als Frage an ein
 * Objekt und als Filter auf einer Abfrage. PHP loest den statischen Aufruf
 * Post::votingClosed() auf die Instanzmethode auf und bricht mit einem
 * Fatal ab, bevor Eloquents __callStatic den Scope ueberhaupt sieht.
 *
 * Deshalb gilt hier ausnahmslos: Scopes nur ueber query() aufrufen.
 *
 *   Post::query()->votingClosed()   richtig
 *   Post::votingClosed()            Fatal
 *
 * Post::votingOpen() waere zwar erlaubt, weil es dazu keine
 * Instanzmethode gibt - die Ausnahme waere aber genau die Sorte
 * Unregelmaessigkeit, ueber die spaeter jemand stolpert.
 *
 * @property ?CarbonInterface $votes_close_at
 */
trait HasVotingWindow
{
    /**
     * Null heisst: kein Fenster, also nicht bewertbar. Das ist der Entwurf.
     * Ein Entwurf ist ohnehin nicht oeffentlich - votingClosed() gibt fuer
     * ihn true zurueck, weil "offen" hier ausschliesslich "jetzt bewertbar"
     * bedeutet und niemand einen Entwurf bewerten kann.
     */
    public function votingClosed(): bool
    {
        return $this->votes_close_at === null
            || $this->votes_close_at->isPast();
    }

    public function votesCloseAt(): ?CarbonInterface
    {
        return $this->votes_close_at;
    }

    /**
     * Die Sekunde des Endes gehoert noch zum Fenster.
     *
     * isPast() prueft echt kleiner als jetzt. Bei votes_close_at == jetzt
     * ist der Stand also noch offen, eine Sekunde spaeter zu. Die Abfrage
     * unten zieht dieselbe Grenze (">=" gegen "<") - liefe eine der beiden
     * andersherum, waere ein Beitrag in genau dieser Sekunde in der Liste
     * offen und beim Klick geschlossen.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVotingOpen(Builder $query): Builder
    {
        return $query->whereNotNull('votes_close_at')
            ->where('votes_close_at', '>=', Carbon::now());
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVotingClosed(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->whereNull('votes_close_at')
                ->orWhere('votes_close_at', '<', Carbon::now());
        });
    }
}
