<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Identity\CurrentWorkspace;
use App\Identity\Infrastructure\ApiToken;
use App\Identity\Read\WorkspaceMemberships;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/**
 * API: what the presented API Token is (so a client can show which Workspace
 * it is connected to and what it may do). Needs no ability.
 */
class TokenController extends Controller
{
    public function __invoke(#[CurrentUser] User $user, CurrentWorkspace $workspace, WorkspaceMemberships $memberships): JsonResponse
    {
        $token = $user->currentAccessToken();
        assert($token instanceof ApiToken);

        $current = $memberships->find($user, $workspace->id()->value);
        assert($current !== null);

        return response()->json(['data' => [
            'name' => $token->name,
            'abilities' => $token->abilities,
            'workspace' => ['id' => $current->id, 'name' => $current->name],
            'member' => ['name' => $user->name],
        ]]);
    }
}
