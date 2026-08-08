<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use App\Services\PostService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Post>
 */
class PostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'topic_id' => Topic::factory(),
            // Innerhalb der erlaubten Grenzen: Titel 15-120, Beitrag 200-5000.
            'title' => rtrim($this->faker->realTextBetween(20, 110), '. '),
            'body' => $this->faker->realTextBetween(300, 1200),
            'published_at' => now(),
            'last_activity_at' => now(),

            // Ein veroeffentlichter Beitrag hat ein Bewertungsfenster -
            // PostService::publish setzt es, und die Fabrik muss dasselbe
            // erzeugen. Ohne diese Zeile waere jeder Testbeitrag von
            // vornherein abgeschlossen, und die Tests pruefen einen
            // Zustand, den die Anwendung so nicht herstellt.
            'votes_close_at' => fn (array $attribute): ?CarbonInterface => $attribute['published_at'] === null
                ? null
                : Carbon::parse($attribute['published_at'])
                    ->addHours((int) config('klatxt.voting.window_hours')),

            // Ein Entwurf hat keinen Slug - er hat auch keine oeffentliche
            // Adresse. Fuer veroeffentlichte Beitraege laeuft die Vergabe durch
            // dieselbe Stelle wie in der Anwendung, inklusive Sperrliste und
            // Kollisionssuffix.
            'slug' => fn (array $attribute): ?string => $attribute['published_at'] === null
                ? null
                : app(PostService::class)->uniqueSlug((string) $attribute['title']),
        ];
    }

    /** Ein Entwurf: nicht veroeffentlicht, Thema darf fehlen. */
    public function draft(): static
    {
        return $this->state(fn (): array => [
            'published_at' => null,
            'topic_id' => null,
        ]);
    }
}
