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

    public function update(User $user, Post $post): bool
    {
        // Veroeffentlichtes bleibt stehen. Ein Beitrag, auf den bereits
        // geantwortet wurde, laesst sich nachtraeglich umschreiben - die
        // Antworten stuenden dann neben einer Behauptung, die nie da war.
        return $this->owns($user, $post) && $post->isDraft();
    }

    public function publish(User $user, Post $post): bool
    {
        return $this->owns($user, $post) && $post->isDraft();
    }

    public function delete(User $user, Post $post): bool
    {
        return $this->owns($user, $post) && $post->isDraft();
    }

    private function owns(?User $user, Post $post): bool
    {
        return $user !== null
            && $post->user_id !== null
            && $user->id === $post->user_id;
    }
}
