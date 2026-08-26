<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ein fremdes Profil.
 *
 * Der Unterschied zu UserResource ist die E-Mail-Adresse: die steht dort
 * und hier nie. Datensparsamkeit ist Feature, nicht Auflage (A11).
 *
 * Was hier ebenso wenig steht (A3): kein Avatar, kein Karma, keine
 * Followerzahl - auch nicht als Zahl ohne Liste. Eine sichtbare
 * Followerzahl ist ein Punktestand, und Punktestaende gibt es hier nicht.
 *
 * Die Zaehlungen, die bleiben, sind Mengen und keine Wertung: wie viel
 * jemand geschrieben hat, nicht wie gut es ankam. "ratings_received" zaehlt
 * Zustimmung und Widerspruch zusammen - die Differenz waere Karma.
 *
 * @mixin User
 */
class ProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $statistik */
        $statistik = $this->getAttribute('statistik') ?? [];

        return [
            'pseudonym' => $this->pseudonym,
            'registered_at' => $this->created_at?->toAtomString(),

            'stats' => [
                'posts' => $statistik['posts'] ?? 0,
                'comments' => $statistik['comments'] ?? 0,
                'replies_received' => $statistik['replies_received'] ?? 0,
                'ratings_received' => $statistik['ratings_received'] ?? 0,

                /*
                 * Die Themen, unter denen dieses Konto geschrieben hat.
                 * Kein Interessenprofil und keine Empfehlungsgrundlage -
                 * es steht genauso auf der Profilseite im Web und ist aus
                 * den oeffentlichen Beitraegen ohnehin ablesbar.
                 */
                'topics' => $statistik['topics'] ?? [],
            ],
        ];
    }
}
