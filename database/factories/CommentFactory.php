<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Comment>
 *
 * Fuer verschachtelte Kommentare den CommentService nutzen - der vergibt
 * Pfad und Tiefe konsistent. Diese Factory legt flache Kommentare an.
 */
class CommentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'post_id' => Post::factory(),
            'parent_id' => null,
            'user_id' => User::factory(),
            'body' => $this->faker->realTextBetween(50, 600),
            'path' => '0001',
            'depth' => 1,

            // Wie in CommentService::create: nie nach dem Fenster des
            // Beitrags. Steht der Beitrag als Instanz bereit, wird sein
            // Ende uebernommen; sonst rechnet die Fabrik dasselbe wie die
            // Anwendung.
            'votes_close_at' => fn (array $attribute) => Post::find(
                $attribute['post_id'] instanceof Post
                    ? $attribute['post_id']->id
                    : $attribute['post_id']
            )?->votes_close_at,
        ];
    }
}
