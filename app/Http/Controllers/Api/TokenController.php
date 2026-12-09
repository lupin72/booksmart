<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Identity\CurrentWorkspace;
use App\Identity\Domain\WorkspaceRepository;
use App\Identity\Infrastructure\ApiToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API: what the presented API Token is (so a client can show which Workspace
 * it is connected to and what it may do). Needs no ability.
 */
class TokenController extends Controller
{
    public function __invoke(Request $request, CurrentWorkspace $workspace, WorkspaceRepository $workspaces): JsonResponse
    {
        $user = $request->user();
        assert($user instanceof User);

        $token = $user->currentAccessToken();
        assert($token instanceof ApiToken);

        $current = $workspaces->find($workspace->id());
        assert($current !== null);

        return response()->json(['data' => [
            'name' => $token->name,
            'abilities' => $token->abilities,
            'workspace' => ['id' => $current->id->value, 'name' => $current->name()],
            'member' => ['name' => $user->name],
        ]]);
    }
}
