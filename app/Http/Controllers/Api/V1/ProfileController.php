<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ProfileResource;
use App\Models\User;
use App\Services\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function __construct(private readonly ProfileService $profiles) {}

    /**
     * Ein fremdes Profil, ueber das Pseudonym adressiert.
     *
     * Es gibt bewusst keinen Endpunkt, der Follower oder Gefolgte auflistet
     * (A3): Folgen ist zugelassen, eine sichtbare Followerzahl ist es
     * nicht. Was es hier nicht gibt, fehlt nicht - es ist ausgeschlossen.
     */
    public function show(Request $request, User $user): JsonResponse
    {
        $user->setAttribute('statistik', $this->profiles->statistics($user));

        return response()->json([
            'data' => (new ProfileResource($user))->resolve($request),
        ]);
    }
}
