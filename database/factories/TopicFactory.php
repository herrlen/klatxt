<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Topic;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Topic>
 *
 * Im Betrieb kommen Themen ausschliesslich aus dem TopicSeeder. Diese
 * Factory existiert nur fuer Tests.
 */
class TopicFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = $this->faker->unique()->word();

        return [
            'name' => Str::ucfirst($name),
            'slug' => Str::slug($name),
        ];
    }
}
