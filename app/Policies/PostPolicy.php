<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Post;
use App\Models\User;

class PostPolicy
{
    /**
     * Entwuerfe sieht nur ihr Konto. Ein anonymisierter Beitrag - also
     * einer ohne user_id - hat kein Konto mehr, das ihn sehen duerfte;
     * veroeffentlicht ist er trotzdem oeffentlich.
     */
    public function view(?User $user, Post $post): bool
    {
        return ! $post->isDraft() || $this->owns($user, $post);
    }

    /**
     * Bearbeiten darf das eigene Konto - auch nach der Veroeffentlichung.
     *
     * Bis zum 3. August 2026 war das gesperrt: fremde Antworten stuenden
     * sonst neben einer Behauptung, die es nie gab. Das Argument gilt
     * weiter, es traegt aber nicht bis zum Verbot. Ein Tippfehler im
     * ersten Satz einer These bleibt sonst fuer immer stehen, und wer ihn
     * loswerden will, hat nur einen Weg: denselben Beitrag noch einmal
     * schreiben und den alten stehen lassen. Das ist schlechter fuer den
     * Thread als jede Korrektur.
     *
     * Die Nachvollziehbarkeit haengt deshalb nicht mehr an der Sperre,
     * sondern an der Spur: edited_at wird gesetzt, am Beitrag steht
     * sichtbar "bearbeitet", und im Markup steht dateModified. Was der
     * Beitrag frueher behauptet hat, bleibt damit zumindest datierbar.
     */
    public function update(User $user, Post $post): bool
    {
        return $this->owns($user, $post);
    }

    public function publish(User $user, Post $post): bool
    {
        return $this->owns($user, $post) && $post->isDraft();
    }

    /**
     * Das eigene Konto darf seinen Beitrag loeschen - auch nach der
     * Veroeffentlichung.
     *
     * Bis zum 9. August 2026 ging das nur bei Entwuerfen. Der Grund dafuer
     * war richtig und gilt weiter: mit dem Beitrag verschwaende der ganze
     * Strang, und die Antworten darunter gehoeren anderen.
     *
     * Was sich geaendert hat, ist die Reichweite des Arguments, nicht das
     * Argument. Es traegt genau so weit, wie fremde Antworten daran haengen.
     * Ein Beitrag ohne eine einzige Antwort haengt an niemandem. Wie beides
     * auseinandergehalten wird, entscheidet PostController::destroy - die
     * Berechtigung ist hier dieselbe.
     *
     * Ein bereits entfernter oder zurueckgezogener Beitrag laesst sich nicht
     * noch einmal loeschen: da ist nichts mehr, was verschwinden koennte.
     */
    public function delete(User $user, Post $post): bool
    {
        return $this->owns($user, $post)
            && ! $post->isRemoved()
            && ! $post->isWithdrawn();
    }

    private function owns(?User $user, Post $post): bool
    {
        return $user !== null
            && $post->user_id !== null
            && $user->id === $post->user_id;
    }
}
