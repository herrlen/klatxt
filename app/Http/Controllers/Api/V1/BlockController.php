<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\BlockUser;
use App\Exceptions\ApiProblem;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Blockieren ueber die API (A3, Apple Guideline 1.2).
 *
 * Der Endpunkt, ohne den es keine iOS-App gibt. Und zwar nur er: es gibt
 * keine Liste der Blockierten, keine Zahl und keinen Weg herauszufinden,
 * wer einen selbst blockiert hat.
 *
 * Der Widerspruchsbalken bleibt unberuehrt - die Stimme eines blockierten
 * Kontos zaehlt weiter. Waere es anders, liesse sich das Signaturelement
 * durch Blockieren verschieben.
 */
class BlockController extends Controller
{
    public function __construct(private readonly BlockUser $blocks) {}

    public function store(Request $request, User $user): JsonResponse
    {
        try {
            $this->blocks->block($request->user(), $user);
        } catch (InvalidArgumentException) {
            throw ApiProblem::unprocessable('cannot_block_self', __('klatxt.blocked.self'));
        }

        return response()->json(['data' => ['blocked' => true]]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->blocks->unblock($request->user(), $user);

        return response()->json(['data' => ['blocked' => false]]);
    }
}
