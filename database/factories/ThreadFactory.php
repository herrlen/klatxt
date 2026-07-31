<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Thread;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Thread>
 */
class ThreadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            // Innerhalb der erlaubten Grenzen: Titel 15-120, Beitrag 200-5000.
            'title' => rtrim($this->faker->realTextBetween(20, 110), '. '),
            'body' => $this->faker->realTextBetween(300, 1200),
            'last_activity_at' => now(),
        ];
    }
}
