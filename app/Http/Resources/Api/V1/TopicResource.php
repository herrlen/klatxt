<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Topic;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ein Thema.
 *
 * Kuratiert, nicht nutzergeneriert: die Liste steht in config/klatxt.php,
 * es gibt keine Hashtags und kein Freitextfeld (A3). Ein Beitrag gehoert zu
 * genau einem Thema.
 *
 * Bewusst ohne Beitragszahl: die waere eine Rangliste der Themen und damit
 * eine Beliebtheitssortierung durch die Hintertuer. Wer wissen will, was
 * unter einem Thema liegt, ruft es auf.
 *
 * @mixin Topic
 */
class TopicResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
        ];
    }
}
