<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\FollowUser;
use App\Exceptions\ApiProblem;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Folgen und Entfolgen (A3, seit dem 8. August 2026).
 *
 * Und zwar nur das. Es gibt hier bewusst keinen Endpunkt, der Follower
 * oder Gefolgte auflistet, keine Zahl und keine Sortierung darauf:
 *
 *   - eine sichtbare Followerzahl ist ein Punktestand,
 *   - ein Folgen-Feed ist eine Beliebtheitssortierung,
 *
 * und beides stellt Reichweite ueber Strittigkeit. Wer diese Grenze
 * verschieben will, aendert A3 zuerst.
 *
 * Was der eigene Client trotzdem erfaehrt: ob *er* diesem Konto folgt.
 * Das ist keine Zahl ueber die andere Person, sondern der Zustand des
 * eigenen Knopfes - ohne ihn liesse sich nicht anzeigen, ob "folgen" oder
 * "nicht mehr folgen" dransteht.
 */
class FollowController extends Controller
{
    public function __construct(private readonly FollowUser $folgen) {}

    public function store(Request $request, User $user): JsonResponse
    {
        try {
            $this->folgen->follow($request->user(), $user);
        } catch (InvalidArgumentException) {
            /*
             * Sich selbst zu folgen ist kein Sonderfall, den man
             * wegdrueckt, sondern ein Aufruf, der so nie gemeint war -
             * dieselbe Haltung wie in der Action.
             */
            throw ApiProblem::unprocessable('cannot_follow_self', __('klatxt.api.cannot_follow_self'));
        }

        return response()->json(['data' => ['following' => true]]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->folgen->unfollow($request->user(), $user);

        return response()->json(['data' => ['following' => false]]);
    }
}
