<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Comment;
use App\Models\Thread;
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
            'thread_id' => Thread::factory(),
            'parent_id' => null,
            'user_id' => User::factory(),
            'body' => $this->faker->realTextBetween(50, 600),
            'path' => '0001',
            'depth' => 1,
        ];
    }
}
